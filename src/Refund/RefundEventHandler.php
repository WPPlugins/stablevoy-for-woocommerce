<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

use StablevoyWooVendor\Stablevoy\Exception\NotFoundException;
use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use StablevoyWooVendor\Stablevoy\Model\Refund;
use StablevoyWooVendor\Stablevoy\Model\RefundEventType;
use StablevoyWooVendor\Stablevoy\Webhook\WebhookEvent;
use Stablevoy\WooCommerce\Api\ApiFailure;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Order\OrderLock;
use Stablevoy\WooCommerce\Order\WebhookOutcome;
use Stablevoy\WooCommerce\Support\PluginLog;

/**
 * The refund.* webhooks (spec SPEC-release-refunds-csv-integrations 3.3). A refund event carries the refund only: its
 * invoice is read from the API (which also proves it belongs to this store), the order is its external reference and must
 * hold the same invoice id. A refund of an order this shop does not know is answered 200 and logged, never with an error
 * that would pause the endpoint; a failure to reach the API is answered 503 so Stablevoy delivers it again.
 */
final class RefundEventHandler
{
    /** @param \Closure(): GatewaySettings $settings */
    public function __construct(
        private readonly StablevoyClientFactory $clients,
        private readonly \Closure $settings,
        private readonly RefundOrders $orders,
        private readonly OrderLock $lock,
        private readonly PluginLog $log,
        private readonly string $dashboardUrl,
    ) {
    }

    public function handle(WebhookEvent $event): WebhookOutcome
    {
        $refund = $event->refund;
        if ($refund === null || !in_array($event->type, [RefundEventType::ADDRESS_PROVIDED, RefundEventType::COMPLETED, RefundEventType::CANCELLED], true)) {
            return new WebhookOutcome(200, 'refund event type not handled by this plugin');
        }
        $settings = ($this->settings)();
        if ($settings->missing() !== []) {
            $this->log->warning(sprintf('Stablevoy %s for refund %s not applied: the plugin is not set up (%s).', $event->type, $refund->id, implode(', ', $settings->missing())));
            return new WebhookOutcome(503, 'plugin not set up');
        }
        try {
            $invoice = $this->clients->create($settings)->invoices()->get($refund->invoiceId);
        } catch (NotFoundException) {
            return $this->unknown($event, $refund, 'its invoice is not in this store');
        } catch (StablevoyException $e) {
            $this->log->warning(sprintf('Stablevoy %s for refund %s not applied yet: the invoice could not be read (%s).', $event->type, $refund->id, ApiFailure::code($e)));
            return new WebhookOutcome(503, 'invoice could not be read');
        }
        $reference = $invoice->externalReference;
        if ($reference === null || !ctype_digit($reference)) {
            return $this->unknown($event, $refund, 'its invoice has no order reference');
        }
        $orderId = (int) $reference;
        if (!$this->lock->acquire($orderId)) {
            return new WebhookOutcome(503, 'another delivery for this order is in progress');
        }
        try {
            $order = $this->orders->find($orderId);
            if ($order === null || $order->invoiceId() !== $refund->invoiceId) {
                return $this->unknown($event, $refund, sprintf('order %d does not hold its invoice', $orderId));
            }
            if ($order->hasProcessedEvent($event->id)) {
                return new WebhookOutcome(200, 'already processed');
            }
            $this->apply($order, $event->type, $refund);
            $order->rememberEvent($event->id);
            return new WebhookOutcome(200, 'ok');
        } finally {
            $this->lock->release($orderId);
        }
    }

    private function apply(RefundOrder $order, string $type, Refund $refund): void
    {
        $record = null;
        foreach ($order->refundRecords() as $candidate) {
            if ($candidate->refundId === $refund->id) {
                $record = $candidate;
            }
        }
        if ($type === RefundEventType::ADDRESS_PROVIDED) {
            /* translators: 1: Stablevoy refund id, 2: link to the Stablevoy dashboard */
            $order->addNote(sprintf(__('Stablevoy: the customer gave the address for refund %1$s. Send the refund from your payout wallet in the Stablevoy dashboard: %2$s', 'stablevoy-for-woocommerce'), $refund->id, $this->dashboardUrl));
            return;
        }
        if ($type === RefundEventType::CANCELLED) {
            if ($record !== null && $record->state === RefundRecord::OPEN) {
                $order->saveRefundRecord($record->withState(RefundRecord::CANCELLED));
            }
            /* translators: %s: Stablevoy refund id */
            $order->addNote(sprintf(__('Stablevoy: refund %s was cancelled; nothing was sent.', 'stablevoy-for-woocommerce'), $refund->id));
            return;
        }
        $this->completed($order, $record, $refund);
    }

    private function completed(RefundOrder $order, ?RefundRecord $record, Refund $refund): void
    {
        $transfer = $refund->transfer === null ? '' : ' ' . $refund->transfer->explorerUrl;
        if ($record === null) {
            $this->log->warning(sprintf('Stablevoy refund %s of order %d completed but was not created from this shop; the shop refund was not recorded.', $refund->id, $order->id()));
            /* translators: 1: Stablevoy refund id, 2: link to the transfer in a block explorer, with a leading space, or empty */
            $order->addNote(sprintf(__('Stablevoy: refund %1$s completed, but it was not created from this shop, so its amount in the order currency is unknown. Record the refund in the order by hand.%2$s', 'stablevoy-for-woocommerce'), $refund->id, $transfer));
            return;
        }
        if ($record->state === RefundRecord::RECORDED || $record->state === RefundRecord::NOT_RECORDED) {
            return;
        }
        $reason = $record->reason === ''
            /* translators: %s: Stablevoy refund id */
            ? sprintf(__('Stablevoy refund %s', 'stablevoy-for-woocommerce'), $refund->id)
            /* translators: 1: Stablevoy refund id, 2: reason the merchant gave */
            : sprintf(__('Stablevoy refund %1$s: %2$s', 'stablevoy-for-woocommerce'), $refund->id, $record->reason);
        try {
            $order->recordShopRefund($record->amount, $reason);
        } catch (\RuntimeException $e) {
            $order->saveRefundRecord($record->withState(RefundRecord::NOT_RECORDED));
            $this->log->warning(sprintf('Stablevoy refund %s of order %d completed but the shop refused to record it: %s', $refund->id, $order->id(), $e->getMessage()));
            /* translators: 1: amount, 2: currency code, 3: Stablevoy refund id, 4: the shop's error, 5: link to the transfer, with a leading space, or empty */
            $order->addNote(sprintf(__('Stablevoy: refund of %1$s %2$s completed (%3$s), but the shop could not record it: %4$s. Record the refund in the order by hand.%5$s', 'stablevoy-for-woocommerce'), $record->amount, $order->currency(), $refund->id, rtrim($e->getMessage(), '.'), $transfer));
            return;
        }
        $order->saveRefundRecord($record->withState(RefundRecord::RECORDED));
        /* translators: 1: amount, 2: currency code, 3: Stablevoy refund id, 4: link to the transfer, with a leading space, or empty */
        $order->addNote(sprintf(__('Stablevoy: refund of %1$s %2$s completed and recorded (%3$s).%4$s', 'stablevoy-for-woocommerce'), $record->amount, $order->currency(), $refund->id, $transfer));
    }

    private function unknown(WebhookEvent $event, Refund $refund, string $why): WebhookOutcome
    {
        $this->log->warning(sprintf('Stablevoy %s for refund %s ignored: %s.', $event->type, $refund->id, $why));
        return new WebhookOutcome(200, 'refund of an order this shop does not know');
    }
}
