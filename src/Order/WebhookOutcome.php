<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

/** HTTP status the webhook endpoint answers with, and why. 4xx tells Stablevoy not to retry. */
final class WebhookOutcome
{
    public function __construct(
        public readonly int $status,
        public readonly string $message,
    ) {
    }
}
