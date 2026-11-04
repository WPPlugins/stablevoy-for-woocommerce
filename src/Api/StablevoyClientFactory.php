<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use StablevoyWooVendor\Psr\Http\Client\ClientInterface;
use StablevoyWooVendor\Psr\Http\Message\RequestFactoryInterface;
use StablevoyWooVendor\Psr\Http\Message\StreamFactoryInterface;
use StablevoyWooVendor\Stablevoy\Client;
use StablevoyWooVendor\Stablevoy\ClientOptions;
use StablevoyWooVendor\Stablevoy\Connect\ConnectClient;
use StablevoyWooVendor\Stablevoy\Http\RetryPolicy;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;

/** Settings can change at runtime (admin saves), so the SDK client is built per use from current settings. */
final class StablevoyClientFactory
{
    public function __construct(
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
        private readonly string $userAgentSuffix,
        private readonly RetryPolicy $retries,
    ) {
    }

    public function create(GatewaySettings $settings): Client
    {
        return Client::fromPsr(
            $settings->apiKey,
            $this->http,
            $this->requests,
            $this->streams,
            new ClientOptions(baseUrl: $settings->apiBaseUrl, retries: $this->retries, userAgentSuffix: $this->userAgentSuffix),
        );
    }

    /** The unauthenticated client that redeems a one-click connect code; the shop has no key yet. */
    public function connect(string $apiBaseUrl): ConnectClient
    {
        return ConnectClient::fromPsr(
            $this->http,
            $this->requests,
            $this->streams,
            new ClientOptions(baseUrl: $apiBaseUrl, retries: $this->retries, userAgentSuffix: $this->userAgentSuffix),
        );
    }
}
