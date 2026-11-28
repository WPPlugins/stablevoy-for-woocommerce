<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;

/** The slice of a WooCommerce order this plugin needs. Lets the payment logic be tested without WordPress. */
interface PayableOrder
{
    public function id(): int;

    public function totalUsdCents(): int;

    /** The order total in the smallest units of its currency (4999 for 49.99 EUR, 1500 for 1500 JPY). */
    public function totalMinor(int $exponent): int;

    public function currency(): string;

    public function isPaid(): bool;

    public function status(): string;

    /** The id of the payment gateway the order was placed with ('stablevoy' for this plugin). */
    public function paymentMethod(): string;

    public function invoiceId(): ?string;

    public function setInvoiceId(string $invoiceId): void;

    /** How many invoices expired unpaid for this order; part of the idempotency key, so a new attempt gets a new invoice. */
    public function invoiceAttempt(): int;

    public function startNewInvoiceAttempt(): void;

    public function hasProcessedEvent(string $eventId): bool;

    public function rememberEvent(string $eventId): void;

    public function markPaid(string $transactionId, string $note): void;

    public function setStatus(string $status, string $note): void;

    public function addNote(string $note): void;

    /** The price, the US dollar amount and the rate of an invoice in another currency, shown on the thank-you page. */
    public function priceLine(): ?string;

    public function setPriceLine(string $line): void;

    /** The confirmed payout wallets the payment link of the order carries; null for an unanchored order. */
    public function payoutAnchor(): ?PayoutAnchor;

    public function setPayoutAnchor(PayoutAnchor $wallets): void;
}
