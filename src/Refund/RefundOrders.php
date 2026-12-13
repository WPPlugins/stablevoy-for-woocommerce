<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

interface RefundOrders
{
    public function find(int $orderId): ?RefundOrder;
}
