<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

use StablevoyWooVendor\Stablevoy\Webhook\WebhookEvent as SdkWebhookEvent;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Order\WebhookOutcome;
use Stablevoy\WooCommerce\Support\PluginLog;

/**
 * api_key.leaked and webhook_secret.leaked (spec SPEC-plugins-leaks-webhook-health 3.1): answered 200 so the endpoint is
 * never counted as failing for them, logged, and kept for the admin notice when the leaked secret is the one this shop uses.
 * A store can have several API keys; a leak of another one is only logged (the dashboard and Telegram tell the merchant).
 */
final class KeyLeakHandler
{
    public const TYPES = ['api_key.leaked', 'webhook_secret.leaked'];

    /** @param \Closure(): GatewaySettings $settings */
    public function __construct(
        private readonly KeyLeakStore $store,
        private readonly \Closure $settings,
        private readonly PluginLog $log,
    ) {
    }

    public function handle(SdkWebhookEvent $event): WebhookOutcome
    {
        $leak = KeyLeak::fromEvent($event->type, $event->data);
        if ($leak === null) {
            // Signed by Stablevoy but without the documented fields: refused, so the delivery log shows it.
            return new WebhookOutcome(400, 'malformed leak event');
        }
        $settings = ($this->settings)();
        $saved = $leak->kind === KeyLeak::API_KEY ? $settings->apiKey : $settings->webhookSecret;
        $own = $leak->matches($saved);
        $this->log->warning(sprintf('Stablevoy: GitHub found a %s (%s...) in public code at %s%s', $leak->kind === KeyLeak::API_KEY ? 'Stablevoy API key' : 'webhook signing secret', $leak->prefix, $leak->url, $own ? '; it is the one this shop uses' : '; not the one this shop uses'));
        if ($own) {
            $this->store->save($leak);
        }
        return new WebhookOutcome(200, $own ? 'leak recorded' : 'leak of another key noted');
    }
}
