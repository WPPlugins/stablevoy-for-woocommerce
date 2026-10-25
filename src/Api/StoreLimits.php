<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** Effective invoice range: the stricter of the platform bounds and the store's own limits. */
final class StoreLimits
{
    public function __construct(
        public readonly int $minUsdCents,
        public readonly int $maxUsdCents,
    ) {
    }

    public function allows(int $amountUsdCents): bool
    {
        return $amountUsdCents >= $this->minUsdCents && $amountUsdCents <= $this->maxUsdCents;
    }
}
