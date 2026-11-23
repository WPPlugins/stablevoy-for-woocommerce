<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

/** One of the named periods the payment page card offers, the same list as the Stablevoy dashboard card. */
final class FunnelPeriod
{
    /** The period the card opens with. */
    public const INITIAL = 'last_30_days';

    private const NAMES = ['last_7_days', 'last_30_days', 'this_month', 'last_month', 'last_3_months'];

    private function __construct(public readonly string $name)
    {
    }

    /** Null for any name outside the list: the caller refuses it, nothing is replaced by a default. */
    public static function find(string $name): ?self
    {
        return in_array($name, self::NAMES, true) ? new self($name) : null;
    }

    /** @return array<string, string> period names to their labels, in the order of the select */
    public static function choices(): array
    {
        return [
            'last_7_days' => __('Last 7 days', 'stablevoy-for-woocommerce'),
            'last_30_days' => __('Last 30 days', 'stablevoy-for-woocommerce'),
            'this_month' => __('This month', 'stablevoy-for-woocommerce'),
            'last_month' => __('Last month', 'stablevoy-for-woocommerce'),
            'last_3_months' => __('Last 3 months', 'stablevoy-for-woocommerce'),
        ];
    }
}
