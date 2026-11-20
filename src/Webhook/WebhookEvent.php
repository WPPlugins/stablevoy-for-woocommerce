<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

use StablevoyWooVendor\Stablevoy\Model\Payment;
use StablevoyWooVendor\Stablevoy\Webhook\WebhookEvent as SdkWebhookEvent;

/** The fields of a delivery the plugin acts on. Built only from an event the SDK verified (WebhookController). */
final class WebhookEvent
{
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly ?string $invoiceId,
        public readonly ?string $externalReference,
        public readonly ?int $amountUsdCents,
        public readonly ?string $holdReason,
        /** @var list<string> Network keys of the payments the invoice has received so far. */
        public readonly array $paymentNetworks = [],
        /** For an invoice priced in another currency than USD: its ISO code, amount in smallest units and their decimals. */
        public readonly ?string $priceCurrency = null,
        public readonly ?int $priceAmount = null,
        public readonly ?int $priceExponent = null,
    ) {
    }

    /** Tron payments go straight to the merchant's wallet (no deposit contract, no sweep), which the order note says. */
    public function paidOnTron(): bool
    {
        foreach ($this->paymentNetworks as $network) {
            if (str_starts_with($network, 'tron')) {
                return true;
            }
        }
        return false;
    }

    /** The fields the plugin acts on, from an event the SDK verified and read. */
    public static function fromSdk(SdkWebhookEvent $event): self
    {
        $invoice = $event->invoice;
        return new self(
            $event->id,
            $event->type,
            $invoice?->id,
            $invoice?->externalReference,
            $invoice?->amountUsdCents,
            $invoice?->holdReason,
            array_map(static fn (Payment $payment): string => $payment->network, $invoice->payments ?? []),
            $invoice?->pricing?->currency,
            $invoice?->pricing?->amount,
            $invoice?->pricing?->exponent,
        );
    }
}
