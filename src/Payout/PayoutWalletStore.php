<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Payout;

use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;

/**
 * The payout wallets the merchant confirmed in this shop (spec SPEC-shop-payout-anchor 4.5), put in every payment link,
 * and which wallet change the site admin was already emailed about.
 */
interface PayoutWalletStore
{
    public function confirmed(): ?PayoutAnchor;

    public function confirm(PayoutAnchor $wallets): void;

    public function wasNotified(string $change): bool;

    public function rememberNotified(string $change): void;
}
