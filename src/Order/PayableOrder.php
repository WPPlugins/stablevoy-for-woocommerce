<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

/** The slice of a WooCommerce order this plugin needs. Lets the payment logic be tested without WordPress. */
interface PayableOrder
{
    public function id(): int;

    public function totalUsdCents(): int;

    public function currency(): string;

    public function isPaid(): bool;

    public function status(): string;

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
}
