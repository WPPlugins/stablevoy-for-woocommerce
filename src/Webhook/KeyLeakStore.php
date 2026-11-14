<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

/** The last reported leak of each kind (KeyLeak::API_KEY, KeyLeak::WEBHOOK_SECRET). */
interface KeyLeakStore
{
    public function save(KeyLeak $leak): void;

    public function find(string $kind): ?KeyLeak;
}
