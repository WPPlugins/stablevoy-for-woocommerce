<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

interface OrderRepository
{
    public function find(int $orderId): ?PayableOrder;
}
