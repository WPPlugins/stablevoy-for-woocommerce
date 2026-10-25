<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

final class CreatedInvoice
{
    public function __construct(
        public readonly string $id,
        public readonly string $checkoutUrl,
        public readonly int $amountUsdCents,
    ) {
    }
}
