<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use Stablevoy\WooCommerce\Api\ApiException;
use Stablevoy\WooCommerce\Api\ConnectClient;

/**
 * Finishes a one-click connect when the browser comes back with a code (spec SPEC-woocommerce-one-click-connect 4.3):
 * the state must be the one this user started with, the code is exchanged with the kept verifier, and the key and
 * secret are saved where manual setup keeps them. Every failure says what happened; nothing is saved half-way.
 */
final class ConnectCallback
{
    public function __construct(
        private readonly ConnectSessions $sessions,
        private readonly ConnectClient $client,
        private readonly GatewayOptions $options,
    ) {
    }

    public function complete(int $userId, string $code, string $state, string $site, string $apiBaseUrl): ConnectResult
    {
        $pending = $this->sessions->take($userId);
        if ($pending === null || !hash_equals($pending->state, $state)) {
            return ConnectResult::failure(__('This connection was not started from this browser session, or it took longer than 15 minutes. Click Connect to Stablevoy again.', 'stablevoy-for-woocommerce'));
        }
        try {
            $shop = $this->client->exchange($apiBaseUrl, $code, $pending->codeVerifier, $site);
        } catch (ApiException $e) {
            /* translators: 1: error message from the Stablevoy API, 2: error code from the Stablevoy API */
            return ConnectResult::failure(sprintf(__('Stablevoy did not complete the connection: %1$s (%2$s). Click Connect to Stablevoy again.', 'stablevoy-for-woocommerce'), $e->getMessage(), $e->problemCode));
        }
        $this->options->saveConnection($apiBaseUrl, $shop);
        /* translators: %s: name of the Stablevoy store */
        return ConnectResult::success(sprintf(__('Connected to the Stablevoy store %s. The API key and the webhook secret are saved.', 'stablevoy-for-woocommerce'), $shop->storeName));
    }
}
