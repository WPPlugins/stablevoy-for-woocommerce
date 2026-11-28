<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Payout;

use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;

/**
 * Compares the payout wallets the Stablevoy API names for the store now with the ones confirmed in this shop. The API
 * wallets are only ever shown to the merchant to confirm; they never become the anchor by themselves (decision D1).
 */
final class PayoutReview
{
    /**
     * The API wallets the merchant still has to confirm: all of them while nothing is confirmed (decision D3), or when any
     * family differs from the confirmed one. Null when they match or the API names no wallet.
     */
    public function toConfirm(?PayoutAnchor $confirmed, ?string $apiEvm, ?string $apiTron): ?PayoutAnchor
    {
        if ($apiEvm === null && $apiTron === null) {
            return null;
        }
        $api = new PayoutAnchor($apiEvm, $apiTron);
        if ($confirmed === null) {
            return $api;
        }
        $same = self::sameFamily($confirmed->evm, $apiEvm, $confirmed) && self::sameFamily($confirmed->tron, $apiTron, $confirmed);
        return $same ? null : $api;
    }

    private static function sameFamily(?string $confirmed, ?string $api, PayoutAnchor $anchor): bool
    {
        return $confirmed === null ? $api === null : $api !== null && $anchor->accepts($api);
    }
}
