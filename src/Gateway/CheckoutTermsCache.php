<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Gateway;

/** The cached checkout terms (Gateway::checkoutTerms()), dropped when Stablevoy says the store changed. */
final class CheckoutTermsCache
{
    public function clear(): void
    {
        delete_transient(Gateway::LIMITS_TRANSIENT);
        delete_transient(Gateway::LIMITS_FAILED_TRANSIENT);
    }
}
