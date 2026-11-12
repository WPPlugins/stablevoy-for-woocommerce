<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use StablevoyWooVendor\Stablevoy\Model\PayoutSources;

/** Says, per network family, whether the store pays out to its own address or to the account address in Stablevoy. */
final class PayoutSourceText
{
    /** @param list<string> $families the families the store's networks need: 'evm', 'tron' */
    public static function describe(PayoutSources $sources, array $families): string
    {
        $own = [];
        $account = [];
        foreach ($families as $family) {
            $source = $family === 'tron' ? $sources->tron : $sources->evm;
            $label = $family === 'tron' ? 'Tron' : 'EVM';
            if ($source === PayoutSources::STORE) {
                $own[] = $label;
            } elseif ($source === PayoutSources::ACCOUNT) {
                $account[] = $label;
            }
        }
        if ($own === []) {
            return __('Payments go to the payout address of your Stablevoy account.', 'stablevoy-for-woocommerce');
        }
        if ($account === []) {
            return __('Payments go to the payout address set for this store in Stablevoy.', 'stablevoy-for-woocommerce');
        }
        return sprintf(
            /* translators: 1: network families paid to the store address, 2: network families paid to the account address */
            __('%1$s payments go to the payout address set for this store, %2$s payments to the payout address of your Stablevoy account.', 'stablevoy-for-woocommerce'),
            implode(', ', $own),
            implode(', ', $account),
        );
    }
}
