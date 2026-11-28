<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Payout;

use StablevoyWooVendor\Stablevoy\Checkout\CheckoutLink;
use StablevoyWooVendor\Stablevoy\Exception\PayoutMismatchException;
use StablevoyWooVendor\Stablevoy\Exception\UnexpectedResponseException;
use StablevoyWooVendor\Stablevoy\Model\CreatedInvoice;
use Stablevoy\WooCommerce\Order\PayableOrder;

/**
 * Turns a new invoice into the link the buyer is sent to (spec SPEC-shop-payout-anchor 4.5). With confirmed wallets the
 * link carries them after #, so the Stablevoy payment page refuses any other wallet. Networks that pay elsewhere are left
 * out by the page and noted on the order; with none left the payment stops here. The site admin is emailed once per change.
 * Without confirmed wallets (a shop connected before 1.14.0, decision D3) the link stays unanchored until the merchant
 * confirms them in the admin notice.
 */
final class PayoutGuard
{
    public function __construct(
        private readonly PayoutWalletStore $wallets,
        private readonly CheckoutLink $links,
        private readonly AdminMailer $mailer,
        private readonly string $settingsUrl,
    ) {
    }

    /**
     * The address to send the buyer to, or null when no network of the invoice pays to a confirmed wallet.
     *
     * @throws UnexpectedResponseException when the answer points the buyer to another site
     */
    public function link(CreatedInvoice $created, PayableOrder $order): ?string
    {
        $confirmed = $this->wallets->confirmed();
        if ($confirmed === null) {
            return $created->checkoutUrl;
        }
        try {
            $link = $this->links->for($created, $confirmed);
        } catch (PayoutMismatchException $e) {
            $order->addNote(__('Stablevoy: payment stopped. No network of the invoice pays to the payout wallet confirmed in this shop, so the customer was not sent to pay. If you changed the wallet in Stablevoy, confirm it in the Stablevoy settings of this shop; if you did not, contact Stablevoy support.', 'stablevoy-for-woocommerce'));
            $this->notify($confirmed->fragment(), $e->getMessage());
            return null;
        }
        $order->setPayoutAnchor($confirmed);
        if ($link->mismatchedNetworks !== []) {
            $networks = implode(', ', $link->mismatchedNetworks);
            /* translators: %s: comma-separated network names, for example tron */
            $order->addNote(sprintf(__('Stablevoy: %s pay to another wallet than the one confirmed in this shop, so the payment page does not offer them. Confirm the new wallet in the Stablevoy settings if you changed it.', 'stablevoy-for-woocommerce'), $networks));
            /* translators: %s: comma-separated network names */
            $this->notify($confirmed->fragment(), sprintf(__('These networks of the store pay to another wallet than the confirmed one: %s.', 'stablevoy-for-woocommerce'), $networks));
        }
        return $link->url;
    }

    private function notify(string $confirmed, string $detail): void
    {
        $change = hash('sha256', $confirmed . '|' . $detail);
        if ($this->wallets->wasNotified($change)) {
            return;
        }
        $this->mailer->send(
            __('Stablevoy: the payout wallet differs from the one confirmed in your shop', 'stablevoy-for-woocommerce'),
            /* translators: 1: what differs, 2: link to the Stablevoy settings of the shop */
            sprintf(__("Stablevoy invoices of your shop pay to a wallet you did not confirm in the shop. %1\$s\n\nThe payment page offers buyers only the networks that pay to your confirmed wallet. If you changed the payout wallet in Stablevoy, confirm the new one here: %2\$s\nIf you did not change it, sign in to the Stablevoy dashboard at once and contact Stablevoy support.", 'stablevoy-for-woocommerce'), $detail, $this->settingsUrl),
        );
        $this->wallets->rememberNotified($change);
    }
}
