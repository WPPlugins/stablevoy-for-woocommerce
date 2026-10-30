<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** The one unauthenticated call of the plugin: redeeming a one-click connect code for the shop's key and secret. */
final class ConnectClient
{
    public function __construct(private readonly JsonApiCall $api)
    {
    }

    public function exchange(string $apiBaseUrl, string $code, string $codeVerifier, string $site): ConnectedShop
    {
        $data = $this->api->send('POST', rtrim($apiBaseUrl, '/') . '/v1/connect/exchange', ['code' => $code, 'codeVerifier' => $codeVerifier, 'site' => $site]);
        $store = is_array($data['store'] ?? null) ? $data['store'] : [];
        $apiKey = $data['apiKey'] ?? null;
        $secret = $data['webhookSecret'] ?? null;
        if (!is_string($apiKey) || preg_match('/^sk_(live|test)_/', $apiKey) !== 1 || !is_string($secret) || !str_starts_with($secret, 'whsec_') || !is_string($store['id'] ?? null) || !is_string($store['name'] ?? null)) {
            throw new ApiException('unexpected_response', 'The API answered the connection without a key, a webhook secret or the store', 0);
        }
        return new ConnectedShop($apiKey, $secret, $store['id'], $store['name']);
    }
}
