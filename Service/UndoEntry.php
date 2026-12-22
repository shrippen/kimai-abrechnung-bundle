<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

/**
 * One action that can still be undone, see UndoStore.
 */
final class UndoEntry
{
    /**
     * @param BillingAction $action the action to take back
     * @param int[] $ids entries it changed
     * @param array<int, int|null> $modified modification time (unix) of each entry right after it
     */
    public function __construct(
        public readonly int $userId,
        public readonly BillingAction $action,
        public readonly array $ids,
        public readonly array $modified,
    ) {
    }

    /**
     * Only the user who ran the action (e.g. not after "switch user" in the same browser session), and only
     * for its entries.
     *
     * @param int[] $ids
     */
    public function allows(int $userId, array $ids): bool
    {
        return $userId === $this->userId && array_diff($ids, $this->ids) === [];
    }
}
