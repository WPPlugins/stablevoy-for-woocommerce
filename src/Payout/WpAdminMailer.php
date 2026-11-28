<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Payout;

use Stablevoy\WooCommerce\Support\PluginLog;

/** wp_mail to the site admin address; a mail that WordPress could not send is logged, never dropped without a word. */
final class WpAdminMailer implements AdminMailer
{
    public function __construct(private readonly PluginLog $log)
    {
    }

    public function send(string $subject, string $body): void
    {
        $to = (string) get_option('admin_email');
        if ($to === '' || !wp_mail($to, $subject, $body)) {
            $this->log->warning('Stablevoy: could not email the site admin: ' . $subject);
        }
    }
}
