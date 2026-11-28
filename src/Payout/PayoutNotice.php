<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Payout;

use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;
use Stablevoy\WooCommerce\Api\CheckoutTerms;
use Stablevoy\WooCommerce\Connection\AdminAlert;

/**
 * The admin notice that asks the merchant to confirm the payout wallets the Stablevoy API names for the store: on a shop
 * connected before 1.14.0 (decision D3), and after a wallet change (decision D1, the changed networks are not offered
 * until then). The Confirm link carries exactly the shown wallets.
 */
final class PayoutNotice
{
    /** @param \Closure(PayoutAnchor): string $confirmUrl */
    public function __construct(
        private readonly PayoutWalletStore $wallets,
        private readonly PayoutReview $review,
        private readonly \Closure $confirmUrl,
    ) {
    }

    public function for(CheckoutTerms $terms): ?AdminAlert
    {
        $confirmed = $this->wallets->confirmed();
        $pending = $this->review->toConfirm($confirmed, $terms->payoutEvm, $terms->payoutTron);
        if ($pending === null) {
            return null;
        }
        $link = ($this->confirmUrl)($pending);
        $label = __('Confirm these wallets', 'stablevoy-for-woocommerce');
        if ($confirmed === null) {
            /* translators: %s: the payout wallets, for example "EVM 0x... , Tron T..." */
            return new AdminAlert('warning', sprintf(__('Stablevoy: confirm your payout wallets. Stablevoy names these for this store: %s. Check them against your own wallet; once confirmed, every payment link carries them and the payment page refuses any other wallet.', 'stablevoy-for-woocommerce'), self::describe($pending)), $link, $label, false);
        }
        /* translators: 1: the wallets confirmed in this shop, 2: the wallets Stablevoy names now */
        return new AdminAlert('error', sprintf(__('Stablevoy: the payout wallet of this store changed. Confirmed in this shop: %1$s. Stablevoy names now: %2$s. Until you confirm it, the payment page does not offer the networks of the changed wallet. If you did not change it, do not confirm: sign in to the Stablevoy dashboard at once and contact Stablevoy support.', 'stablevoy-for-woocommerce'), self::describe($confirmed), self::describe($pending)), $link, $label, false);
    }

    public static function describe(PayoutAnchor $wallets): string
    {
        $parts = [];
        if ($wallets->evm !== null) {
            $parts[] = 'EVM ' . $wallets->evm;
        }
        if ($wallets->tron !== null) {
            $parts[] = 'Tron ' . $wallets->tron;
        }
        return implode(', ', $parts);
    }
}
