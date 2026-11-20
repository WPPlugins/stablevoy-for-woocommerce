<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Guard;

use Stablevoy\WooCommerce\Api\CheckoutTerms;

/**
 * Invoices are priced in US dollars, or in another currency the API converts once at creation (spec SPEC-multicurrency
 * 3.7). The plugin never converts and never assumes a rate: a currency the API does not take, one with no fresh rate,
 * or prices with more decimals than the currency has hide the payment method, and the reason is shown in the admin.
 */
final class CurrencyGuard
{
    public const USD = 'USD';

    /**
     * @param int $shopDecimals price decimals the shop uses (wc_get_price_decimals)
     * @param CheckoutTerms|null $terms null while the API cannot be reached (that is reported on its own)
     */
    public function verdict(string $currency, int $shopDecimals, ?CheckoutTerms $terms): CurrencyVerdict
    {
        if ($currency === self::USD) {
            return $shopDecimals <= 2
                ? CurrencyVerdict::accepted(__('USD.', 'stablevoy-for-woocommerce'), null)
                /* translators: %d: number of price decimals set in WooCommerce */
                : CurrencyVerdict::refused(sprintf(__('Prices are shown with %d decimals, but US dollars have 2. Set "Number of decimals" to 2 or fewer in WooCommerce, General settings.', 'stablevoy-for-woocommerce'), $shopDecimals));
        }
        if ($terms === null) {
            /* translators: %s: the store's currency code, for example EUR */
            return CurrencyVerdict::refused(sprintf(__('Your store is priced in %s. Whether Stablevoy can take it is checked with the Stablevoy API, which has not answered yet: connect the plugin, or wait a minute if the API could not be reached.', 'stablevoy-for-woocommerce'), $currency));
        }
        $known = $terms->currency($currency);
        if ($known === null) {
            /* translators: 1: the store's currency code, 2: comma-separated list of supported currency codes */
            return CurrencyVerdict::refused(sprintf(__('Your store is priced in %1$s, which Stablevoy does not support, so the payment method is hidden. Supported: %2$s.', 'stablevoy-for-woocommerce'), $currency, implode(', ', array_keys($terms->currencies))));
        }
        if ($shopDecimals > $known->exponent) {
            /* translators: 1: number of price decimals set in WooCommerce, 2: currency code, 3: decimals of that currency */
            return CurrencyVerdict::refused(sprintf(__('Prices are shown with %1$d decimals, but %2$s has %3$d, so the payment method is hidden. Set "Number of decimals" to %3$d or fewer in WooCommerce, General settings.', 'stablevoy-for-woocommerce'), $shopDecimals, $currency, $known->exponent));
        }
        if ($known->usdPerUnit === null) {
            /* translators: %s: the store's currency code */
            return CurrencyVerdict::refused(sprintf(__('Stablevoy has no fresh exchange rate for %s right now, so the payment method is hidden until it has one. You can set your own fixed rate for the store in the Stablevoy dashboard.', 'stablevoy-for-woocommerce'), $currency));
        }
        $diverges = $known->ownRateDiverges ? ' ' . __('Your own rate is more than 10% away from the market rate; check it in the Stablevoy dashboard.', 'stablevoy-for-woocommerce') : '';
        return CurrencyVerdict::accepted(sprintf(
            /* translators: 1: currency code, 2: US dollars for one unit, 3: where the rate comes from */
            __('%1$s. Each invoice is converted to US dollars when it is created, now 1 %1$s = %2$s USD (%3$s).', 'stablevoy-for-woocommerce'),
            $currency,
            $known->usdPerUnit,
            $known->rateSource === 'merchant' ? __('your own rate, set in the Stablevoy dashboard', 'stablevoy-for-woocommerce') : __('ECB reference rate, checked against Coinbase', 'stablevoy-for-woocommerce'),
        ) . $diverges, $known);
    }
}
