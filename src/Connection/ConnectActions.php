<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** The admin-post actions of the one-click connect and the plugin settings page they come back to. */
final class ConnectActions
{
    public const START = 'stablevoy_connect';
    public const DISCONNECT = 'stablevoy_disconnect';
    public const ENABLE = 'stablevoy_enable';

    public function settingsUrl(): string
    {
        return admin_url('admin.php?page=wc-settings&tab=checkout&section=stablevoy');
    }

    /** Nonce-protected link to one of the actions above, for the current user. */
    public function url(string $action): string
    {
        return wp_nonce_url(admin_url('admin-post.php?action=' . $action), $action);
    }
}
