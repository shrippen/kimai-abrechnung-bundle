<?php

namespace KimaiPlugin\FailingBundle;

use App\Event\TimesheetUpdatePostEvent;
use App\Event\TimesheetUpdatePreEvent;

final class FailingListener
{
    public function before(TimesheetUpdatePreEvent $event): void
    {
        $this->failOn('before', $event->getTimesheet()->getDescription());
    }

    public function after(TimesheetUpdatePostEvent $event): void
    {
        $this->failOn('after', $event->getTimesheet()->getDescription());
    }

    private function failOn(string $moment, ?string $description): void
    {
        if ($description === 'fail ' . $moment) {
            throw new \RuntimeException('e2e: failed ' . $moment . ' saving');
        }
    }
}
