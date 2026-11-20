<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

use Stablevoy\WooCommerce\Webhook\WebhookEvent;

/**
 * Applies a verified webhook to its order. The invoice id stored on the order must match the event, the
 * amount must match the order total, and every event id is applied once (deliveries are at least once and may
 * arrive out of order). Deliveries for the same order are handled one at a time.
 */
final class OrderPaymentService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderLock $lock,
        private readonly CancellationGuard $cancellations = new CancellationGuard(),
    ) {
    }

    public function handle(WebhookEvent $event): WebhookOutcome
    {
        if ($event->type === 'webhook.test') {
            return new WebhookOutcome(200, 'test event received');
        }
        if ($event->invoiceId === null || $event->externalReference === null || !ctype_digit($event->externalReference)) {
            return new WebhookOutcome(400, 'event has no order reference');
        }
        $orderId = (int) $event->externalReference;
        if (!$this->lock->acquire($orderId)) {
            return new WebhookOutcome(503, 'another delivery for this order is in progress');
        }
        try {
            return $this->handleLocked($orderId, $event);
        } finally {
            $this->lock->release($orderId);
        }
    }

    private function handleLocked(int $orderId, WebhookEvent $event): WebhookOutcome
    {
        $order = $this->orders->find($orderId);
        if ($order === null) {
            return new WebhookOutcome(404, 'order not found');
        }
        if ($order->invoiceId() !== $event->invoiceId) {
            return new WebhookOutcome(409, 'invoice does not belong to this order');
        }
        if (!self::amountMatches($order, $event)) {
            /* translators: %s: webhook event type, for example invoice.paid */
            $order->addNote(sprintf(__('Stablevoy: ignored %s because the invoice amount does not match the order total.', 'stablevoy-for-woocommerce'), $event->type));
            return new WebhookOutcome(409, 'amount mismatch');
        }
        if ($order->hasProcessedEvent($event->id)) {
            return new WebhookOutcome(200, 'already processed');
        }

        $this->apply($order, $event);
        $order->rememberEvent($event->id);
        return new WebhookOutcome(200, 'ok');
    }

    /**
     * A USD order is compared in cents, as always. An order in another currency is compared with the price the invoice
     * was created with (currency and amount in smallest units), never with the converted dollar amount.
     */
    private static function amountMatches(PayableOrder $order, WebhookEvent $event): bool
    {
        if ($order->currency() === 'USD') {
            return $event->priceCurrency === null && $event->amountUsdCents === $order->totalUsdCents();
        }
        if ($event->priceCurrency !== $order->currency() || $event->priceAmount === null || $event->priceExponent === null) {
            return false;
        }
        try {
            return $event->priceAmount === $order->totalMinor($event->priceExponent);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    private function apply(PayableOrder $order, WebhookEvent $event): void
    {
        $invoice = (string) $event->invoiceId;
        switch ($event->type) {
            case 'invoice.paid':
                if (!$order->isPaid()) {
                    $order->markPaid($invoice, $event->paidOnTron()
                        ? __('Stablevoy: paid on Tron directly to your wallet.', 'stablevoy-for-woocommerce')
                        : __('Stablevoy: payment confirmed on-chain.', 'stablevoy-for-woocommerce'));
                }
                return;
            case 'invoice.overpaid':
                if (!$order->isPaid()) {
                    $order->markPaid($invoice, __('Stablevoy: payment confirmed. The customer paid more than the total; refund the difference from your wallet if needed.', 'stablevoy-for-woocommerce'));
                } else {
                    $order->addNote(__('Stablevoy: an additional payment arrived for this order (overpaid).', 'stablevoy-for-woocommerce'));
                }
                return;
            case 'invoice.paid_late':
                if (!$order->isPaid()) {
                    $order->markPaid($invoice, __('Stablevoy: payment confirmed after the invoice expired. Check stock before shipping.', 'stablevoy-for-woocommerce'));
                }
                return;
            case 'invoice.underpaid':
                // A late delivery must not pull a paid order back (deliveries are retried and may arrive out of order).
                if ($order->isPaid()) {
                    $order->addNote(__('Stablevoy: an earlier underpayment notice arrived after the order was paid; status unchanged.', 'stablevoy-for-woocommerce'));
                } else {
                    $order->setStatus('on-hold', __('Stablevoy: the customer paid less than the total before the invoice expired.', 'stablevoy-for-woocommerce'));
                }
                return;
            case 'invoice.expired':
                // The next payment attempt for this order gets a new invoice instead of the expired one.
                $order->startNewInvoiceAttempt();
                if ($order->status() === 'pending') {
                    $this->cancellations->cancelQuietly($order, __('Stablevoy: the invoice expired without payment.', 'stablevoy-for-woocommerce'));
                }
                return;
            case 'invoice.cancelled':
                // Cancelled in the Stablevoy dashboard, over the API or because this shop cancelled the order.
                $order->startNewInvoiceAttempt();
                if ($order->isPaid()) {
                    $order->addNote(__('Stablevoy: the invoice was cancelled after the order was paid; status unchanged.', 'stablevoy-for-woocommerce'));
                } elseif ($order->status() === 'pending' || $order->status() === 'on-hold') {
                    $this->cancellations->cancelQuietly($order, __('Stablevoy: the invoice was cancelled, the customer is told not to pay.', 'stablevoy-for-woocommerce'));
                } else {
                    $order->addNote(__('Stablevoy: the invoice was cancelled.', 'stablevoy-for-woocommerce'));
                }
                return;
            case 'invoice.on_hold':
                $reason = $event->holdReason ?? __('sanctions screening', 'stablevoy-for-woocommerce');
                if ($order->isPaid()) {
                    /* translators: %s: why the payment is held, for example sanctions screening */
                    $order->addNote(sprintf(__('Stablevoy: a later payment for this paid order is on hold for review (%s); status unchanged.', 'stablevoy-for-woocommerce'), $reason));
                } else {
                    /* translators: %s: why the payment is held, for example sanctions screening */
                    $order->setStatus('on-hold', sprintf(__('Stablevoy: payment on hold for review: %s', 'stablevoy-for-woocommerce'), $reason));
                }
                return;
            default:
                /* translators: %s: webhook event type */
                $order->addNote(sprintf(__('Stablevoy: unknown event type %s ignored.', 'stablevoy-for-woocommerce'), $event->type));
        }
    }
}
