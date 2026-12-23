<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

/**
 * What became of each entry of one action.
 */
final class BillingResult
{
    /**
     * @param array<int, bool> $states exported state of every entry that has the requested state now
     * @param int[] $changed
     * @param int[] $skipped not allowed, or changed since the action that is undone
     * @param int[] $failed could not be saved
     * @param array<int, int|null> $modified modification time (unix) of each changed entry, see UndoStore
     */
    public function __construct(
        public readonly array $states,
        public readonly array $changed,
        public readonly array $skipped,
        public readonly array $failed,
        public readonly array $modified,
        public readonly string $message,
    ) {
    }

    public function isComplete(): bool
    {
        return $this->skipped === [] && $this->failed === [];
    }
}
