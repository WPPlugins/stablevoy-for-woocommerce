<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

/** Serialises webhook handling per order, so two deliveries cannot both pass the "already processed" check. */
interface OrderLock
{
    /** False when another delivery holds the lock; the caller answers 503 and Stablevoy retries. */
    public function acquire(int $orderId): bool;

    public function release(int $orderId): void;
}
