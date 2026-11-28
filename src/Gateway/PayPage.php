<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Gateway;

use Stablevoy\WooCommerce\Order\OrderRepository;
use WC_Order;

/**
 * The order pay page in widget mode (spec SPEC-widget C.3 to C.5): the order and its total, the payment page of its
 * invoice in a Stablevoy window, a button to open the window again and a link to the full payment page, for a wallet
 * that does not work inside a frame. The order still becomes paid only through the signed webhook. Both the window and the
 * link carry the payout wallets the order was anchored with (spec SPEC-shop-payout-anchor 4.5).
 */
final class PayPage
{
    /**
     * @param string $widgetScriptUrl stablevoy.js (https://stablevoy.com/js/v1/stablevoy.js in production)
     * @param string $payPageUrl the hosted payment page the invoice id is appended to (https://stablevoy.com/pay/?i=)
     * @param \Closure(WC_Order): string $thankYouUrl where a paid order goes
     */
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly string $pluginFile,
        private readonly string $version,
        private readonly string $widgetScriptUrl,
        private readonly string $payPageUrl,
        private readonly \Closure $thankYouUrl,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_receipt_' . Gateway::ID, [$this, 'render']);
    }

    public function render(int|string $orderId): void
    {
        $wcOrder = wc_get_order($orderId);
        $order = $this->orders->find((int) $orderId);
        $invoiceId = $order?->invoiceId();
        if (!$wcOrder instanceof WC_Order || $order === null || $invoiceId === null) {
            echo '<p class="woocommerce-error">' . esc_html__('This order has no Stablevoy invoice yet. Go back to the checkout and place it again.', 'stablevoy-for-woocommerce') . '</p>';
            return;
        }
        $anchor = $order->payoutAnchor();
        // The script comes from stablevoy.com only in widget mode (readme, External services). No version query: the
        // URL is the v1 alias and the browser cache is set by stablevoy.com.
        wp_enqueue_script('stablevoy-widget', $this->widgetScriptUrl, [], null, true); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- remote script versioned by its own URL
        wp_enqueue_script('stablevoy-pay', plugins_url('assets/pay.js', $this->pluginFile), ['stablevoy-widget'], $this->version, true);
        wp_add_inline_script('stablevoy-pay', 'window.stablevoyPay = ' . wp_json_encode([
            'invoiceId' => $invoiceId,
            // Only the families the shop confirmed; an order placed before 1.14.0 has none and stays unanchored.
            'payout' => $anchor === null ? null : array_filter(['evm' => $anchor->evm, 'tron' => $anchor->tron], static fn (?string $w): bool => $w !== null),
            'thankYouUrl' => ($this->thankYouUrl)($wcOrder),
            'messages' => [
                'closed' => __('You closed the payment window. Open it again with the button below, or pay on the Stablevoy payment page.', 'stablevoy-for-woocommerce'),
                'underpaid' => __('Less than the order total arrived before the invoice expired. The shop has been notified and will contact you.', 'stablevoy-for-woocommerce'),
                'expired' => __('The invoice expired without payment. Do not send funds to it; place the order again to get a new one.', 'stablevoy-for-woocommerce'),
                'cancelled' => __('This invoice was cancelled. Do not send funds to it.', 'stablevoy-for-woocommerce'),
                'on_hold' => __('Your payment is on hold for review. The shop has been notified.', 'stablevoy-for-woocommerce'),
            ],
        ]) . ';', 'before');

        printf(
            '<div class="stablevoy-pay"><p>%s</p><p><button type="button" class="button alt wp-element-button" id="stablevoy-pay-open">%s</button></p><p class="stablevoy-pay-state" id="stablevoy-pay-state" role="status"></p><p><a href="%s" target="_blank" rel="noreferrer">%s</a></p></div>',
            /* translators: 1: order number, 2: order total with currency */
            esc_html(sprintf(__('Order %1$s, %2$s. Pay with USDT or USDC in the window that opens.', 'stablevoy-for-woocommerce'), $wcOrder->get_order_number(), wp_strip_all_tags(wc_price((float) $wcOrder->get_total(), ['currency' => $wcOrder->get_currency()])))),
            esc_html__('Pay with USDT or USDC', 'stablevoy-for-woocommerce'),
            esc_url($this->payPageUrl . rawurlencode($invoiceId) . ($anchor === null ? '' : '#' . $anchor->fragment())),
            esc_html__('Wallet not opening? Pay on the Stablevoy payment page instead', 'stablevoy-for-woocommerce'),
        );
    }
}
