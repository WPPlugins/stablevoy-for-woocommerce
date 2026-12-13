<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;
use Stablevoy\WooCommerce\Guard\MoneyConverter;
use Stablevoy\WooCommerce\Refund\RefundOrder;
use Stablevoy\WooCommerce\Refund\RefundRecord;
use WC_Order;

/** Adapter from WC_Order to PayableOrder and RefundOrder. Uses CRUD methods only, so it works with HPOS. */
final class WcOrder implements PayableOrder, RefundOrder
{
    private const META_INVOICE = '_stablevoy_invoice_id';
    private const META_EVENTS = '_stablevoy_events';
    private const META_ATTEMPT = '_stablevoy_attempt';
    private const META_PRICE_LINE = '_stablevoy_price_line';
    private const META_PAYOUT = '_stablevoy_payout_anchor';
    private const META_REFUNDS = '_stablevoy_refunds';

    public function __construct(
        private readonly WC_Order $order,
        private readonly MoneyConverter $money,
    ) {
    }

    public function id(): int
    {
        return $this->order->get_id();
    }

    public function totalUsdCents(): int
    {
        return $this->money->toCents((string) $this->order->get_total('edit'));
    }

    public function totalMinor(int $exponent): int
    {
        return $this->money->toMinor((string) $this->order->get_total('edit'), $exponent);
    }

    public function currency(): string
    {
        return $this->order->get_currency();
    }

    public function isPaid(): bool
    {
        return $this->order->is_paid();
    }

    public function status(): string
    {
        return $this->order->get_status();
    }

    public function paymentMethod(): string
    {
        return $this->order->get_payment_method();
    }

    public function invoiceId(): ?string
    {
        $value = $this->order->get_meta(self::META_INVOICE);
        return is_string($value) && $value !== '' ? $value : null;
    }

    public function setInvoiceId(string $invoiceId): void
    {
        $this->order->update_meta_data(self::META_INVOICE, $invoiceId);
        $this->order->save();
    }

    public function invoiceAttempt(): int
    {
        $value = $this->order->get_meta(self::META_ATTEMPT);
        return is_numeric($value) ? (int) $value : 0;
    }

    public function startNewInvoiceAttempt(): void
    {
        $this->order->update_meta_data(self::META_ATTEMPT, (string) ($this->invoiceAttempt() + 1));
        $this->order->save();
    }

    public function hasProcessedEvent(string $eventId): bool
    {
        return in_array($eventId, $this->events(), true);
    }

    public function rememberEvent(string $eventId): void
    {
        $events = array_slice([...$this->events(), $eventId], -50);
        $this->order->update_meta_data(self::META_EVENTS, $events);
        $this->order->save();
    }

    public function markPaid(string $transactionId, string $note): void
    {
        $this->order->add_order_note($note);
        $this->order->payment_complete($transactionId);
    }

    public function setStatus(string $status, string $note): void
    {
        $this->order->update_status($status, $note);
    }

    public function addNote(string $note): void
    {
        $this->order->add_order_note($note);
    }

    public function priceLine(): ?string
    {
        $value = $this->order->get_meta(self::META_PRICE_LINE);
        return is_string($value) && $value !== '' ? $value : null;
    }

    public function setPriceLine(string $line): void
    {
        $this->order->update_meta_data(self::META_PRICE_LINE, $line);
        $this->order->save();
    }

    public function payoutAnchor(): ?PayoutAnchor
    {
        $value = $this->order->get_meta(self::META_PAYOUT);
        if (!is_array($value)) {
            return null;
        }
        $evm = isset($value['evm']) && is_string($value['evm']) ? $value['evm'] : null;
        $tron = isset($value['tron']) && is_string($value['tron']) ? $value['tron'] : null;
        return $evm === null && $tron === null ? null : new PayoutAnchor($evm, $tron);
    }

    public function setPayoutAnchor(PayoutAnchor $wallets): void
    {
        $this->order->update_meta_data(self::META_PAYOUT, ['evm' => $wallets->evm, 'tron' => $wallets->tron]);
        $this->order->save();
    }

    public function priceDecimals(): int
    {
        return wc_get_price_decimals();
    }

    public function refundedMinor(int $exponent): int
    {
        return $this->money->toMinor(wc_format_decimal($this->order->get_total_refunded(), $exponent), $exponent);
    }

    public function refundRecords(): array
    {
        return array_values(array_filter(array_map([RefundRecord::class, 'fromArray'], $this->storedRefundRows())));
    }

    public function unreadableRefundRecords(): array
    {
        $kinds = [];
        foreach ($this->storedRefundRows() as $row) {
            if (RefundRecord::fromArray($row) === null) {
                $kinds[] = get_debug_type($row);
            }
        }
        return $kinds;
    }

    public function saveRefundRecord(RefundRecord $record): void
    {
        $rows = [];
        foreach ($this->storedRefundRows() as $row) {
            $existing = RefundRecord::fromArray($row);
            if ($existing === null || $existing->refundId !== $record->refundId) {
                $rows[] = $row;
            }
        }
        $rows[] = $record->toArray();
        $this->order->update_meta_data(self::META_REFUNDS, $rows);
        $this->order->save();
    }

    /** @return list<mixed> the stored rows as they are; a value that is not a list counts as one unreadable row */
    private function storedRefundRows(): array
    {
        $value = $this->order->get_meta(self::META_REFUNDS);
        if ($value === '' || $value === null) {
            return [];
        }
        return is_array($value) ? array_values($value) : [$value];
    }

    public function recordShopRefund(string $amount, string $reason): void
    {
        $refund = wc_create_refund([
            'order_id' => $this->order->get_id(),
            'amount' => $amount,
            'reason' => $reason,
            'refund_payment' => false,
            'restock_items' => false,
        ]);
        if (is_wp_error($refund)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- never printed; the caller writes it into an order note
            throw new \RuntimeException($refund->get_error_message());
        }
    }

    /** @return list<string> */
    private function events(): array
    {
        $value = $this->order->get_meta(self::META_EVENTS);
        return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
    }
}
