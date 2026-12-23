<?php

namespace KimaiPlugin\AbrechnungBundle\Service;

/**
 * What a request wants for its entries. It names the target state, so a repeated request changes nothing.
 */
enum BillingAction: string
{
    case Mark = 'mark';
    case Unmark = 'unmark';

    public function isExported(): bool
    {
        return $this === self::Mark;
    }

    public function reverse(): self
    {
        return $this === self::Mark ? self::Unmark : self::Mark;
    }
}
