<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

use StablevoyWooVendor\Stablevoy\Model\InvoicePricing;
use Stablevoy\WooCommerce\Guard\MoneyConverter;

/** One sentence with the price of an invoice in another currency, the US dollars it became and the rate used. */
final class PriceLine
{
    public function __construct(private readonly MoneyConverter $money)
    {
    }

    public function of(InvoicePricing $pricing, int $amountUsdCents): string
    {
        return sprintf(
            /* translators: 1: price, 2: currency code, 3: US dollar amount, 4: US dollars for one unit, 5: source of the rate, 6: date and time of the rate in UTC */
            __('%1$s %2$s is %3$s USD to pay in USDT or USDC, at 1 %2$s = %4$s USD (%5$s, %6$s UTC).', 'stablevoy-for-woocommerce'),
            $this->money->toDecimal($pricing->amount, $pricing->exponent),
            $pricing->currency,
            $this->money->toDecimal($amountUsdCents, 2),
            $pricing->usdPerUnit,
            $pricing->rateSource === 'merchant' ? __('the store rate', 'stablevoy-for-woocommerce') : __('ECB reference rate', 'stablevoy-for-woocommerce'),
            $pricing->rateAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i'),
        );
    }
}
