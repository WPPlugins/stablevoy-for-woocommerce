<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

use Stablevoy\WooCommerce\Api\CheckoutTerms;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Webhook\KeyLeak;
use Stablevoy\WooCommerce\Webhook\KeyLeakStore;

/**
 * The key leak and webhook endpoint notices (spec SPEC-plugins-leaks-webhook-health 3.2, 3.3), as values; the plugin prints
 * them on its admin screens. A leak notice stays while the leaked secret is still the saved one; a webhook notice follows
 * the cached store (refreshed every ten minutes).
 */
final class AdminAlerts
{
    /** @param \Closure(\DateTimeImmutable): string $formatDate a date in the site's time zone */
    public function __construct(
        private readonly KeyLeakStore $leaks,
        private readonly \Closure $formatDate,
        private readonly string $dashboardUrl,
    ) {
    }

    /** @return list<AdminAlert> */
    public function for(GatewaySettings $settings, ?CheckoutTerms $terms): array
    {
        $alerts = [];
        $key = $this->leaks->find(KeyLeak::API_KEY);
        if ($key !== null && $key->matches($settings->apiKey)) {
            /* translators: %s: the visible start of the API key */
            $alerts[] = $this->leakAlert($key, sprintf(__('Stablevoy: GitHub found this shop\'s Stablevoy API key (%s...) in public code, and Stablevoy revoked it. Payments stop until you connect the shop again (Connect with Stablevoy in the settings).', 'stablevoy-for-woocommerce'), $key->prefix));
        }
        $secret = $this->leaks->find(KeyLeak::WEBHOOK_SECRET);
        if ($secret !== null && $secret->matches($settings->webhookSecret)) {
            /* translators: %s: the visible start of the webhook signing secret */
            $alerts[] = $this->leakAlert($secret, sprintf(__('Stablevoy: GitHub found this shop\'s webhook signing secret (%s...) in public code. Rotate it in the Stablevoy dashboard and save the new secret here (or connect the shop again).', 'stablevoy-for-woocommerce'), $secret->prefix));
        }
        $webhook = $terms === null ? null : $this->webhookAlert($terms);
        if ($webhook !== null) {
            $alerts[] = $webhook;
        }
        return $alerts;
    }

    private function leakAlert(KeyLeak $leak, string $text): AdminAlert
    {
        $url = $leak->safeUrl();
        return new AdminAlert('error', $text, $url, $url === null ? null : __('Where it was found', 'stablevoy-for-woocommerce'));
    }

    private function webhookAlert(CheckoutTerms $terms): ?AdminAlert
    {
        $open = __('Open the Stablevoy dashboard', 'stablevoy-for-woocommerce');
        if ($terms->webhookStatus === 'paused') {
            return new AdminAlert('error', __('Stablevoy: webhooks to this shop are paused after 24 hours of failed deliveries, so paid orders are not marked as paid. Fix what blocks them, then resume webhooks in the Stablevoy dashboard.', 'stablevoy-for-woocommerce'), $this->dashboardUrl, $open);
        }
        if ($terms->webhookStatus === 'failing') {
            $when = $terms->webhookPausesAt === null ? '' : ' ' . sprintf(
                /* translators: %s: date and time in the site's time zone */
                __('If it keeps failing, webhooks are paused at %s.', 'stablevoy-for-woocommerce'),
                ($this->formatDate)($terms->webhookPausesAt),
            );
            /* translators: %d: number of failed delivery attempts */
            return new AdminAlert('warning', sprintf(__('Stablevoy: webhook deliveries to this shop are failing (%d failed attempts).', 'stablevoy-for-woocommerce'), $terms->webhookFailedAttempts) . $when, $this->dashboardUrl, $open);
        }
        return null;
    }
}
