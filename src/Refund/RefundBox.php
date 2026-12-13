<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

use Stablevoy\WooCommerce\Order\OrderRepository;

/**
 * The "Stablevoy refund" box on the edit screen of an order paid with Stablevoy (HPOS and posts storage). It is filled by
 * assets/refund.js from RefundAjax; every text it shows comes from here or from the answers.
 */
final class RefundBox
{
    private const ID = 'stablevoy_refund';
    private const HANDLE = 'stablevoy-refund';

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly string $pluginFile,
        private readonly string $version,
        private readonly string $gatewayId,
    ) {
    }

    public function register(): void
    {
        add_action('add_meta_boxes', [$this, 'add'], 10, 2);
    }

    public function add(mixed $screenId, mixed $object): void
    {
        $screen = wc_get_page_screen_id('shop-order');
        if ($screenId !== $screen || !current_user_can(RefundAjax::CAPABILITY)) {
            return;
        }
        // HPOS passes the order, posts storage the post of the order.
        if ($object instanceof \WC_Order) {
            $orderId = $object->get_id();
        } elseif ($object instanceof \WP_Post) {
            $orderId = $object->ID;
        } else {
            return;
        }
        $order = $this->orders->find($orderId);
        if ($order === null || $order->paymentMethod() !== $this->gatewayId || $order->invoiceId() === null || !$order->isPaid()) {
            return;
        }
        wp_enqueue_script(self::HANDLE, plugins_url('assets/refund.js', $this->pluginFile), [], $this->version, true);
        wp_enqueue_style(self::HANDLE, plugins_url('assets/refund.css', $this->pluginFile), [], $this->version);
        add_meta_box(self::ID, __('Stablevoy refund', 'stablevoy-for-woocommerce'), [$this, 'render'], $screen, 'side', 'default', ['order' => $order->id()]);
    }

    /** @param array{args: array{order: int}} $box */
    public function render(mixed $object, array $box): void
    {
        $attributes = [
            'ajax' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(RefundAjax::NONCE),
            'order' => (string) $box['args']['order'],
            'loading' => __('Loading...', 'stablevoy-for-woocommerce'),
            'failed' => __('The refund box could not load:', 'stablevoy-for-woocommerce'),
            'amount-label' => __('Amount', 'stablevoy-for-woocommerce'),
            'reason-label' => __('Reason (optional)', 'stablevoy-for-woocommerce'),
            'create' => __('Create refund', 'stablevoy-for-woocommerce'),
            'new-link' => __('New link', 'stablevoy-for-woocommerce'),
            'cancel' => __('Cancel', 'stablevoy-for-woocommerce'),
            'copy' => __('Copy', 'stablevoy-for-woocommerce'),
            'copied' => __('Copied', 'stablevoy-for-woocommerce'),
            'link-label' => __('Send this link to the customer to give the refund address:', 'stablevoy-for-woocommerce'),
            'nothing-left' => __('Nothing is left to refund on this order.', 'stablevoy-for-woocommerce'),
            'help' => __('The customer gives the wallet address on the refund page; you then send the refund from your payout wallet in the Stablevoy dashboard. The refund is recorded in this order when the transfer is confirmed.', 'stablevoy-for-woocommerce'),
        ];
        foreach (RefundAjax::actions() as $name => $action) {
            $attributes['action-' . $name] = $action;
        }
        echo '<div class="stablevoy-refund"';
        foreach ($attributes as $name => $value) {
            echo ' data-' . esc_attr($name) . '="' . esc_attr($value) . '"';
        }
        echo '><div class="stablevoy-refund-body" aria-live="polite"></div></div>';
    }
}
