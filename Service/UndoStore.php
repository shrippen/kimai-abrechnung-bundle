<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The undo window of kimai-plugin-ui GUIDELINES 3.5 ("Rückgängig-Fenster"): each action is kept in the
 * session of its user for WINDOW_SECONDS, under an id that nobody can guess.
 */
final class UndoStore
{
    private const WINDOW_SECONDS = 900;
    private const PREFIX = 'abrechnung.undo.';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /**
     * @return string id for find() and forget(), 32 hex digits
     */
    public function remember(UndoEntry $entry): string
    {
        $this->purge();
        $id = bin2hex(random_bytes(16));
        $this->session()->set(self::PREFIX . $id, [
            'user' => $entry->userId,
            'action' => $entry->action->value,
            'ids' => $entry->ids,
            'modified' => $entry->modified,
            'at' => time(),
        ]);

        return $id;
    }

    /** Null for an action that is unknown to this session or too old. */
    public function find(string $id): ?UndoEntry
    {
        $this->purge();
        $data = $this->session()->get(self::PREFIX . $id);
        if (!isset($data['action'])) {
            return null;
        }

        return new UndoEntry($data['user'], BillingAction::from($data['action']), $data['ids'], $data['modified']);
    }

    public function forget(string $id): void
    {
        $this->session()->remove(self::PREFIX . $id);
    }

    private function purge(): void
    {
        $limit = time() - self::WINDOW_SECONDS;
        foreach ($this->session()->all() as $name => $value) {
            if (str_starts_with((string) $name, self::PREFIX) && ($value['at'] ?? 0) < $limit) {
                $this->session()->remove($name);
            }
        }
    }

    private function session(): SessionInterface
    {
        return $this->requestStack->getSession();
    }
}
