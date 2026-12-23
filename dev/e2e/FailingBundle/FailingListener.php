<?php

namespace KimaiPlugin\FailingBundle;

use App\Entity\Timesheet;
use App\Event\TimesheetUpdatePostEvent;
use App\Event\TimesheetUpdatePreEvent;
use Doctrine\ORM\Event\OnFlushEventArgs;

final class FailingListener
{
    private bool $hasFailed = false;

    public function before(TimesheetUpdatePreEvent $event): void
    {
        $this->failOn('before', $event->getTimesheet()->getDescription());
    }

    public function after(TimesheetUpdatePostEvent $event): void
    {
        $this->failOn('after', $event->getTimesheet()->getDescription());
    }

    /** Only once per request: the next save must not write the failed entry along. */
    public function onFlush(OnFlushEventArgs $event): void
    {
        foreach ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityUpdates() as $entity) {
            if (!$this->hasFailed && $entity instanceof Timesheet && $entity->getDescription() === 'fail during') {
                $this->hasFailed = true;
                $this->failOn('during', $entity->getDescription());
            }
        }
    }

    private function failOn(string $moment, ?string $description): void
    {
        if ($description === 'fail ' . $moment) {
            $message = 'e2e: failed ' . $moment . ' saving';

            // both kinds PHP knows: an error and an exception
            throw $moment === 'after' ? new \TypeError($message) : new \RuntimeException($message);
        }
    }
}
