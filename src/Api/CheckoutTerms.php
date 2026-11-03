<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use StablevoyWooVendor\Stablevoy\Client;
use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use StablevoyWooVendor\Stablevoy\Exception\UnexpectedResponseException;

/**
 * What decides whether the payment method is offered: the effective invoice range (the stricter of the platform bounds
 * and the store's own limits) and the networks that can be paid, which need a payout wallet on the Stablevoy account.
 */
final class CheckoutTerms
{
    /**
     * @param list<string> $enabledNetworks
     * @param list<string> $networksWithoutPayout enabled networks with no payout wallet: buyers are not offered them
     */
    public function __construct(
        public readonly int $minUsdCents,
        public readonly int $maxUsdCents,
        public readonly array $enabledNetworks,
        public readonly array $networksWithoutPayout,
    ) {
    }

    /** @throws StablevoyException */
    public static function read(Client $client): self
    {
        $platform = $client->platform()->limits();
        $store = $client->stores()->current();
        if ($platform->minInvoiceUsdCents <= 0 || $platform->maxInvoiceUsdCents <= 0) {
            throw new UnexpectedResponseException('The API returned no invoice limits');
        }
        return new self(
            max($platform->minInvoiceUsdCents, $store->minInvoiceUsdCents ?? 0),
            min($platform->maxInvoiceUsdCents, $store->maxInvoiceUsdCents ?? $platform->maxInvoiceUsdCents),
            $store->enabledNetworks,
            $store->networksWithoutPayout,
        );
    }

    /** False when no enabled network has a payout wallet: Stablevoy refuses every invoice (payout_address_not_set). */
    public function canAcceptPayments(): bool
    {
        return array_diff($this->enabledNetworks, $this->networksWithoutPayout) !== [];
    }

    public function allows(int $amountUsdCents): bool
    {
        return $this->canAcceptPayments() && $amountUsdCents >= $this->minUsdCents && $amountUsdCents <= $this->maxUsdCents;
    }
}
