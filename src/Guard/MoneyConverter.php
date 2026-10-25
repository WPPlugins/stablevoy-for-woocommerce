<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Guard;

/** Order totals come as decimal strings ("25.99"); convert to integer cents without floating point. */
final class MoneyConverter
{
    public function toCents(string $amount): int
    {
        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', trim($amount), $m) !== 1) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed; a bug signal for logs only
            throw new \InvalidArgumentException('Unsupported amount format: ' . $amount);
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }
}
