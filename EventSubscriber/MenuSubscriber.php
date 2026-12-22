<?php

namespace KimaiPlugin\AbrechnungBundle\EventSubscriber;

use App\Entity\User;
use App\Event\ConfigureMainMenuEvent;
use App\Utils\MenuItemModel;
use KimaiPlugin\AbrechnungBundle\Repository\OpenItemsRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class MenuSubscriber implements EventSubscriberInterface
{
    /** Tabler's name; the one colour that stays readable with Kimai's theme and with Knust. */
    private const BADGE_COLOR = 'primary';

    public function __construct(
        private readonly Security $security,
        private readonly OpenItemsRepository $openItemsRepository,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ConfigureMainMenuEvent::class => ['onMainMenu', -10],
        ];
    }

    public function onMainMenu(ConfigureMainMenuEvent $event): void
    {
        if (!$this->security->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return;
        }

        if (!$this->security->isGranted('view_invoice')) {
            return;
        }

        $invoice = $event->getInvoiceMenu();
        if ($invoice === null) {
            return;
        }

        if ($invoice->getChild('abrechnung') === null) {
            $item = new MenuItemModel('abrechnung', 'menu.abrechnung', 'abrechnung_index', [], 'invoice');
            $item->setTranslationDomain('messages');
            $item->setChildRoutes(['abrechnung_index', 'abrechnung_mark']);
            $this->addCount($item);
            $invoice->addChild($item);
        }
    }

    /**
     * Badge with the number of open entries; none without any.
     */
    private function addCount(MenuItemModel $item): void
    {
        $user = $this->security->getUser();
        $count = $user instanceof User ? $this->openItemsRepository->countOpen($user) : 0;
        if ($count === 0) {
            return;
        }

        $item->setBadge((string) $count);
        $item->setBadgeColor(self::BADGE_COLOR);
    }
}
