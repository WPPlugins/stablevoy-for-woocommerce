<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Guard;

use Stablevoy\WooCommerce\Api\ShopCurrency;

/** Whether the shop currency can be invoiced now, and if not, why, in words the shop manager can act on. */
final class CurrencyVerdict
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $detail,
        /** The currency as the API knows it; null for USD and for an unsupported one. */
        public readonly ?ShopCurrency $currency,
    ) {
    }

    public static function accepted(string $detail, ?ShopCurrency $currency): self
    {
        return new self(true, $detail, $currency);
    }

    public static function refused(string $detail): self
    {
        return new self(false, $detail, null);
    }
}
