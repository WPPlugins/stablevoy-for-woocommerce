<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

/** The leaks in one WordPress option, removed by uninstall.php. */
final class WpOptionKeyLeakStore implements KeyLeakStore
{
    public const OPTION = 'stablevoy_key_leak';

    public function save(KeyLeak $leak): void
    {
        $all = $this->all();
        $all[$leak->kind] = $leak->toArray();
        update_option(self::OPTION, $all, false);
    }

    public function find(string $kind): ?KeyLeak
    {
        $row = $this->all()[$kind] ?? null;
        return is_array($row) ? KeyLeak::fromArray($row) : null;
    }

    /** @return array<mixed> */
    private function all(): array
    {
        $value = get_option(self::OPTION, []);
        return is_array($value) ? $value : [];
    }
}
