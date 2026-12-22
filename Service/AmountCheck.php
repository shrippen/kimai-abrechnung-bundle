<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use KimaiPlugin\AbrechnungBundle\Repository\OpenItemsRepository;

/**
 * Looks for what billing did to amounts up to version 1.1.1, see AmountKeeper. Only reads.
 *
 *   before billing            after billing with 1.1.1            found here
 *   160 €, no hourly rate     0 €, hourly rate 0                  yes
 *   400 €, no hourly rate     200 €, the user's rate of 50 €      no: looks like any other entry
 *   240.50 €, odd seconds     241.84 €, rounded times             no: looks like any other entry
 *
 * Amount and duration times rate always match afterwards: Kimai has written them together.
 */
final class AmountCheck
{
    public function __construct(private readonly OpenItemsRepository $repository)
    {
    }

    /**
     * @return array<int, array<string, mixed>> see OpenItemsRepository::findBilledForNothing()
     */
    public function findLostAmounts(): array
    {
        return $this->repository->findBilledForNothing();
    }

    /** Entries of the kind that lost its amount: if there are any, billed ones may have been among them. */
    public function countWithoutRate(): int
    {
        return $this->repository->countAmountsWithoutRate();
    }
}
