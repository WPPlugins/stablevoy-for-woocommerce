<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Payout;

/** Sends a plain text email to the site admin. */
interface AdminMailer
{
    public function send(string $subject, string $body): void;
}
