<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** The result of a connect, disconnect or enable action, kept across the redirect and shown once to the same user. */
final class ConnectNotices
{
    private const PREFIX = 'stablevoy_connect_notice_';

    public function put(int $userId, ConnectResult $result): void
    {
        set_transient(self::PREFIX . $userId, ['ok' => $result->ok, 'message' => $result->message], 5 * MINUTE_IN_SECONDS);
    }

    public function pull(int $userId): ?ConnectResult
    {
        $saved = get_transient(self::PREFIX . $userId);
        delete_transient(self::PREFIX . $userId);
        if (!is_array($saved) || !is_string($saved['message'] ?? null)) {
            return null;
        }
        return ($saved['ok'] ?? false) === true ? ConnectResult::success($saved['message']) : ConnectResult::failure($saved['message']);
    }
}
