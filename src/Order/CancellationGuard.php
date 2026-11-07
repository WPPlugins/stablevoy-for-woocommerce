<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

/**
 * Orders this request cancels because Stablevoy said so (invoice expired or cancelled). Cancelling such an order must not
 * send a cancel back for an invoice that is already closed, so the order-cancelled listener skips them.
 */
final class CancellationGuard
{
    /** @var array<int, true> */
    private array $quiet = [];

    public function cancelQuietly(PayableOrder $order, string $note): void
    {
        $this->quiet[$order->id()] = true;
        try {
            $order->setStatus('cancelled', $note);
        } finally {
            unset($this->quiet[$order->id()]);
        }
    }

    public function isQuiet(int $orderId): bool
    {
        return isset($this->quiet[$orderId]);
    }
}
