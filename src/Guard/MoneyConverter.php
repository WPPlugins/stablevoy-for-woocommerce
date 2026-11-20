<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Guard;

/** Order totals come as decimal strings ("25.99", "1500"); convert to integer smallest units without floating point. */
final class MoneyConverter
{
    public function toCents(string $amount): int
    {
        return $this->toMinor($amount, 2);
    }

    /**
     * "49.99" with exponent 2 is 4999, "1500" or "1500.00" with exponent 0 is 1500. A non-zero digit past the currency's
     * decimals is refused, never rounded.
     */
    public function toMinor(string $amount, int $exponent): int
    {
        if (preg_match('/^(\d+)(?:\.(\d+))?$/', trim($amount), $m) !== 1 || trim(substr($m[2] ?? '', $exponent), '0') !== '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed; a bug signal for logs only
            throw new \InvalidArgumentException('Unsupported amount format: ' . $amount);
        }
        return (int) $m[1] * 10 ** $exponent + (int) str_pad(substr($m[2] ?? '', 0, $exponent), $exponent, '0');
    }

    /** 4999 with exponent 2 is "49.99", 1500 with exponent 0 is "1500". */
    public function toDecimal(int $minor, int $exponent): string
    {
        if ($exponent === 0) {
            return (string) $minor;
        }
        $scale = 10 ** $exponent;
        return intdiv($minor, $scale) . '.' . str_pad((string) ($minor % $scale), $exponent, '0', STR_PAD_LEFT);
    }
}
