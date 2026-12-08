<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

use StablevoyWooVendor\Stablevoy\Model\InvoiceSource;
use StablevoyWooVendor\Stablevoy\Webhook\WebhookEvent as SdkWebhookEvent;

/**
 * Events of Stablevoy subscriptions (spec SPEC-plugins-subscriptions-wp72 3.2): every subscription.* event, and an invoice.*
 * event of a subscription period invoice. A subscription is billed by Stablevoy itself, never through a WooCommerce order,
 * so none of them can belong to an order of this shop: they are answered 200 and never reach the order logic. An invoice
 * without an order reference that is not a period invoice still goes there and is refused as before.
 */
final class SubscriptionEventFilter
{
    private const PREFIX = 'subscription.';

    public function isSubscriptionEvent(SdkWebhookEvent $event): bool
    {
        return str_starts_with($event->type, self::PREFIX)
            || $event->invoice?->source?->kind === InvoiceSource::SUBSCRIPTION;
    }
}
