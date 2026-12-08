<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use StablevoyWooVendor\Stablevoy\Model\Limits;
use StablevoyWooVendor\Stablevoy\Model\Network;
use StablevoyWooVendor\Stablevoy\Model\PayoutSources;
use Stablevoy\WooCommerce\Api\ApiFailure;
use Stablevoy\WooCommerce\Api\CheckoutTerms;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Guard\CurrencyVerdict;

/**
 * What the settings screen shows: local checks that need no network (fields, currency) and, on request, a live
 * check against the API with the saved key (store, webhook URL, payout wallet, invoice range). Every failing line says
 * what to do.
 */
final class ConnectionCheck
{
    public function __construct(
        private readonly StablevoyClientFactory $clients,
    ) {
    }

    /** @return list<CheckLine> */
    public function local(GatewaySettings $settings, CurrencyVerdict $currency): array
    {
        $missing = $settings->missing();
        return [
            new CheckLine(
                __('Settings filled in', 'stablevoy-for-woocommerce'),
                $missing === [],
                $missing === []
                    ? __('API URL, API key and webhook secret are set.', 'stablevoy-for-woocommerce')
                    /* translators: %s: comma-separated list of missing settings */
                    : sprintf(__('Missing or invalid: %s. Copy them from the WooCommerce card on the Integrations tab of your store in the Stablevoy dashboard.', 'stablevoy-for-woocommerce'), implode(', ', $missing)),
            ),
            new CheckLine(
                __('Store currency', 'stablevoy-for-woocommerce'),
                $currency->ok,
                $currency->detail,
                // Accepted, but the store's own rate is far from the market: a warning, never a plain check mark.
                $currency->currency?->ownRateDiverges ?? false,
            ),
        ];
    }

    /**
     * @param string $shopUrl this shop's home URL: in widget mode the store website in Stablevoy must have its origin
     * @return list<CheckLine>
     */
    public function live(GatewaySettings $settings, string $expectedWebhookUrl, string $shopUrl): array
    {
        $connection = __('Connection', 'stablevoy-for-woocommerce');
        if ($settings->missing() !== []) {
            return [new CheckLine($connection, false, __('Fill in and save the settings first, then test again.', 'stablevoy-for-woocommerce'))];
        }
        $client = $this->clients->create($settings);
        try {
            $store = $client->stores()->current();
            $limits = CheckoutTerms::read($client);
            $platform = $client->platform()->limits();
            $families = self::families($store->enabledNetworks, $client->platform()->networks());
        } catch (StablevoyException $e) {
            return [new CheckLine($connection, false, $this->explain($e, $settings))];
        }
        $webhookOk = $store->webhookUrl !== null && rtrim($store->webhookUrl, '/') === rtrim($expectedWebhookUrl, '/');
        $connected = $store->status === 'active'
            /* translators: %s: store name in Stablevoy */
            ? sprintf(__('Connected to the store "%s".', 'stablevoy-for-woocommerce'), $store->name)
            /* translators: %s: store name in Stablevoy */
            : sprintf(__('Connected to the store "%s" (the store is disabled in Stablevoy, so no invoices can be created).', 'stablevoy-for-woocommerce'), $store->name);
        if ($webhookOk) {
            $webhook = __('Stablevoy sends payment events to this shop.', 'stablevoy-for-woocommerce');
        } elseif ($store->webhookUrl === null) {
            /* translators: %s: this shop's webhook URL */
            $webhook = sprintf(__('No webhook URL is set in Stablevoy. Set it to %s in the dashboard.', 'stablevoy-for-woocommerce'), $expectedWebhookUrl);
        } else {
            /* translators: 1: webhook URL set in Stablevoy, 2: this shop's webhook URL */
            $webhook = sprintf(__('Stablevoy sends events to %1$s. Set it to %2$s in the dashboard.', 'stablevoy-for-woocommerce'), $store->webhookUrl, $expectedWebhookUrl);
        }
        $minutes = $store->invoiceLifetimeMinutes ?? $platform->defaultInvoiceLifetimeMinutes;
        $window = $store->invoiceLifetimeMinutes === null
            /* translators: %d: minutes */
            ? sprintf(__('Customers have %d minutes to pay (the Stablevoy default). Change it in the Stablevoy dashboard, store Settings, Payment window.', 'stablevoy-for-woocommerce'), $minutes)
            /* translators: %d: minutes */
            : sprintf(__('Customers have %d minutes to pay, as set in the Stablevoy dashboard (store Settings, Payment window).', 'stablevoy-for-woocommerce'), $minutes);
        $lines = [
            new CheckLine($connection, true, $connected),
            new CheckLine(__('Webhook URL', 'stablevoy-for-woocommerce'), $webhookOk, $webhook),
            new CheckLine(
                __('Payout address', 'stablevoy-for-woocommerce'),
                $limits->canAcceptPayments() && !$limits->evmPayoutNeedsReview,
                $this->payout($limits, $store->payoutSources, $families),
                // Payments work, but some networks are not offered: a warning, never a plain check mark.
                $limits->networksWithoutPayout !== [],
            ),
            new CheckLine(__('Invoice range', 'stablevoy-for-woocommerce'), true, $this->range($limits, $platform, $store->enabledNetworks)),
            new CheckLine(__('Payment window', 'stablevoy-for-woocommerce'), true, $window),
        ];
        if ($settings->widget) {
            $lines[] = $this->widget($store->websiteUrl, $shopUrl);
        }
        return $lines;
    }

    /**
     * The order totals that can be paid. When the largest is the platform cap per invoice, the line says how the merchant
     * raises it: verifying the store website domain in the dashboard (spec SPEC-plugins-subscriptions-wp72 3.3).
     *
     * @param list<string> $networks
     */
    private function range(CheckoutTerms $limits, Limits $platform, array $networks): string
    {
        $range = sprintf(
            /* translators: 1: smallest order total in USD, 2: largest order total in USD, 3: comma-separated network names */
            __('Orders from %1$s to %2$s USD can be paid. Networks: %3$s.', 'stablevoy-for-woocommerce'),
            number_format($limits->minUsdCents / 100, 2),
            number_format($limits->maxUsdCents / 100, 2),
            $networks === [] ? __('none', 'stablevoy-for-woocommerce') : implode(', ', $networks),
        );
        if ($limits->maxUsdCents !== $platform->maxInvoiceUsdCents) {
            return $range;
        }
        return $range . ' ' . __('Verify the store website domain in the Stablevoy dashboard (store Settings) to raise the cap per invoice.', 'stablevoy-for-woocommerce');
    }

    /** The payment page shows itself in the widget only on the store website (spec SPEC-widget C.2). */
    private function widget(?string $websiteUrl, string $shopUrl): CheckLine
    {
        $label = __('Payment widget', 'stablevoy-for-woocommerce');
        $shop = self::origin($shopUrl);
        if ($websiteUrl === null) {
            /* translators: %s: this shop's address */
            return new CheckLine($label, false, sprintf(__('No store website is set in Stablevoy, so the widget shows customers no payment details. Set it to %s in the dashboard, store Settings.', 'stablevoy-for-woocommerce'), $shop));
        }
        if (self::origin($websiteUrl) !== $shop) {
            /* translators: 1: store website set in Stablevoy, 2: this shop's address */
            return new CheckLine($label, false, sprintf(__('The store website in Stablevoy is %1$s, but this shop is %2$s, so the widget shows customers no payment details. Set the website to %2$s in the dashboard, store Settings.', 'stablevoy-for-woocommerce'), $websiteUrl, $shop));
        }
        return new CheckLine($label, true, __('The store website in Stablevoy is this shop, so the widget can show the payment page here.', 'stablevoy-for-woocommerce'));
    }

    private static function origin(string $url): string
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return $url;
        }
        return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /** @param list<string> $families the payout families of the store's networks */
    private function payout(CheckoutTerms $terms, PayoutSources $sources, array $families): string
    {
        if ($terms->blockedOnlyByEvmReview()) {
            return __('The EVM payout address of this store is not confirmed in the Stablevoy dashboard (or it changed since you confirmed it), so every invoice is refused and the payment method is hidden. Review it on the dashboard.', 'stablevoy-for-woocommerce');
        }
        if ($terms->evmPayoutNeedsReview && $terms->canAcceptPayments()) {
            /* translators: %s: comma-separated network keys */
            return sprintf(__('The EVM payout address of this store is not confirmed in the Stablevoy dashboard (or it changed since you confirmed it). Buyers are not offered %s until you review it there.', 'stablevoy-for-woocommerce'), implode(', ', $terms->evmNetworksBlocked));
        }
        if (!$terms->canAcceptPayments()) {
            return __('No payout address is set in Stablevoy for any network of the store, so every invoice is refused and the payment method is hidden. Set one on the dashboard for your account, or for this store in its Settings.', 'stablevoy-for-woocommerce');
        }
        if ($terms->networksWithoutPayout !== []) {
            /* translators: %s: comma-separated network names */
            return sprintf(__('No payout address for: %s. Buyers are not offered these networks; set the address in Stablevoy (for your account, or for this store in its Settings) or turn them off.', 'stablevoy-for-woocommerce'), implode(', ', $terms->networksWithoutPayout));
        }
        return __('Every network of the store has a payout address.', 'stablevoy-for-woocommerce') . ' ' . PayoutSourceText::describe($sources, $families);
    }

    /**
     * The payout families ('evm', 'tron') of the store's enabled networks, from the network list of the API.
     *
     * @param list<string> $enabled
     * @param list<Network> $networks
     * @return list<string>
     */
    private static function families(array $enabled, array $networks): array
    {
        $families = [];
        foreach ($networks as $network) {
            if (in_array($network->key, $enabled, true)) {
                $families[$network->family] = $network->family;
            }
        }
        ksort($families);
        return array_values($families);
    }

    private function explain(StablevoyException $e, GatewaySettings $settings): string
    {
        $status = ApiFailure::status($e);
        $code = ApiFailure::code($e);
        if ($status === 401) {
            $kind = preg_match('/^s(v)?k_test_/', $settings->apiKey) === 1 ? __('a testnet key (svk_test_ or sk_test_)', 'stablevoy-for-woocommerce') : __('a live key (svk_live_ or sk_live_)', 'stablevoy-for-woocommerce');
            /* translators: 1: error message from the API, 2: which kind of key is saved */
            return sprintf(__('The API rejected the key (%1$s). It is %2$s: make sure it comes from the same Stablevoy as the API URL and has not been revoked.', 'stablevoy-for-woocommerce'), $e->getMessage(), $kind);
        }
        if ($code === 'network_error') {
            /* translators: 1: configured API URL, 2: the network error */
            return sprintf(__('Could not reach the API at %1$s: %2$s', 'stablevoy-for-woocommerce'), $settings->apiBaseUrl, $e->getMessage());
        }
        /* translators: 1: HTTP status, 2: error code, 3: error message */
        return sprintf(__('The API answered %1$d (%2$s): %3$s', 'stablevoy-for-woocommerce'), $status, $code, $e->getMessage());
    }
}
