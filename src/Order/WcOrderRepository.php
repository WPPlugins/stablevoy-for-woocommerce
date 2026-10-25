<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

use Stablevoy\WooCommerce\Guard\MoneyConverter;
use WC_Order;

final class WcOrderRepository implements OrderRepository
{
    public function __construct(private readonly MoneyConverter $money)
    {
    }

    public function find(int $orderId): ?PayableOrder
    {
        $order = wc_get_order($orderId);
        return $order instanceof WC_Order ? new WcOrder($order, $this->money) : null;
    }
}
