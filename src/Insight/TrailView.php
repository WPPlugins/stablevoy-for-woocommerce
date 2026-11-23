<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

use StablevoyWooVendor\Stablevoy\Model\CheckoutSurface;
use StablevoyWooVendor\Stablevoy\Model\CheckoutTrail;

/** The steps of one invoice as lines of the order card: time and what happened, oldest first. */
final class TrailView
{
    /** @param \Closure(\DateTimeImmutable): string $formatTime the shop's date and time format */
    public function __construct(private readonly \Closure $formatTime)
    {
    }

    /** @return list<string> */
    public function lines(CheckoutTrail $trail): array
    {
        $labels = self::labels();
        $lines = [];
        foreach ($trail->steps as $step) {
            // A step the API added after this release is shown by its name rather than dropped.
            $label = $labels[$step->step] ?? $step->step;
            if ($step->surface === CheckoutSurface::WIDGET) {
                /* translators: %s: a step of the payment page, such as "Opened the payment page" */
                $label = sprintf(__('%s (widget)', 'stablevoy-for-woocommerce'), $label);
            }
            $lines[] = ($this->formatTime)($step->at) . ': ' . $label;
        }
        return $lines;
    }

    /** @return array<string, string> the same labels as the trail in the Stablevoy dashboard */
    private static function labels(): array
    {
        return [
            'created' => __('Created', 'stablevoy-for-woocommerce'),
            'opened' => __('Opened the payment page', 'stablevoy-for-woocommerce'),
            'option_changed' => __('Changed the network or token', 'stablevoy-for-woocommerce'),
            'details_copied' => __('Copied the amount or address', 'stablevoy-for-woocommerce'),
            'wallet_started' => __('Started paying from a wallet', 'stablevoy-for-woocommerce'),
            'wallet_rejected' => __('Cancelled in the wallet', 'stablevoy-for-woocommerce'),
            'wallet_failed' => __('Wallet error', 'stablevoy-for-woocommerce'),
            'tx_sent' => __('Sent the payment from a wallet', 'stablevoy-for-woocommerce'),
            'detected' => __('Payment seen on chain', 'stablevoy-for-woocommerce'),
            'paid' => __('Paid', 'stablevoy-for-woocommerce'),
            'expired' => __('Expired', 'stablevoy-for-woocommerce'),
            'cancelled' => __('Cancelled', 'stablevoy-for-woocommerce'),
        ];
    }
}
