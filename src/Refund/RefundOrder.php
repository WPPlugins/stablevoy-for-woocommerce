<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

/** The slice of a shop order the refund logic needs. Lets it be tested without WordPress. */
interface RefundOrder
{
    public function id(): int;

    public function paymentMethod(): string;

    public function invoiceId(): ?string;

    public function currency(): string;

    /** The decimals of the shop's prices, the precision of every amount of the order. */
    public function priceDecimals(): int;

    public function totalMinor(int $exponent): int;

    /** What the shop has refunded on this order so far, in the smallest units. */
    public function refundedMinor(int $exponent): int;

    /** @return list<RefundRecord> oldest first */
    public function refundRecords(): array;

    /**
     * The kind (debug type) of each stored refund row that is not a readable record, so it is reported, never dropped.
     * Saving a record keeps such rows as they are.
     *
     * @return list<string>
     */
    public function unreadableRefundRecords(): array;

    /** Adds the record, or replaces the one with the same refund id. */
    public function saveRefundRecord(RefundRecord $record): void;

    /**
     * Records the shop's own refund of this amount without moving money (the money moved on chain). A full refund sets
     * the order to Refunded, as the shop does for any refund.
     *
     * @throws \RuntimeException with the shop's reason when it refuses the refund
     */
    public function recordShopRefund(string $amount, string $reason): void;

    /** A private note, never shown to the customer. */
    public function addNote(string $note): void;

    public function hasProcessedEvent(string $eventId): bool;

    public function rememberEvent(string $eventId): void;
}
