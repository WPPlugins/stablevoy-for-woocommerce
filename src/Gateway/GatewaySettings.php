<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Gateway;

/** The gateway's saved options, read in one place. Empty means "not configured", never a default. */
final class GatewaySettings
{
    public function __construct(
        public readonly string $apiBaseUrl,
        public readonly string $apiKey,
        public readonly string $webhookSecret,
        /** How the buyer pays: on the Stablevoy payment page (false, the default) or in the widget on this shop. */
        public readonly bool $widget = false,
    ) {
    }

    /** @return list<string> names of missing settings */
    public function missing(): array
    {
        $missing = [];
        if ($this->apiBaseUrl === '' || !str_starts_with($this->apiBaseUrl, 'https://')) {
            $missing[] = __('API URL (https)', 'stablevoy-for-woocommerce');
        }
        if (preg_match('/^sk_(live|test)_/', $this->apiKey) !== 1) {
            $missing[] = __('API key', 'stablevoy-for-woocommerce');
        }
        if (!str_starts_with($this->webhookSecret, 'whsec_')) {
            $missing[] = __('Webhook signing secret', 'stablevoy-for-woocommerce');
        }
        return $missing;
    }
}
