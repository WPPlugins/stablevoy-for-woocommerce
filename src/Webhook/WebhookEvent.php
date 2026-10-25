<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

/** The fields of a delivery the plugin acts on. Built only from a signature-verified body. */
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

    public static function fromJson(string $rawBody): ?self
    {
        $data = json_decode($rawBody, true);
        if (!is_array($data) || !is_string($data['id'] ?? null) || !is_string($data['type'] ?? null)) {
            return null;
        }
        $invoice = $data['data']['invoice'] ?? null;
        $invoice = is_array($invoice) ? $invoice : [];
        return new self(
            $data['id'],
            $data['type'],
            is_string($invoice['id'] ?? null) ? $invoice['id'] : null,
            is_string($invoice['externalReference'] ?? null) ? $invoice['externalReference'] : null,
            is_int($invoice['amountUsdCents'] ?? null) ? $invoice['amountUsdCents'] : null,
            is_string($invoice['holdReason'] ?? null) ? $invoice['holdReason'] : null,
            self::networksOf($invoice['payments'] ?? null),
        );
    }

    /** @return list<string> */
    private static function networksOf(mixed $payments): array
    {
        if (!is_array($payments)) {
            return [];
        }
        $networks = [];
        foreach ($payments as $payment) {
            if (is_array($payment) && is_string($payment['network'] ?? null)) {
                $networks[] = $payment['network'];
            }
        }
        return $networks;
    }
}
