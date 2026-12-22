<?php

namespace KimaiPlugin\AbrechnungBundle\EventSubscriber;

use App\Event\SystemConfigurationEvent;
use App\Form\Model\Configuration;
use App\Form\Model\SystemConfiguration;
use App\Form\Type\YesNoType;
use KimaiPlugin\AbrechnungBundle\Service\UpdateCheck;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Section "Abrechnung" under System > Settings.
 */
final class SystemConfigurationSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            SystemConfigurationEvent::class => ['onSystemConfiguration', 100],
        ];
    }

    public function onSystemConfiguration(SystemConfigurationEvent $event): void
    {
        $event->addConfiguration(
            (new SystemConfiguration('abrechnung'))
                ->setTranslation('menu.abrechnung')
                ->setTranslationDomain('messages')
                ->setConfiguration([
                    (new Configuration(UpdateCheck::SETTING))
                        ->setLabel('abrechnung.update_check')
                        ->setTranslationDomain('messages')
                        ->setRequired(false)
                        ->setType(YesNoType::class)
                        ->setValue(UpdateCheck::DEFAULT)
                        ->setOptions(['help' => 'abrechnung.update_check_help']),
                ])
        );
    }
}
