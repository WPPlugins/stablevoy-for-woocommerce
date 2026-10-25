<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Guard;

/** Invoices are priced in USD. Any other store currency disables the gateway, never a silent conversion. */
final class CurrencyGuard
{
    public function allows(string $storeCurrency): bool
    {
        return $storeCurrency === 'USD';
    }
}
