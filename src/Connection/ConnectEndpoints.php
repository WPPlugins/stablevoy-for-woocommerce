<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use Stablevoy\WooCommerce\Gateway\GatewaySettings;

/**
 * Where a one-click connect goes. A shop that never saved an API URL connects to production; a saved API URL is kept.
 * Development and staging sites point both addresses elsewhere with the stablevoy_api_base_url and stablevoy_connect_url
 * filters. Nothing here is typed by the merchant.
 */
final class ConnectEndpoints
{
    public function __construct(
        private readonly string $defaultApiBaseUrl,
        public readonly string $connectPageUrl,
    ) {
    }

    public function apiBaseUrl(GatewaySettings $settings): string
    {
        return $settings->apiBaseUrl !== '' ? $settings->apiBaseUrl : $this->defaultApiBaseUrl;
    }
}
