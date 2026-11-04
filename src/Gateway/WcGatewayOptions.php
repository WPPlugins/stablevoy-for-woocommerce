<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Gateway;

use StablevoyWooVendor\Stablevoy\Model\ConnectedStore;
use Stablevoy\WooCommerce\Connection\GatewayOptions;

/** The connection kept in the gateway's own WooCommerce options, the same ones the manual setup fields edit. */
final class WcGatewayOptions implements GatewayOptions
{
    /** Name of the store a one-click connect linked; not a settings field, kept next to them. */
    public const STORE_OPTION = 'connected_store';

    /** @param \Closure(): Gateway $gateway */
    public function __construct(private readonly \Closure $gateway)
    {
    }

    public function saveConnection(string $apiBaseUrl, ConnectedStore $shop): void
    {
        $gateway = ($this->gateway)();
        $gateway->update_option('api_base_url', $apiBaseUrl);
        $gateway->update_option('api_key', $shop->apiKey);
        $gateway->update_option('webhook_secret', $shop->webhookSecret);
        $gateway->update_option(self::STORE_OPTION, $shop->storeName);
        self::forgetLimits();
    }

    public function clearConnection(): void
    {
        $gateway = ($this->gateway)();
        $gateway->update_option('api_key', '');
        $gateway->update_option('webhook_secret', '');
        $gateway->update_option(self::STORE_OPTION, '');
        self::forgetLimits();
    }

    public function enableGateway(): void
    {
        ($this->gateway)()->update_option('enabled', 'yes');
    }

    public function connectedStore(): ?string
    {
        $name = trim((string) ($this->gateway)()->get_option(self::STORE_OPTION));
        return $name === '' ? null : $name;
    }

    private static function forgetLimits(): void
    {
        delete_transient(Gateway::LIMITS_TRANSIENT);
        delete_transient(Gateway::LIMITS_FAILED_TRANSIENT);
    }
}
