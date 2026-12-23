<?php

namespace KimaiPlugin\FailingBundle;

use App\Event\TimesheetUpdatePostEvent;
use App\Event\TimesheetUpdatePreEvent;
use App\Plugin\PluginInterface;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Test only, never shipped: stands for another plugin that throws before, while or after Kimai saves an entry,
 * if the description of the entry says so (World::failOnSave()).
 */
final class FailingBundle extends Bundle implements PluginInterface
{
    public function build(ContainerBuilder $container): void
    {
        $container->register(self::class . '.listener', FailingListener::class)
            ->addTag('kernel.event_listener', ['event' => TimesheetUpdatePreEvent::class, 'method' => 'before'])
            ->addTag('kernel.event_listener', ['event' => TimesheetUpdatePostEvent::class, 'method' => 'after'])
            ->addTag('doctrine.event_listener', ['event' => Events::onFlush]);
    }
}
