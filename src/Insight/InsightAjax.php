<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

/**
 * The admin-ajax endpoints behind the payment page cards (spec SPEC-checkout-analytics 11.2). Each checks the capability
 * and its nonce first, then its one input; the answer carries plain strings only, the script writes them as text.
 */
final class InsightAjax
{
    public const FUNNEL = 'stablevoy_checkout_funnel';
    public const TRAIL = 'stablevoy_checkout_trail';
    /** Who may see the store funnel: the WooCommerce reports capability. */
    public const FUNNEL_CAPABILITY = 'view_woocommerce_reports';
    /** Who may see the steps of an order: those who may edit orders. */
    public const TRAIL_CAPABILITY = 'edit_shop_orders';

    /** @param \Closure(): CheckoutInsight $insight built only when a card asks */
    public function __construct(private readonly \Closure $insight)
    {
    }

    public function register(): void
    {
        add_action('wp_ajax_' . self::FUNNEL, [$this, 'funnel']);
        add_action('wp_ajax_' . self::TRAIL, [$this, 'trail']);
    }

    public function funnel(): void
    {
        if (!current_user_can(self::FUNNEL_CAPABILITY) || !check_ajax_referer(self::FUNNEL, 'nonce', false)) {
            $this->send(InsightAnswer::failed(__('Not allowed.', 'stablevoy-for-woocommerce'), 403));
            return;
        }
        $period = FunnelPeriod::find(isset($_POST['period']) ? sanitize_key(wp_unslash($_POST['period'])) : '');
        $this->send($period === null
            ? InsightAnswer::failed(__('Unknown period.', 'stablevoy-for-woocommerce'), 400)
            : ($this->insight)()->funnel($period));
    }

    public function trail(): void
    {
        if (!current_user_can(self::TRAIL_CAPABILITY) || !check_ajax_referer(self::TRAIL, 'nonce', false)) {
            $this->send(InsightAnswer::failed(__('Not allowed.', 'stablevoy-for-woocommerce'), 403));
            return;
        }
        $raw = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : '';
        $this->send(!ctype_digit($raw) || (int) $raw < 1
            ? InsightAnswer::failed(__('Unknown order.', 'stablevoy-for-woocommerce'), 400)
            : ($this->insight)()->trail((int) $raw));
    }

    private function send(InsightAnswer $answer): void
    {
        if ($answer->isOk()) {
            wp_send_json_success($answer->data);
            return;
        }
        wp_send_json_error(['message' => $answer->message], $answer->status);
    }
}
