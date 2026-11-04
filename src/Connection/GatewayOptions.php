<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use StablevoyWooVendor\Stablevoy\Model\ConnectedStore;

/** The gateway's saved connection, written by the one-click connect and Disconnect; the same options manual setup uses. */
interface GatewayOptions
{
    public function saveConnection(string $apiBaseUrl, ConnectedStore $shop): void;

    /** Clears the key, the webhook secret and the connected store name; title, description and API URL stay. */
    public function clearConnection(): void;

    public function enableGateway(): void;

    /** Name of the store a one-click connect linked, or null when the shop was set up by hand or is not connected. */
    public function connectedStore(): ?string;
}
