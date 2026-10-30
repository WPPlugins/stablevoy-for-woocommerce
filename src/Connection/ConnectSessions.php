<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** Pending connects, one per WordPress user, short-lived. */
interface ConnectSessions
{
    public function put(int $userId, PendingConnect $pending): void;

    /** Returns and forgets the user's pending connect: a return is accepted once. */
    public function take(int $userId): ?PendingConnect;
}
