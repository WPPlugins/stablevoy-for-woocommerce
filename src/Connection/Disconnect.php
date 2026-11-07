<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use Stablevoy\WooCommerce\Api\ApiFailure;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;

/**
 * Disconnects the shop: revokes its key on the Stablevoy side, then clears the saved key and secret. The local values
 * are cleared even when Stablevoy cannot be reached, and the message then says where to revoke the key by hand.
 */
final class Disconnect
{
    public function __construct(
        private readonly StablevoyClientFactory $clients,
        private readonly GatewayOptions $options,
    ) {
    }

    public function run(GatewaySettings $settings): ConnectResult
    {
        $revokeError = null;
        if ($settings->apiKey !== '' && $settings->apiBaseUrl !== '') {
            try {
                $this->clients->create($settings)->stores()->revokeCurrentKey();
            } catch (StablevoyException $e) {
                $revokeError = $e;
            }
        }
        $this->options->clearConnection();
        if ($revokeError !== null) {
            /* translators: 1: error message from the Stablevoy API, 2: error code from the Stablevoy API */
            return ConnectResult::failure(sprintf(__('Disconnected here, but Stablevoy could not revoke the key: %1$s (%2$s). Disconnect the shop in the WooCommerce card on the Integrations tab of your store in the Stablevoy dashboard.', 'stablevoy-for-woocommerce'), ApiFailure::detail($revokeError), ApiFailure::code($revokeError)));
        }
        return ConnectResult::success(__('Disconnected. The key was revoked on Stablevoy and removed from this shop.', 'stablevoy-for-woocommerce'));
    }
}
