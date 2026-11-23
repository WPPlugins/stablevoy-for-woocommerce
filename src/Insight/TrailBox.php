<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

use Stablevoy\WooCommerce\Gateway\Gateway;
use Stablevoy\WooCommerce\Order\OrderRepository;

/**
 * The "Stablevoy payment steps" box on the edit screen of an order paid with Stablevoy (HPOS and posts storage): the
 * steps of its invoice on the payment page, loaded after the screen by InsightAjax. Other orders get no box.
 */
final class TrailBox
{
    private const ID = 'stablevoy_checkout_trail';

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly InsightScript $script,
    ) {
    }

    public function register(): void
    {
        add_action('add_meta_boxes', [$this, 'add'], 10, 2);
    }

    public function add(mixed $screenId, mixed $object): void
    {
        $screen = wc_get_page_screen_id('shop-order');
        if ($screenId !== $screen || !current_user_can(InsightAjax::TRAIL_CAPABILITY)) {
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
        if ($order === null || $order->paymentMethod() !== Gateway::ID || $order->invoiceId() === null) {
            return;
        }
        $this->script->enqueue();
        add_meta_box(self::ID, __('Stablevoy payment steps', 'stablevoy-for-woocommerce'), [$this, 'render'], $screen, 'side', 'default', ['order' => $order->id()]);
    }

    /** @param array{args: array{order: int}} $box */
    public function render(mixed $object, array $box): void
    {
        echo '<div class="stablevoy-insight" data-kind="trail" data-order="' . esc_attr((string) $box['args']['order']) . '"';
        $this->script->printAttributes(InsightAjax::TRAIL);
        echo '><div class="stablevoy-insight-body" aria-live="polite"></div></div>';
    }
}
