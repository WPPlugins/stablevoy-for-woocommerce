<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/**
 * Starts a one-click connect (spec SPEC-woocommerce-one-click-connect 4.1): remembers a fresh state and PKCE verifier for
 * the user and builds the Stablevoy page to send the browser to. Nothing secret goes into that address.
 */
final class ConnectStart
{
    public function __construct(
        private readonly ConnectSessions $sessions,
        private readonly Pkce $pkce,
        private readonly string $connectPageUrl,
        private readonly string $pluginVersion,
    ) {
    }

    public function url(int $userId, ShopAddresses $shop): string
    {
        $pending = new PendingConnect($this->pkce->state(), $this->pkce->verifier());
        $this->sessions->put($userId, $pending);
        return $this->connectPageUrl . '?' . http_build_query([
            'site' => $shop->site,
            'return' => $shop->settingsUrl,
            'webhook' => $shop->webhookUrl,
            'name' => $shop->name,
            'state' => $pending->state,
            'code_challenge' => $this->pkce->challenge($pending->codeVerifier),
            'code_challenge_method' => 'S256',
            'plugin' => $this->pluginVersion,
            'platform' => 'woocommerce',
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
