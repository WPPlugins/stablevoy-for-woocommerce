<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

use wpdb;

/**
 * Order lock on the options table: add_option inserts atomically (the option name is unique), so only one request
 * gets it. A lock left behind by a crashed request is taken over after the timeout with a compare-and-swap UPDATE
 * on the value that was seen stale, so of several requests racing for the same stale lock exactly one wins and a
 * lock another request has just taken is never removed.
 */
final class WpOptionOrderLock implements OrderLock
{
    public const PREFIX = 'stablevoy_lock_';

    private readonly wpdb $db;

    public function __construct(private readonly int $timeoutSeconds, ?wpdb $db = null)
    {
        $this->db = $db ?? $GLOBALS['wpdb'];
    }

    public function acquire(int $orderId): bool
    {
        $name = self::PREFIX . $orderId;
        if (add_option($name, (string) time(), '', false)) {
            return true;
        }
        $since = $this->storedValue($name);
        if ($since === null) {
            return add_option($name, (string) time(), '', false);
        }
        if (time() - (int) $since < $this->timeoutSeconds) {
            return false;
        }
        return $this->takeOver($name, $since);
    }

    public function release(int $orderId): void
    {
        delete_option(self::PREFIX . $orderId);
    }

    /** Read straight from the table: the object cache can hold a value another request has already replaced. */
    private function storedValue(string $name): ?string
    {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock state must never come from the object cache.
        $value = $this->db->get_var($this->db->prepare("SELECT option_value FROM {$this->db->options} WHERE option_name = %s", $name));
        return $value === null ? null : (string) $value;
    }

    private function takeOver(string $name, string $staleValue): bool
    {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic compare-and-swap cannot be expressed with the options API.
        $changed = $this->db->update($this->db->options, ['option_value' => (string) time()], ['option_name' => $name, 'option_value' => $staleValue]);
        wp_cache_delete($name, 'options');
        return $changed === 1;
    }
}
