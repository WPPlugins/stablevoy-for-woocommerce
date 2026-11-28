<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use Stablevoy\WooCommerce\Api\ApiFailure;
use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Payout\PayoutNotice;
use Stablevoy\WooCommerce\Payout\PayoutWalletStore;

/**
 * Finishes a one-click connect when the browser comes back with a code (spec SPEC-woocommerce-one-click-connect 4.3):
 * the state must be the one this user started with, the code is exchanged with the kept verifier, and the key and
 * secret are saved where manual setup keeps them. Every failure says what happened; nothing is saved half-way. The payout
 * wallets of the store are confirmed here: the merchant has just approved the shop with the wallet (spec
 * SPEC-shop-payout-anchor 4.5). When they cannot be read, the admin notice asks for them instead.
 */
final class ConnectCallback
{
    public function __construct(
        private readonly ConnectSessions $sessions,
        private readonly StablevoyClientFactory $clients,
        private readonly GatewayOptions $options,
        private readonly PayoutWalletStore $wallets,
    ) {
    }

    public function complete(int $userId, string $code, string $state, string $site, string $apiBaseUrl): ConnectResult
    {
        $pending = $this->sessions->take($userId);
        if ($pending === null || !hash_equals($pending->state, $state)) {
            return ConnectResult::failure(__('This connection was not started from this browser session, or it took longer than 15 minutes. Click Connect to Stablevoy again.', 'stablevoy-for-woocommerce'));
        }
        try {
            $shop = $this->clients->connect($apiBaseUrl)->exchange($code, $pending->codeVerifier, $site);
        } catch (StablevoyException $e) {
            /* translators: 1: error message from the Stablevoy API, 2: error code from the Stablevoy API */
            return ConnectResult::failure(sprintf(__('Stablevoy did not complete the connection: %1$s (%2$s). Click Connect to Stablevoy again.', 'stablevoy-for-woocommerce'), ApiFailure::detail($e), ApiFailure::code($e)));
        }
        $this->options->saveConnection($apiBaseUrl, $shop);
        /* translators: %s: name of the Stablevoy store */
        $saved = sprintf(__('Connected to the Stablevoy store %s. The API key and the webhook secret are saved.', 'stablevoy-for-woocommerce'), $shop->storeName);
        try {
            $payout = $this->clients->create(new GatewaySettings($apiBaseUrl, $shop->apiKey, $shop->webhookSecret, false))->stores()->current()->payoutAddresses;
        } catch (StablevoyException $e) {
            /* translators: 1: error message from the Stablevoy API, 2: error code from the Stablevoy API */
            return ConnectResult::success($saved . ' ' . sprintf(__('The payout wallets could not be read (%1$s, %2$s): confirm them in the notice that appears here.', 'stablevoy-for-woocommerce'), ApiFailure::detail($e), ApiFailure::code($e)));
        }
        if ($payout->evm === null && $payout->tron === null) {
            return ConnectResult::success($saved . ' ' . __('The store has no payout wallet yet: set one in the Stablevoy dashboard, then confirm it in the notice that appears here.', 'stablevoy-for-woocommerce'));
        }
        $wallets = new PayoutAnchor($payout->evm, $payout->tron);
        $this->wallets->confirm($wallets);
        /* translators: %s: the payout wallets */
        return ConnectResult::success($saved . ' ' . sprintf(__('Payments go to %s; every payment link carries these wallets.', 'stablevoy-for-woocommerce'), PayoutNotice::describe($wallets)));
    }
}
