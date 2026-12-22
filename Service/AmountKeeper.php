<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use App\Entity\Timesheet;
use App\Timesheet\CalculatorInterface;

/**
 * Keeps times and amounts of an entry while its export state is saved.
 *
 * Kimai runs all calculators whenever an entry is saved and rounds its times and works out its amount anew.
 * Example: an imported entry of 160 € without an hourly rate would be worth 0 € once billed.
 *
 *   save ──► Kimai's calculators (round, calculate) ──► this one puts the old values back ──► database
 */
final class AmountKeeper implements CalculatorInterface
{
    /** After all of Kimai's calculators and those of other plugins, whose default is 1000. */
    private const PRIORITY = 10000;

    private ?Timesheet $kept = null;
    /** @var array{begin: int|null, end: int|null, duration: int|null, rate: float, internal: float|null, hourly: float|null, fixed: float|null}|null */
    private ?array $values = null;

    /**
     * Runs $save; only saves of $timesheet in it are affected.
     */
    public function during(Timesheet $timesheet, callable $save): void
    {
        $this->kept = $timesheet;
        $this->values = [
            'begin' => $timesheet->getBegin()?->getTimestamp(),
            'end' => $timesheet->getEnd()?->getTimestamp(),
            'duration' => $timesheet->getDuration(false),
            'rate' => $timesheet->getRate(),
            'internal' => $timesheet->getInternalRate(),
            'hourly' => $timesheet->getHourlyRate(),
            'fixed' => $timesheet->getFixedRate(),
        ];

        try {
            $save();
        } finally {
            $this->kept = $this->values = null;
        }
    }

    public function calculate(Timesheet $record, array $changeset): void
    {
        if ($this->values === null || $record !== $this->kept) {
            return;
        }

        $begin = $record->getBegin();
        if ($begin !== null && $this->values['begin'] !== null && $begin->getTimestamp() !== $this->values['begin']) {
            $record->setBegin((clone $begin)->setTimestamp($this->values['begin']));
        }

        $end = $record->getEnd();
        if ($end !== null && $this->values['end'] !== null && $end->getTimestamp() !== $this->values['end']) {
            $record->setEnd((clone $end)->setTimestamp($this->values['end']));
        }

        $record->setDuration($this->values['duration']);
        $record->setRate($this->values['rate']);
        $record->setInternalRate($this->values['internal']);
        $record->setHourlyRate($this->values['hourly']);
        $record->setFixedRate($this->values['fixed']);
    }

    public function getPriority(): int
    {
        return self::PRIORITY;
    }
}
