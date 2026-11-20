<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Guard\CurrencyVerdict;

/** admin-ajax endpoint behind the Test connection button: shop managers only, nonce-protected, saved settings. */
final class ConnectionAjax
{
    public const ACTION = 'stablevoy_test_connection';

    /**
     * @param \Closure(): GatewaySettings $settings
     * @param \Closure(): CurrencyVerdict $currency
     */
    public function __construct(
        private readonly ConnectionCheck $check,
        private readonly \Closure $settings,
        private readonly \Closure $currency,
    ) {
    }

    public function register(): void
    {
        add_action('wp_ajax_' . self::ACTION, [$this, 'handle']);
    }

    public function handle(): void
    {
        if (!current_user_can('manage_woocommerce') || !check_ajax_referer(self::ACTION, 'nonce', false)) {
            wp_send_json_error(['message' => __('Not allowed.', 'stablevoy-for-woocommerce')], 403);
        }
        $settings = ($this->settings)();
        $lines = [
            ...$this->check->local($settings, ($this->currency)()),
            ...$this->check->live($settings, rest_url('stablevoy/v1/webhook'), home_url('/')),
        ];
        wp_send_json_success(['lines' => array_map(static fn (CheckLine $l): array => $l->toArray(), $lines)]);
    }
}
