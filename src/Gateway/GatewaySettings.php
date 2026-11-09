<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Gateway;

use StablevoyWooVendor\Stablevoy\Key\KeyCheck;
use StablevoyWooVendor\Stablevoy\Key\KeyFormat;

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
        // Both key formats (svk_ with a checksum, and the older sk_); a checksummed key with a wrong or missing character is named as such.
        $key = KeyFormat::checkApiKey($this->apiKey);
        if ($key !== KeyCheck::Ok) {
            $missing[] = $key === KeyCheck::Mistyped ? __('API key (a character is wrong or missing: copy it again)', 'stablevoy-for-woocommerce') : __('API key', 'stablevoy-for-woocommerce');
        }
        $secret = KeyFormat::checkWebhookSecret($this->webhookSecret);
        if ($secret !== KeyCheck::Ok) {
            $missing[] = $secret === KeyCheck::Mistyped ? __('Webhook signing secret (a character is wrong or missing: copy it again)', 'stablevoy-for-woocommerce') : __('Webhook signing secret', 'stablevoy-for-woocommerce');
        }
        return $missing;
    }
}
