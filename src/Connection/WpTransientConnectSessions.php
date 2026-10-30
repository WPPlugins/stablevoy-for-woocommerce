<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** Pending connects in transients, one per user, kept 15 minutes (the code itself lives 10 on the Stablevoy side). */
final class WpTransientConnectSessions implements ConnectSessions
{
    private const PREFIX = 'stablevoy_connect_';
    private const TTL_SECONDS = 15 * MINUTE_IN_SECONDS;

    public function put(int $userId, PendingConnect $pending): void
    {
        set_transient(self::PREFIX . $userId, ['state' => $pending->state, 'verifier' => $pending->codeVerifier], self::TTL_SECONDS);
    }

    public function take(int $userId): ?PendingConnect
    {
        $saved = get_transient(self::PREFIX . $userId);
        delete_transient(self::PREFIX . $userId);
        if (!is_array($saved) || !is_string($saved['state'] ?? null) || !is_string($saved['verifier'] ?? null)) {
            return null;
        }
        return new PendingConnect($saved['state'], $saved['verifier']);
    }
}
