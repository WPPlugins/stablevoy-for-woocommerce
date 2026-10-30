<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use Stablevoy\WooCommerce\Gateway\GatewaySettings;

/** Settings can change at runtime (admin saves), so the client is built per use from current settings. */
final class StablevoyClientFactory
{
    public function __construct(private readonly JsonApiCall $api)
    {
    }

    public function create(GatewaySettings $settings): StablevoyClient
    {
        return new StablevoyClient($this->api, $settings->apiBaseUrl, $settings->apiKey);
    }
}
