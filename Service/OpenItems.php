<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use App\Entity\User;
use KimaiPlugin\AbrechnungBundle\Repository\OpenItemsRepository;
use KimaiPlugin\AbrechnungBundle\Repository\Query\AbrechnungQuery;

/**
 * The entries a user sees on the page, and how many of them are open.
 */
final class OpenItems
{
    public function __construct(
        private readonly OpenItemsRepository $repository,
        private readonly ItemGrouper $grouper,
    ) {
    }

    /**
     * @return array<string, mixed> see ItemGrouper::group()
     */
    public function grouped(User $user, AbrechnungQuery $filter, ?\DateTimeInterface $dateFrom, ?\DateTimeInterface $dateTo): array
    {
        return $this->grouper->group($this->repository->findItems($user, $filter, $dateFrom, $dateTo));
    }

    /**
     * How many entries the page lists without a filter.
     */
    public function count(User $user): int
    {
        return $this->repository->countItems($user, new AbrechnungQuery());
    }
}
