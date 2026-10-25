<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** The store this API key belongs to, as GET /v1/store describes it. */
final class StoreInfo
{
    /** @param list<string> $enabledNetworks */
    public function __construct(
        public readonly string $name,
        public readonly string $status,
        public readonly array $enabledNetworks,
        public readonly ?string $webhookUrl,
    ) {
    }
}
