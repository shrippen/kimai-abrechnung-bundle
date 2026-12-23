<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use App\Entity\Timesheet;
use App\Timesheet\TimesheetService;
use KimaiPlugin\AbrechnungBundle\Repository\OpenItemsRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The only place that changes the exported state of entries: bill, reopen and undo.
 *
 *   apply(ids, action) ─┐ refuses reopening without edit_exported_timesheet
 *                       ├─► change(): permission per entry, save, collect ──► BillingResult
 *   undo(entry, ids) ───┘ refuses entries changed since the action
 */
final class BillingService
{
    public function __construct(
        private readonly OpenItemsRepository $repository,
        private readonly TimesheetService $timesheetService,
        private readonly AmountKeeper $amounts,
        private readonly AuthorizationCheckerInterface $security,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Sets (never toggles) the state: entries that already have it are reported with it, but not as changed.
     *
     * @param int[] $ids
     */
    public function apply(array $ids, BillingAction $action): BillingResult
    {
        // Same rule as Kimai's API (PATCH /api/timesheets/{id}/export); the only exception is undo()
        $mayReopen = $action === BillingAction::Mark || $this->security->isGranted('edit_exported_timesheet');

        return $this->change($ids, $action, 'abrechnung.result.skipped', fn (Timesheet $timesheet) => $mayReopen || !$timesheet->isExported());
    }

    /**
     * Takes one's own action back, only for entries still as that action left them. Needs no
     * edit_exported_timesheet: the exception of GUIDELINES 3.5 point 5, approved by the product owner.
     *
     * @param int[] $ids entries of that action, checked with UndoEntry::allows()
     */
    public function undo(UndoEntry $entry, array $ids): BillingResult
    {
        $action = $entry->action->reverse();

        return $this->change($ids, $action, 'abrechnung.result.conflict', fn (Timesheet $timesheet) => $timesheet->isExported() !== $action->isExported()
            && $timesheet->getModifiedAt()?->getTimestamp() === ($entry->modified[$timesheet->getId()] ?? null));
    }

    /**
     * A billable entry worth nothing: most likely its hourly rate is missing. Always false for who may not
     * see the amount. Entries meant to be free are not billable and never get here.
     */
    public function lacksAmount(Timesheet $timesheet): bool
    {
        return $timesheet->isBillable() && $timesheet->getRate() === 0.0 && $this->security->isGranted('view_rate', $timesheet);
    }

    /**
     * @param int[] $ids
     * @param string $skippedKey message for the entries $isAllowed or the permission rejects
     * @param callable(Timesheet): bool $isAllowed
     */
    private function change(array $ids, BillingAction $action, string $skippedKey, callable $isAllowed): BillingResult
    {
        $exported = $action->isExported();
        $states = $changed = $skipped = $failed = $modified = [];
        $timesheets = $this->repository->findByIds($ids);
        $withoutAmount = 0;

        foreach ($ids as $id) {
            $timesheet = $timesheets[$id] ?? null;
            if ($timesheet === null || !$this->security->isGranted('edit_export', $timesheet) || !$isAllowed($timesheet)) {
                $skipped[] = $id;
                continue;
            }

            if ($timesheet->isExported() === $exported) {
                $states[$id] = $exported;
                continue;
            }

            if (!$this->save($timesheet, $action)) {
                $failed[] = $id;
                continue;
            }

            $states[$id] = $exported;
            $changed[] = $id;
            $modified[$id] = $timesheet->getModifiedAt()?->getTimestamp();
            $withoutAmount += $exported && $this->lacksAmount($timesheet) ? 1 : 0;
        }

        $message = $this->describe([
            $exported ? 'abrechnung.result.marked' : 'abrechnung.result.unmarked' => \count($changed),
            'abrechnung.result.no_amount' => $withoutAmount,
            $skippedKey => \count($skipped),
            'abrechnung.result.failed' => \count($failed),
        ]);

        return new BillingResult($states, $changed, $skipped, $failed, $modified, $message);
    }

    /**
     * True if the new state is stored. Another plugin may throw after Kimai has saved the entry (post event),
     * so after an error the database decides.
     */
    private function save(Timesheet $timesheet, BillingAction $action): bool
    {
        try {
            $timesheet->setExported($action->isExported());
            $this->amounts->during($timesheet, fn () => $this->timesheetService->saveTimesheet($timesheet));

            return true;
        } catch (\Throwable $ex) {
            $this->logger->critical($ex->getMessage());

            if ($this->repository->isExported((int) $timesheet->getId()) === $action->isExported()) {
                return true;
            }

            $this->repository->discard($timesheet);

            return false;
        }
    }

    /**
     * Example: "3 entries marked as billed · 1 entry skipped: no permission".
     *
     * @param array<string, int> $counts message key => number of entries
     */
    private function describe(array $counts): string
    {
        $counts = array_filter($counts);
        if ($counts === []) {
            return $this->translator->trans('abrechnung.result.unchanged');
        }

        return implode(' · ', array_map(fn (string $key, int $count) => $this->translator->trans($key, ['%count%' => $count]), array_keys($counts), $counts));
    }
}
