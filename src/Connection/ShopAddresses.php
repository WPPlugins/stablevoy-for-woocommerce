<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** This shop as Stablevoy needs to know it: home, plugin settings page, webhook endpoint and title. */
final class ShopAddresses
{
    public function __construct(
        public readonly string $site,
        public readonly string $settingsUrl,
        public readonly string $webhookUrl,
        public readonly string $name,
    ) {
    }
}
