<?php

namespace KimaiPlugin\AbrechnungBundle\Repository;

use App\Entity\Timesheet;
use App\Entity\User;
use App\Repository\Query\TimesheetQuery;
use App\Repository\TimesheetRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use KimaiPlugin\AbrechnungBundle\Repository\Query\AbrechnungQuery;

/**
 * Loads billable, stopped timesheets (open = not exported, billed = exported) through Kimai's own
 * TimesheetRepository, so team permissions are applied exactly like on the timesheet and export pages.
 */
class OpenItemsRepository
{
    public function __construct(
        private readonly TimesheetRepository $timesheetRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return Timesheet[]
     */
    public function findItems(
        User $currentUser,
        AbrechnungQuery $filter,
        ?\DateTimeInterface $dateFrom = null,
        ?\DateTimeInterface $dateTo = null,
    ): array {
        $query = $this->billableQuery($currentUser, $filter);

        $orderBy = $filter->getOrderBy();
        if ($orderBy === 'user') {
            // TimesheetQuery has no user order; the page sorts by user within each project instead
            $orderBy = AbrechnungQuery::DEFAULT_ORDER_BY;
        }
        $query->setOrderBy(\in_array($orderBy, TimesheetQuery::TIMESHEET_ORDER_ALLOWED, true) ? $orderBy : AbrechnungQuery::DEFAULT_ORDER_BY);
        $query->setOrder($filter->getOrder());

        if ($filter->hasSearchTerm()) {
            $query->setSearchTerm($filter->getSearchTerm());
        }

        foreach ($filter->getUsers() as $user) {
            $query->addUser($user);
        }

        foreach ($filter->getCustomers() as $customer) {
            $query->addCustomer($customer);
        }

        if ($dateFrom !== null) {
            $query->setBegin($dateFrom);
        }

        if ($dateTo !== null) {
            $query->setEnd($dateTo);
        }

        // Kimai batch-loads project, customer, activity and user of all rows (no N+1)
        $items = $this->timesheetRepository->getTimesheetsForQuery($query);

        if ($filter->getOrderBy() === 'user') {
            $direction = $filter->getOrder() === AbrechnungQuery::ORDER_DESC ? -1 : 1;
            usort($items, fn (Timesheet $a, Timesheet $b) => $direction * (strcasecmp((string) $a->getUser()?->getDisplayName(), (string) $b->getUser()?->getDisplayName()) ?: ($a->getBegin() <=> $b->getBegin())));
        }

        return $items;
    }

    /**
     * Counts by the state of the filter only; one COUNT, no entry is loaded.
     */
    public function countItems(User $currentUser, AbrechnungQuery $filter): int
    {
        return $this->timesheetRepository->getPagerfantaForQuery($this->billableQuery($currentUser, $filter))->getNbResults();
    }

    /** Forgets unsaved changes of the entry: otherwise the next save of another entry may write them along. */
    public function discard(Timesheet $timesheet): void
    {
        $this->entityManager->detach($timesheet);
    }

    /** The stored state, whatever a loaded entry says; null for an entry that is gone. */
    public function isExported(int $id): ?bool
    {
        $rows = $this->timesheetRepository->createQueryBuilder('t')
            ->select('t.exported')
            ->where('t.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getArrayResult();

        return $rows[0]['exported'] ?? null;
    }

    /**
     * Entries, open or billed, with an amount of 0 and a stored rate. Without any (both null) Kimai has never
     * calculated the entry, so its amount was 0 before. For the console: no permission check.
     *
     * @return array<int, array{id: int, customer: string, currency: string, project: string, date: \DateTimeInterface, duration: int|null, rate: float, exported: bool, hourlyRate: float|null, fixedRate: float|null, modified: \DateTimeInterface|null}>
     */
    public function findCalculatedToZero(): array
    {
        return $this->stoppedBillable()
            ->select('t.id', 'c.name AS customer', 'c.currency', 'p.name AS project', 't.date', 't.duration', 't.rate', 't.exported', 't.hourlyRate', 't.fixedRate', 't.modifiedAt AS modified')
            ->join('t.project', 'p')
            ->join('p.customer', 'c')
            ->andWhere('t.rate = 0', 't.hourlyRate IS NOT NULL OR t.fixedRate IS NOT NULL')
            ->orderBy('c.name')->addOrderBy('p.name')->addOrderBy('t.begin')
            ->getQuery()
            ->getArrayResult();
    }

    /** Entries, open or billed, with an amount but no stored rate. For the console: no permission check. */
    public function countAmountsWithoutRate(): int
    {
        return (int) $this->stoppedBillable()
            ->select('COUNT(t.id)')
            ->andWhere('t.rate <> 0', 't.hourlyRate IS NULL', 't.fixedRate IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function stoppedBillable(): QueryBuilder
    {
        return $this->timesheetRepository->createQueryBuilder('t')->where('t.billable = true', 't.end IS NOT NULL');
    }

    private function billableQuery(User $currentUser, AbrechnungQuery $filter): TimesheetQuery
    {
        $query = new TimesheetQuery(false);
        $query->setCurrentUser($currentUser);
        $query->setBillable(true);
        $query->setState(TimesheetQuery::STATE_STOPPED);
        $query->setExported($filter->getExportedFilter());

        return $query;
    }

    /**
     * Without any permission check: the caller checks each entry.
     *
     * @param int[] $ids
     * @return array<int, Timesheet> by id
     */
    public function findByIds(array $ids): array
    {
        $timesheets = [];
        foreach ($this->timesheetRepository->findBy(['id' => $ids]) as $timesheet) {
            $timesheets[$timesheet->getId()] = $timesheet;
        }

        return $timesheets;
    }
}
