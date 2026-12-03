<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model;

/**
 * Request-scoped counter. The payment-information plugin raises it while the core
 * method runs, so the inner GuestCartManagementInterface::placeOrder call is recognised
 * as part of that request and is not blocked or counted a second time.
 */
class CallDepth
{
    /** @var int */
    private $depth = 0;

    public function enter(): void
    {
        $this->depth++;
    }

    public function leave(): void
    {
        if ($this->depth > 0) {
            $this->depth--;
        }
    }

    public function isNested(): bool
    {
        return $this->depth > 0;
    }
}
