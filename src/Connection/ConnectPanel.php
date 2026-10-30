<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/**
 * The one-click connect block at the top of the gateway settings: Connect to Stablevoy, or the connected store with
 * Disconnect, and the offer to turn payments on once everything is set. Plain HTML, every value escaped; printed
 * through wp_kses with SettingsScreen::ALLOWED_HTML.
 */
final class ConnectPanel
{
    public function render(bool $connected, ?string $storeName, bool $offerEnable, string $connectUrl, string $disconnectUrl, string $enableUrl): string
    {
        if (!$connected) {
            return '<div class="stablevoy-connect">'
                . '<p><strong>' . esc_html__('Connect this shop in one click', 'stablevoy-for-woocommerce') . '</strong><br>'
                . esc_html__('Sign in to Stablevoy with your wallet, choose or create a store and confirm. You come back here with the key and the webhook secret saved and the connection tested.', 'stablevoy-for-woocommerce') . '</p>'
                . '<p><a class="button button-primary" href="' . esc_url($connectUrl) . '">' . esc_html__('Connect to Stablevoy', 'stablevoy-for-woocommerce') . '</a></p>'
                . '</div>';
        }
        $status = $storeName === null
            ? esc_html__('Connected (set up by hand).', 'stablevoy-for-woocommerce')
            /* translators: %s: name of the Stablevoy store */
            : esc_html(sprintf(__('Connected to the Stablevoy store %s.', 'stablevoy-for-woocommerce'), $storeName));
        $enable = $offerEnable
            ? '<p class="stablevoy-enable"><strong>' . esc_html__('Connected. Turn on Stablevoy payments at checkout?', 'stablevoy-for-woocommerce') . '</strong> '
                . '<a class="button button-primary" href="' . esc_url($enableUrl) . '">' . esc_html__('Turn on payments', 'stablevoy-for-woocommerce') . '</a></p>'
            : '';
        return '<div class="stablevoy-connect">'
            . '<p>' . $status . ' '
            . '<a class="button" href="' . esc_url($connectUrl) . '">' . esc_html__('Connect again', 'stablevoy-for-woocommerce') . '</a> '
            . '<a class="button" href="' . esc_url($disconnectUrl) . '">' . esc_html__('Disconnect', 'stablevoy-for-woocommerce') . '</a></p>'
            . $enable
            . '</div>';
    }
}
