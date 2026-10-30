<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** What a one-click connect hands the shop, once: its API key, webhook signing secret and the store it belongs to. */
final class ConnectedShop
{
    public function __construct(
        public readonly string $apiKey,
        public readonly string $webhookSecret,
        public readonly string $storeId,
        public readonly string $storeName,
    ) {
    }
}
