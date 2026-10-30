<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use Stablevoy\WooCommerce\Gateway\GatewaySettings;

/**
 * WordPress side of the one-click connect: the Connect, Disconnect and Turn on actions (admin-post, shop managers only,
 * nonce-checked), the return from Stablevoy on the plugin settings page, and the notice that reports the outcome.
 */
final class ConnectController
{
    private const CAPABILITY = 'manage_woocommerce';

    /** @param \Closure(): GatewaySettings $settings */
    public function __construct(
        private readonly ConnectStart $start,
        private readonly ConnectCallback $callback,
        private readonly Disconnect $disconnect,
        private readonly GatewayOptions $options,
        private readonly ConnectNotices $notices,
        private readonly ConnectEndpoints $endpoints,
        private readonly ConnectActions $actions,
        private readonly \Closure $settings,
    ) {
    }

    public function register(): void
    {
        add_action('admin_post_' . ConnectActions::START, [$this, 'startConnect']);
        add_action('admin_post_' . ConnectActions::DISCONNECT, [$this, 'disconnectShop']);
        add_action('admin_post_' . ConnectActions::ENABLE, [$this, 'enablePayments']);
        add_action('admin_init', [$this, 'completeConnect']);
        add_action('admin_notices', [$this, 'showResult']);
    }

    public function startConnect(): void
    {
        $this->guard(ConnectActions::START);
        $shop = new ShopAddresses(home_url(), $this->actions->settingsUrl(), rest_url('stablevoy/v1/webhook'), (string) get_bloginfo('name'));
        // The one redirect that leaves this site: Stablevoy's connect page, allowed for this request only.
        add_filter('allowed_redirect_hosts', [$this, 'allowConnectHost']);
        $this->redirect($this->start->url(get_current_user_id(), $shop));
    }

    public function disconnectShop(): void
    {
        $this->guard(ConnectActions::DISCONNECT);
        $this->notices->put(get_current_user_id(), $this->disconnect->run(($this->settings)()));
        $this->redirect($this->actions->settingsUrl());
    }

    public function enablePayments(): void
    {
        $this->guard(ConnectActions::ENABLE);
        $this->options->enableGateway();
        $this->notices->put(get_current_user_id(), ConnectResult::success(__('Stablevoy payments are on: buyers can choose them at checkout.', 'stablevoy-for-woocommerce')));
        $this->redirect($this->actions->settingsUrl());
    }

    /** The browser is back from Stablevoy on the plugin settings page with a one-time code. */
    public function completeConnect(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state stored for this user when the connect started is the anti-forgery check (ConnectCallback)
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $section = isset($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : '';
        $code = isset($_GET['stablevoy_code']) ? sanitize_text_field(wp_unslash($_GET['stablevoy_code'])) : '';
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($page !== 'wc-settings' || $section !== 'stablevoy' || $code === '') {
            return;
        }
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to connect this shop.', 'stablevoy-for-woocommerce'), '', ['response' => 403]);
        }
        $result = $this->callback->complete(get_current_user_id(), $code, $state, home_url(), $this->endpoints->apiBaseUrl(($this->settings)()));
        $this->notices->put(get_current_user_id(), $result);
        $this->redirect($this->actions->settingsUrl());
    }

    public function showResult(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen === null || $screen->id !== 'woocommerce_page_wc-settings') {
            return;
        }
        $result = $this->notices->pull(get_current_user_id());
        if ($result === null) {
            return;
        }
        echo '<div class="notice ' . ($result->ok ? 'notice-success' : 'notice-error') . '"><p>' . esc_html($result->message) . '</p></div>';
    }

    /**
     * @param list<string> $hosts
     * @return list<string>
     */
    public function allowConnectHost(array $hosts): array
    {
        $host = wp_parse_url($this->endpoints->connectPageUrl, PHP_URL_HOST);
        return is_string($host) ? [...$hosts, $host] : $hosts;
    }

    private function guard(string $action): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to change the Stablevoy connection.', 'stablevoy-for-woocommerce'), '', ['response' => 403]);
        }
        check_admin_referer($action);
    }

    private function redirect(string $url): never
    {
        wp_safe_redirect($url);
        exit;
    }
}
