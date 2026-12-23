<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use KimaiPlugin\AbrechnungBundle\Repository\OpenItemsRepository;

/**
 * Looks for what billing did to amounts up to version 1.1.1, see AmountKeeper. Only reads.
 *
 *   before billing                    after billing with 1.1.1        found here
 *   160 €, no rate anywhere           0 €, hourly rate 0              yes
 *   160 €, the project's rate is 0    0 €, fixed rate 0               yes
 *   400 €, end = begin                0 €, duration 0                 yes
 *   400 €, no hourly rate             200 €, the user's rate of 50 €  no: looks like any other entry
 *   240.50 €, odd seconds             241.84 €, rounded times         no: looks like any other entry
 *
 * Amount and duration times rate always match afterwards: Kimai has written them together.
 */
final class AmountCheck
{
    public function __construct(private readonly OpenItemsRepository $repository)
    {
    }

    /**
     * Also entries that never had an amount: the database does not tell them apart.
     *
     * @return array<int, array<string, mixed>> see OpenItemsRepository::findCalculatedToZero(), and "reason":
     *                                          what is 0, "fixed_rate", "duration" or
     *                                          "hourly_rate"; "unclear" with a rate and a duration
     */
    public function findZeroAmounts(): array
    {
        return array_map(fn (array $entry) => $entry + ['reason' => match (true) {
            $entry['fixedRate'] !== null => 'fixed_rate',
            (int) $entry['duration'] === 0 => 'duration',
            (float) $entry['hourlyRate'] === 0.0 => 'hourly_rate',
            default => 'unclear',
        }], $this->repository->findCalculatedToZero());
    }

    /** Entries of the kind whose amount billing replaced: if there are any, billed ones may have been among them. */
    public function countWithoutRate(): int
    {
        return $this->repository->countAmountsWithoutRate();
    }
}
