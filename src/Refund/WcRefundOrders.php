<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

use Stablevoy\WooCommerce\Guard\MoneyConverter;
use Stablevoy\WooCommerce\Order\WcOrder;
use WC_Order;

final class WcRefundOrders implements RefundOrders
{
    public function __construct(private readonly MoneyConverter $money)
    {
    }

    public function find(int $orderId): ?RefundOrder
    {
        $order = wc_get_order($orderId);
        // wc_get_order also returns the shop's own refund records (WC_Order_Refund), which are not orders to refund.
        return $order instanceof WC_Order ? new WcOrder($order, $this->money) : null;
    }
}
