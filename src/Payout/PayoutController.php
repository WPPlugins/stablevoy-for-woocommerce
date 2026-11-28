<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Payout;

use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;
use Stablevoy\WooCommerce\Connection\ConnectNotices;
use Stablevoy\WooCommerce\Connection\ConnectResult;

/**
 * The Confirm action of the payout wallet notice (admin-post, shop managers only). The nonce is bound to the exact wallets
 * shown, so a link cannot be reused for other ones; the wallets are checked again before they are saved.
 */
final class PayoutController
{
    public const ACTION = 'stablevoy_confirm_payout';
    private const CAPABILITY = 'manage_woocommerce';

    public function __construct(
        private readonly PayoutWalletStore $wallets,
        private readonly ConnectNotices $notices,
        private readonly string $settingsUrl,
    ) {
    }

    public function register(): void
    {
        add_action('admin_post_' . self::ACTION, [$this, 'confirm']);
    }

    public function url(PayoutAnchor $wallets): string
    {
        $query = ['action' => self::ACTION];
        if ($wallets->evm !== null) {
            $query['evm'] = $wallets->evm;
        }
        if ($wallets->tron !== null) {
            $query['tron'] = $wallets->tron;
        }
        return wp_nonce_url(add_query_arg($query, admin_url('admin-post.php')), self::nonceAction($wallets));
    }

    public function confirm(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to confirm the payout wallets of this shop.', 'stablevoy-for-woocommerce'), '', ['response' => 403]);
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked below with the nonce bound to these wallets
        $evm = isset($_GET['evm']) ? sanitize_text_field(wp_unslash($_GET['evm'])) : null;
        $tron = isset($_GET['tron']) ? sanitize_text_field(wp_unslash($_GET['tron'])) : null;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        try {
            $wallets = new PayoutAnchor($evm, $tron);
        } catch (\InvalidArgumentException) {
            wp_die(esc_html__('These are not payout wallets.', 'stablevoy-for-woocommerce'), '', ['response' => 400]);
        }
        check_admin_referer(self::nonceAction($wallets));
        $this->wallets->confirm($wallets);
        /* translators: %s: the confirmed payout wallets */
        $this->notices->put(get_current_user_id(), ConnectResult::success(sprintf(__('Payout wallets confirmed: %s. Every payment link carries them now.', 'stablevoy-for-woocommerce'), PayoutNotice::describe($wallets))));
        wp_safe_redirect($this->settingsUrl);
        exit;
    }

    private static function nonceAction(PayoutAnchor $wallets): string
    {
        return self::ACTION . '|' . $wallets->fragment();
    }
}
