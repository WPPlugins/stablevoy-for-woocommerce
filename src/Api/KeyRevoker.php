<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** Gives up the shop's key on the Stablevoy side (Disconnect); it stops working at once. The SDK has no call for it. */
final class KeyRevoker
{
    public function __construct(private readonly JsonApiCall $api)
    {
    }

    /** @throws ApiException */
    public function revoke(string $apiBaseUrl, string $apiKey): void
    {
        $this->api->send('DELETE', rtrim($apiBaseUrl, '/') . '/v1/store/api-keys/current', null, ['authorization' => 'Bearer ' . $apiKey]);
    }
}
