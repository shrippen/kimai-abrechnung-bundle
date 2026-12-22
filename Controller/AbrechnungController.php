<?php

namespace KimaiPlugin\AbrechnungBundle\Controller;

use App\Configuration\LocaleService;
use App\Controller\AbstractController;
use App\Form\Type\DateRangeType;
use App\Repository\Query\TimesheetQuery;
use App\Utils\DataTable;
use App\Utils\LocaleFormatter;
use App\Utils\PageSetup;
use KimaiPlugin\AbrechnungBundle\Form\AbrechnungToolbarForm;
use KimaiPlugin\AbrechnungBundle\Repository\OpenItemsRepository;
use KimaiPlugin\AbrechnungBundle\Repository\Query\AbrechnungQuery;
use KimaiPlugin\AbrechnungBundle\Service\BillingAction;
use KimaiPlugin\AbrechnungBundle\Service\BillingResult;
use KimaiPlugin\AbrechnungBundle\Service\BillingService;
use KimaiPlugin\AbrechnungBundle\Service\CsvExport;
use KimaiPlugin\AbrechnungBundle\Service\ItemGrouper;
use KimaiPlugin\AbrechnungBundle\Service\UndoEntry;
use KimaiPlugin\AbrechnungBundle\Service\UndoStore;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/abrechnung')]
class AbrechnungController extends AbstractController
{
    private const CSRF_TOKEN_ID = 'abrechnung.mark';
    private const HELP_URL = 'https://github.com/shrippen/kimai-abrechnung-bundle/blob/main/docs/abrechnung.md';
    private const NO_SELECTION = 'abrechnung.no_selection';

    public function __construct(
        private readonly OpenItemsRepository $openItemsRepository,
        private readonly ItemGrouper $itemGrouper,
        private readonly BillingService $billingService,
        private readonly UndoStore $undoStore,
        private readonly CsvExport $csvExport,
        private readonly LocaleService $localeService,
        private readonly TranslatorInterface $translator,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    #[Route(path: '', name: 'abrechnung_index', methods: ['GET'])]
    #[IsGranted('view_invoice')]
    public function index(Request $request): Response
    {
        // Links from plugin version 1.x (?year=2025&month=5&customer=1&user=2)
        if (($legacy = $this->getLegacyParams($request)) !== null) {
            return $this->redirectToRoute('abrechnung_index', $legacy);
        }

        // same format locale as Kimai's Twig filters (user preference, set per request by Kimai)
        $formatter = new LocaleFormatter($this->localeService, \Locale::getDefault());

        $query = new AbrechnungQuery();
        $form = $this->searchForm($query);

        // the period is navigation, not part of a saved default filter (bookmark)
        if ($this->handleSearch($form, $request, ['period'])) {
            return $this->redirectToRoute('abrechnung_index');
        }

        [$dateFrom, $dateTo] = $this->periodRange($query);
        $data = $this->loadGroups($query, $dateFrom, $dateTo);

        $periodLabel = match ($query->getPeriodUnit()) {
            'month' => $formatter->monthName($dateFrom, true),
            'year' => $query->getPeriod(),
            default => $this->translator->trans('abrechnung.period_all'),
        };
        $baseParams = $query->toParams();
        $daterange = $dateFrom === null ? null : $formatter->dateShort($dateFrom) . DateRangeType::DATE_SPACER . $formatter->dateShort($dateTo);

        $page = new PageSetup($this->translator->trans('abrechnung.page_title', ['%period%' => $periodLabel]));
        $page->setHelp(self::HELP_URL);
        $page->setActionName('abrechnung');
        // DataTable only carries the toolbar (search dropdown); the grouped rows use the datatable macros directly
        $table = new DataTable('abrechnung', $query);
        $table->setSearchForm($form);
        $table->deactivateConfiguration();
        $page->setDataTable($table);
        $page->setActionPayload([
            'mark_all' => [
                'url' => $this->generateUrl('abrechnung_mark', ['action' => 'mark']),
                'token' => $this->csrfTokenManager->getToken(self::CSRF_TOKEN_ID)->getValue(),
                'ids' => $data['markable_ids'],
            ],
            'csv_url' => $data['groups'] === [] ? null : $this->generateUrl('abrechnung_csv', $baseParams + ['performSearch' => 1]),
            'export_params' => $this->exportParams($query, $daterange),
        ]);

        return $this->render('@Abrechnung/abrechnung/index.html.twig', [
            'page_setup' => $page,
            'query' => $query,
            'groups' => $data['groups'],
            'rows' => $data['rows'],
            'totals' => $data['totals'],
            'markable_ids' => $data['markable_ids'],
            'unmarkable_ids' => $data['unmarkable_ids'],
            'period_label' => $periodLabel,
            'nav' => $this->periodNav($query, $periodLabel),
            'filter_params' => $baseParams,
            'reset_url' => $this->generateUrl('abrechnung_index', ['performSearch' => 1]),
            'billed_url' => $this->generateUrl('abrechnung_index', array_merge($baseParams, ['state' => AbrechnungQuery::STATE_BILLED, 'performSearch' => 1])),
            'can_view_rate' => $this->isGranted('view_rate_own_timesheet') || $this->isGranted('view_rate_other_timesheet'),
            'can_reopen' => $this->isGranted('edit_exported_timesheet'),
            'csrf_token_id' => self::CSRF_TOKEN_ID,
        ]);
    }

    /**
     * The sums of the list, with the same filter and the same rights.
     */
    #[Route(path: '/csv', name: 'abrechnung_csv', methods: ['GET'])]
    #[IsGranted('view_invoice')]
    public function csv(Request $request): Response
    {
        $query = new AbrechnungQuery();
        if ($this->handleSearch($this->searchForm($query), $request, ['period'])) {
            return $this->redirectToRoute('abrechnung_index');
        }

        $data = $this->loadGroups($query, ...$this->periodRange($query));
        // abrechnung.csv, abrechnung-2025-05.csv
        $filename = implode('-', array_filter(['abrechnung', $query->getPeriod()])) . '.csv';

        return new Response($this->csvExport->build($data['groups'], \Locale::getDefault()), Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename),
        ]);
    }

    /**
     * Sets (never toggles) the exported state of the given timesheets.
     *
     * Parameters: ids[] (or timesheets[]), action=mark|unmark (body or query), _token (CSRF).
     * JSON response (X-Requested-With: XMLHttpRequest or Accept: application/json):
     *   {success, states: {id: bool}, changed: [id], skipped: [id], failed: [id], message, undo?: {url, token, ids}}
     * Without JS: redirect back to the list with a visible result callout.
     */
    #[Route(path: '/mark', name: 'abrechnung_mark', methods: ['POST'])]
    #[IsGranted('view_invoice')]
    public function mark(Request $request): Response
    {
        $redirect = $this->getRedirectParams($request);

        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, (string) $request->request->get('_token'))) {
            return $this->refuse($request, 'action.csrf.error', Response::HTTP_BAD_REQUEST, 'invalid_csrf_token', $redirect);
        }

        $action = BillingAction::tryFrom((string) $request->request->get('action', $request->query->get('action')));
        if ($action === null) {
            return $this->refuse($request, 'abrechnung.invalid_action', Response::HTTP_BAD_REQUEST, 'invalid_action', $redirect);
        }

        $raw = array_merge($request->request->all('ids'), $request->request->all('timesheets'));
        $ids = array_values(array_unique(array_filter(array_map('intval', $raw), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return $this->refuse($request, self::NO_SELECTION, Response::HTTP_BAD_REQUEST, 'no_selection', $redirect);
        }

        $result = $this->billingService->apply($ids, $action);

        $undo = null;
        if ($result->changed !== []) {
            $entry = new UndoEntry($this->getUser()->getId(), $action, $result->changed, $result->modified);
            $undo = [
                'url' => $this->generateUrl('abrechnung_undo', ['undo' => $this->undoStore->remember($entry)]),
                'token' => $this->csrfTokenManager->getToken(self::CSRF_TOKEN_ID)->getValue(),
                'ids' => $result->changed,
            ];
        }

        return $this->answer($request, $result, Response::HTTP_UNPROCESSABLE_ENTITY, ['undo' => $undo], $redirect);
    }

    /**
     * Undo of one mark/unmark action ("Rückgängig" in the toast).
     *
     * Implements the undo window of kimai-plugin-ui GUIDELINES 3.5 ("Rückgängig-Fenster"):
     *  1. only the user who ran the action (user id stored with the action),
     *  2. only in the same session: the action id in the URL names a session entry written by mark();
     *     IDs from the request alone never suffice, they may only narrow the stored IDs,
     *  3. at most 15 minutes (UndoStore) after the action; the entry is removed when expired and after the undo,
     *  4. only the IDs of that action, only back to the state before, only if the entry was not changed since,
     *  5. the approved exception (product owner, GUIDELINES 3.5 point 5): undoing one's own "Abrechnen" reopens the
     *     entries without edit_exported_timesheet. edit_export was checked by the action and is checked again here.
     *     After the window Kimai's normal rule applies again (mark(): unmark needs edit_exported_timesheet).
     */
    #[Route(path: '/undo/{undo}', name: 'abrechnung_undo', requirements: ['undo' => '[a-f0-9]{32}'], methods: ['POST'])]
    #[IsGranted('view_invoice')]
    public function undo(Request $request, string $undo): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, (string) $request->request->get('_token'))) {
            return $this->refuse($request, 'action.csrf.error', Response::HTTP_BAD_REQUEST);
        }

        // (2) same session, (3) within the window
        $entry = $this->undoStore->find($undo);
        if ($entry === null) {
            return $this->refuse($request, 'abrechnung.undo.expired', Response::HTTP_GONE);
        }

        // (1) same user, (4) only the IDs of this action; an invalid ID is refused, not ignored
        $requested = array_values(array_unique(array_map('intval', $request->request->all('ids'))));
        if (!$entry->allows($this->getUser()->getId(), $requested)) {
            return $this->refuse($request, 'abrechnung.undo.not_allowed', Response::HTTP_FORBIDDEN);
        }

        // (4) unchanged entries only, (5) edit_export per entry
        $result = $this->billingService->undo($entry, $requested === [] ? $entry->ids : $requested);

        // (3) one undo per action
        $this->undoStore->forget($undo);

        return $this->answer($request, $result, Response::HTTP_CONFLICT);
    }

    /**
     * The filter of the toolbar, bound to $query.
     */
    private function searchForm(AbrechnungQuery $query): FormInterface
    {
        $query->setCurrentUser($this->getUser());

        return $this->createSearchForm(AbrechnungToolbarForm::class, $query, [
            'action' => $this->generateUrl('abrechnung_index'),
        ]);
    }

    /**
     * @return array<string, mixed> see ItemGrouper::group()
     */
    private function loadGroups(AbrechnungQuery $query, ?\DateTime $dateFrom, ?\DateTime $dateTo): array
    {
        return $this->itemGrouper->group($this->openItemsRepository->findItems($this->getUser(), $query, $dateFrom, $dateTo));
    }

    private function wantsJson(Request $request): bool
    {
        return $request->isXmlHttpRequest() || \in_array('application/json', $request->getAcceptableContentTypes(), true);
    }

    /**
     * Answer to a request that changed nothing: JSON with $status, or the list with a message.
     *
     * @param string $key message in the domain "flashmessages"
     * @param string|null $error name of the error in the JSON, default: $key
     * @param array<string, mixed> $redirect filter of the list
     */
    private function refuse(Request $request, string $key, int $status, ?string $error = null, array $redirect = []): Response
    {
        if ($this->wantsJson($request)) {
            return $this->json(['success' => false, 'error' => $error ?? $key, 'message' => $this->translator->trans($key, [], 'flashmessages')], $status);
        }

        $key === self::NO_SELECTION ? $this->flashWarning($key) : $this->flashError($key);

        return $this->redirectToRoute('abrechnung_index', $redirect);
    }

    /**
     * Answer to bill, reopen and undo: JSON, or the list with the result above it.
     *
     * @param int $nothingDone HTTP status when no entry could be changed
     * @param array<string, mixed> $extra more fields of the JSON
     * @param array<string, mixed> $redirect filter of the list
     */
    private function answer(Request $request, BillingResult $result, int $nothingDone, array $extra = [], array $redirect = []): Response
    {
        if ($this->wantsJson($request)) {
            return $this->json([
                'success' => $result->isComplete(),
                'states' => (object) $result->states,
                'changed' => $result->changed,
                'skipped' => $result->skipped,
                'failed' => $result->failed,
                'message' => $result->message,
            ] + $extra, $result->changed === [] && !$result->isComplete() ? $nothingDone : Response::HTTP_OK);
        }

        // Kimai hides success flashes, the kit shows this one as info callout above the list
        $this->addFlash('kpu_result', $result->message);

        return $this->redirectToRoute('abrechnung_index', $redirect);
    }

    /**
     * First and last moment of the period in the timezone of the current user.
     *
     * @return array{\DateTime|null, \DateTime|null}
     */
    private function periodRange(AbrechnungQuery $query): array
    {
        $factory = $this->getDateTimeFactory();
        $period = $query->getPeriod();

        if ($query->getPeriodUnit() === 'month') {
            $date = $factory->createDateTime($period . '-01 12:00:00');

            return [$factory->getStartOfMonth($date), $factory->getEndOfMonth($date)];
        }
        if ($query->getPeriodUnit() === 'year') {
            $date = $factory->createDateTime($period . '-06-01 12:00:00');

            return [$factory->createStartOfYear($date), $factory->createEndOfYear($date)];
        }

        return [null, null];
    }

    /**
     * Links of the period navigator (kit.period_nav).
     *
     * @return array<string, mixed>
     */
    private function periodNav(AbrechnungQuery $query, string $label): array
    {
        $params = $query->toParams();
        $unit = $query->getPeriodUnit();
        $period = $query->getPeriod();
        $today = $this->getDateTimeFactory()->createDateTime();
        $year = $today->format('Y');

        // "Today" keeps the unit, without a period it leads to this month
        $current = $unit === 'year' ? $year : $today->format('Y-m');
        $step = function (string $by) use ($unit, $period, $params): ?string {
            if ($unit === null) {
                return null;
            }
            $date = new \DateTimeImmutable($unit === 'year' ? $period . '-01-01' : $period . '-01');

            return $this->periodUrl($params, AbrechnungQuery::normalizePeriod($date->modify($by . $unit)->format($unit === 'year' ? 'Y' : 'Y-m')));
        };

        return [
            'unit' => $unit,
            'label' => $label,
            'prev' => $step('-1 '),
            'next' => $step('+1 '),
            'today' => $period !== $current ? $this->periodUrl($params, $current) : null,
            'units' => [
                'month' => $this->periodUrl($params, $unit === 'year' && $period !== $year ? $period . '-01' : $today->format('Y-m')),
                'year' => $this->periodUrl($params, $period !== null ? substr($period, 0, 4) : $year),
            ],
        ];
    }

    /**
     * Kimai's export page with the same selection (Kimai's own "mark as exported" lives there).
     *
     * @return array<string, mixed>
     */
    private function exportParams(AbrechnungQuery $query, ?string $daterange): array
    {
        $sameName = array_flip(['customers', 'users', 'searchTerm']);

        return [
            'performSearch' => 1,
            'exported' => $query->getExportedFilter(),
            'state' => TimesheetQuery::STATE_STOPPED,
            'billable' => 1,
        ] + ($daterange !== null ? ['daterange' => $daterange] : []) + array_intersect_key($query->toParams(), $sameName);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function periodUrl(array $params, ?string $period): ?string
    {
        if ($period === null) {
            return null;
        }
        $params['period'] = $period;
        $params['performSearch'] = 1;

        return $this->generateUrl('abrechnung_index', $params);
    }

    /**
     * Filter parameters of the list, passed along in the URL of the bulk form, for the redirect without JS.
     *
     * @return array<string, mixed>
     */
    private function getRedirectParams(Request $request): array
    {
        // performSearch also without a filter: otherwise Kimai loads the saved default filter
        return AbrechnungQuery::cleanParams($request->query->all()) + ['performSearch' => 1];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getLegacyParams(Request $request): ?array
    {
        $q = $request->query;
        if (!$q->has('year') && !$q->has('month') && !$q->has('customer') && !$q->has('user')) {
            return null;
        }

        $params = ['performSearch' => 1];
        $year = (int) $q->get('year');
        $period = AbrechnungQuery::normalizePeriod(\sprintf('%04d-%02d', $year, (int) $q->get('month')))
            ?? AbrechnungQuery::normalizePeriod(\sprintf('%04d', $year));
        if ($period !== null) {
            $params['period'] = $period;
        }
        foreach (['customer' => 'customers', 'user' => 'users'] as $old => $new) {
            $id = filter_var($q->get($old), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $params[$new] = [$id];
            }
        }

        return $params;
    }
}
