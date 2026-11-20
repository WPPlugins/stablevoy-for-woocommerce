<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use StablevoyWooVendor\Stablevoy\Model\Currency;

/**
 * One currency an invoice of this store can be priced in, as the API answers it for the store key
 * (GET /v1/stores/{id}/currencies). Kept small and plain because it is cached with the checkout terms.
 */
final class ShopCurrency
{
    public function __construct(
        public readonly string $code,
        /** Decimal places of the smallest unit: 2 for EUR, 0 for JPY. */
        public readonly int $exponent,
        /** US dollars for one unit that an invoice created now would use; null: such an invoice is refused right now. */
        public readonly ?string $usdPerUnit,
        /** 'ecb', 'merchant' (the store's own fixed rate) or 'usd'; null with no rate. */
        public readonly ?string $rateSource,
        /** The store's own fixed rate is more than 10% away from the market rate. */
        public readonly bool $ownRateDiverges,
    ) {
    }

    /**
     * An order total in this currency's smallest units as US cents, rounded up as the API rounds it. Only an estimate
     * for showing or hiding the payment method against the invoice range: the API converts the real price at creation.
     */
    public function estimateUsdCents(int $amount): ?int
    {
        if ($this->usdPerUnit === null) {
            return null;
        }
        return (int) ceil($amount * (float) $this->usdPerUnit * 100 / 10 ** $this->exponent);
    }

    public static function fromSdk(Currency $currency): self
    {
        return new self(
            $currency->code,
            $currency->exponent,
            $currency->effective?->usdPerUnit,
            $currency->effective?->source,
            $currency->store?->divergesFromMarket ?? false,
        );
    }
}
