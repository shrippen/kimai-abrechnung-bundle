<?php

namespace KimaiPlugin\AbrechnungBundle\Repository;

use App\Entity\Timesheet;
use App\Entity\User;
use App\Repository\Query\TimesheetQuery;
use App\Repository\TimesheetRepository;
use KimaiPlugin\AbrechnungBundle\Repository\Query\AbrechnungQuery;

/**
 * Loads billable, stopped timesheets (open = not exported, billed = exported) through Kimai's own
 * TimesheetRepository, so team permissions are applied exactly like on the timesheet and export pages.
 */
class OpenItemsRepository
{
    public function __construct(
        private readonly TimesheetRepository $timesheetRepository,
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
        $query = $this->billableQuery($currentUser, $filter->getExportedFilter());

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
     * How many entries the page lists without a filter; one COUNT, no entry is loaded.
     */
    public function countOpen(User $currentUser): int
    {
        return $this->timesheetRepository->getPagerfantaForQuery($this->billableQuery($currentUser, TimesheetQuery::STATE_NOT_EXPORTED))->getNbResults();
    }

    /**
     * @param int $exported one of Kimai's export states, see AbrechnungQuery::getExportedFilter()
     */
    private function billableQuery(User $currentUser, int $exported): TimesheetQuery
    {
        $query = new TimesheetQuery(false);
        $query->setCurrentUser($currentUser);
        $query->setBillable(true);
        $query->setState(TimesheetQuery::STATE_STOPPED);
        $query->setExported($exported);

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
