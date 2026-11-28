<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use StablevoyWooVendor\Stablevoy\Client;
use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use StablevoyWooVendor\Stablevoy\Exception\UnexpectedResponseException;

/**
 * What decides whether the payment method is offered: the invoice range the API gives for the store (the account bounds
 * narrowed by the store's own limits; never computed here) and the networks that can be paid, which need a payout wallet
 * on the Stablevoy account.
 */
final class CheckoutTerms
{
    /**
     * @param list<string> $enabledNetworks
     * @param list<string> $networksWithoutPayout enabled networks with no payout wallet: buyers are not offered them
     * @param list<string> $evmNetworksBlocked enabled EVM networks left out while the EVM payout wallet is not confirmed
     */
    public function __construct(
        public readonly int $minUsdCents,
        public readonly int $maxUsdCents,
        public readonly array $enabledNetworks,
        public readonly array $networksWithoutPayout,
        public readonly bool $evmPayoutNeedsReview,
        public readonly array $evmNetworksBlocked,
        /** State of the webhook endpoint: 'active', 'failing' or 'paused' (WebhookHealth), null without a webhook URL. */
        public readonly ?string $webhookStatus = null,
        public readonly int $webhookFailedAttempts = 0,
        /** While failing: when it is paused if it keeps failing. */
        public readonly ?\DateTimeImmutable $webhookPausesAt = null,
        /** @var array<string, ShopCurrency> The currencies an invoice of the store can be priced in, by ISO code. */
        public readonly array $currencies = [],
        /** The payout wallets the API names for the store now (spec SPEC-shop-payout-anchor 4.5); shown to confirm, never used as the anchor. */
        public readonly ?string $payoutEvm = null,
        public readonly ?string $payoutTron = null,
    ) {
    }

    /** @throws StablevoyException */
    public static function read(Client $client): self
    {
        $store = $client->stores()->current();
        $range = $store->invoiceRange;
        if ($range->minUsdCents <= 0 || $range->maxUsdCents < $range->minUsdCents) {
            throw new UnexpectedResponseException('The API returned no usable invoice range');
        }
        return new self(
            $range->minUsdCents,
            $range->maxUsdCents,
            $store->enabledNetworks,
            $store->networksWithoutPayout,
            $store->evmPayoutNeedsReview(),
            $store->evmNetworksBlocked,
            $store->webhookHealth?->status,
            $store->webhookHealth?->failedAttempts ?? 0,
            $store->webhookHealth?->pausesAt,
            self::currencies($client, $store->id),
            $store->payoutAddresses->evm,
            $store->payoutAddresses->tron,
        );
    }

    /**
     * @return array<string, ShopCurrency>
     * @throws StablevoyException
     */
    private static function currencies(Client $client, string $storeId): array
    {
        $byCode = [];
        foreach ($client->currencies()->forStore($storeId) as $currency) {
            $byCode[$currency->code] = ShopCurrency::fromSdk($currency);
        }
        if ($byCode === []) {
            throw new UnexpectedResponseException('The API returned no currencies');
        }
        return $byCode;
    }

    public function currency(string $code): ?ShopCurrency
    {
        return $this->currencies[$code] ?? null;
    }

    /**
     * False when no enabled network can be paid: none has a payout wallet (payout_address_not_set), or the rest are EVM
     * networks blocked by an EVM payout wallet that is not confirmed in the dashboard (payout_address_unacknowledged).
     */
    public function canAcceptPayments(): bool
    {
        return array_diff($this->enabledNetworks, $this->networksWithoutPayout, $this->evmNetworksBlocked) !== [];
    }

    /** True when every enabled network has a payout wallet, so a refusal can only come from the blocked EVM networks. */
    public function blockedOnlyByEvmReview(): bool
    {
        return !$this->canAcceptPayments() && array_diff($this->enabledNetworks, $this->networksWithoutPayout) !== [];
    }

    public function allows(int $amountUsdCents): bool
    {
        return $this->canAcceptPayments() && $amountUsdCents >= $this->minUsdCents && $amountUsdCents <= $this->maxUsdCents;
    }
}
