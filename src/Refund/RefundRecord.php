<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

/**
 * A Stablevoy refund created from this shop, kept on its order: the API's refund view carries token units only, so the
 * amount in the order currency the merchant typed is kept here and used for the shop's own refund on refund.completed.
 */
final class RefundRecord
{
    /** Waits for the buyer's address, the merchant's transfer or its confirmations. */
    public const OPEN = 'open';
    /** The shop refund was recorded. */
    public const RECORDED = 'recorded';
    /** The transfer completed but the shop refund could not be recorded; an order note says why. */
    public const NOT_RECORDED = 'not_recorded';
    public const CANCELLED = 'cancelled';

    public function __construct(
        public readonly string $refundId,
        /** Decimal string in the order currency, as sent to the API ("12.50"). */
        public readonly string $amount,
        public readonly string $reason,
        public readonly string $state = self::OPEN,
    ) {
    }

    public function withState(string $state): self
    {
        return new self($this->refundId, $this->amount, $this->reason, $state);
    }

    /** @return array{id: string, amount: string, reason: string, state: string} */
    public function toArray(): array
    {
        return ['id' => $this->refundId, 'amount' => $this->amount, 'reason' => $this->reason, 'state' => $this->state];
    }

    /** Null for a stored value that is not a record (edited by hand, written by another plugin). */
    public static function fromArray(mixed $value): ?self
    {
        if (!is_array($value) || !is_string($value['id'] ?? null) || !is_string($value['amount'] ?? null) || !is_string($value['state'] ?? null)) {
            return null;
        }
        return new self($value['id'], $value['amount'], is_string($value['reason'] ?? null) ? $value['reason'] : '', $value['state']);
    }
}
