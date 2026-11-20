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
            $store->evmPayoutNeedsReview(),
            $store->evmNetworksBlocked,
            $store->webhookHealth?->status,
            $store->webhookHealth?->failedAttempts ?? 0,
            $store->webhookHealth?->pausesAt,
            self::currencies($client, $store->id),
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
