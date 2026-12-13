<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

use StablevoyWooVendor\Stablevoy\Client;
use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use StablevoyWooVendor\Stablevoy\Model\CreateRefund;
use StablevoyWooVendor\Stablevoy\Model\Refund;
use StablevoyWooVendor\Stablevoy\Model\RefundStatus;
use Stablevoy\WooCommerce\Api\ApiFailure;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Guard\MoneyConverter;
use Stablevoy\WooCommerce\Support\PluginLog;

/**
 * The Stablevoy refund box of an order (spec SPEC-release-refunds-csv-integrations 3.3). The refund is created with the
 * shop's plugin key, the only key a refund of a plugin store is accepted with; the shop's own refund is recorded only
 * when the transfer completes (RefundEventHandler). Every refund the box acts on must be one this order created.
 */
final class RefundService
{
    private const REASON_MAX = 200;

    /**
     * @param \Closure(): GatewaySettings $settings
     * @param string $gatewayId only orders paid with this gateway are refunded here
     */
    public function __construct(
        private readonly StablevoyClientFactory $clients,
        private readonly \Closure $settings,
        private readonly RefundOrders $orders,
        private readonly RefundView $view,
        private readonly MoneyConverter $money,
        private readonly string $gatewayId,
        private readonly PluginLog $log,
    ) {
    }

    /** The order's refunds and the amount still open to refund, prefilled in the box. */
    public function overview(int $orderId): RefundAnswer
    {
        return $this->withOrder($orderId, fn (RefundOrder $order, string $invoiceId, Client $client): RefundAnswer => $this->state($order, $this->live($client, $invoiceId)));
    }

    public function create(int $orderId, string $amount, string $reason): RefundAnswer
    {
        return $this->withOrder($orderId, function (RefundOrder $order, string $invoiceId, Client $client) use ($amount, $reason): RefundAnswer {
            $reason = trim($reason);
            if (mb_strlen($reason) > self::REASON_MAX) {
                /* translators: %d: the longest reason allowed, in characters */
                return RefundAnswer::failed(sprintf(__('The reason can be at most %d characters.', 'stablevoy-for-woocommerce'), self::REASON_MAX), 400);
            }
            $decimals = $order->priceDecimals();
            $minor = $this->minor(trim($amount), $decimals);
            if ($minor === null || $minor < 1) {
                return RefundAnswer::failed(__('Enter the amount to refund, for example 12.50.', 'stablevoy-for-woocommerce'), 400);
            }
            $remaining = $this->remaining($order, $this->live($client, $invoiceId));
            if ($minor > $remaining) {
                /* translators: 1: amount, 2: currency code */
                return RefundAnswer::failed(sprintf(__('At most %1$s %2$s is left to refund on this order.', 'stablevoy-for-woocommerce'), $this->money->toDecimal($remaining, $decimals), $order->currency()), 400);
            }
            $value = $this->money->toDecimal($minor, $decimals);
            $key = sprintf('order-%d-refund-%d', $order->id(), count($order->refundRecords()) + 1);
            $created = $client->refunds()->create($invoiceId, new CreateRefund(amount: $value, currency: $order->currency(), reason: $reason === '' ? null : $reason), $key);
            $order->saveRefundRecord(new RefundRecord($created->refund->id, $value, $reason));
            $order->addNote($created->refundUrl === null
                /* translators: 1: amount, 2: currency code, 3: Stablevoy refund id */
                ? sprintf(__('Stablevoy: refund of %1$s %2$s created (%3$s). Use New link in the Stablevoy refund box to get the customer\'s link.', 'stablevoy-for-woocommerce'), $value, $order->currency(), $created->refund->id)
                /* translators: 1: amount, 2: currency code, 3: Stablevoy refund id, 4: link where the customer gives the refund address */
                : sprintf(__('Stablevoy: refund of %1$s %2$s created (%3$s), waiting for the customer\'s address. Send the customer this link: %4$s', 'stablevoy-for-woocommerce'), $value, $order->currency(), $created->refund->id, $created->refundUrl));
            return $this->withLink($this->state($order, $this->live($client, $invoiceId)), $created->refundUrl);
        });
    }

    public function newLink(int $orderId, string $refundId): RefundAnswer
    {
        return $this->withOrder($orderId, function (RefundOrder $order, string $invoiceId, Client $client) use ($refundId): RefundAnswer {
            if ($this->record($order, $refundId) === null) {
                return RefundAnswer::failed(__('This refund does not belong to this order.', 'stablevoy-for-woocommerce'), 404);
            }
            $url = $client->refunds()->newLink($refundId);
            /* translators: 1: Stablevoy refund id, 2: link where the customer gives the refund address */
            $order->addNote(sprintf(__('Stablevoy: new customer link for refund %1$s (the previous link no longer works): %2$s', 'stablevoy-for-woocommerce'), $refundId, $url));
            return $this->withLink($this->state($order, $this->live($client, $invoiceId)), $url);
        });
    }

    public function cancel(int $orderId, string $refundId): RefundAnswer
    {
        return $this->withOrder($orderId, function (RefundOrder $order, string $invoiceId, Client $client) use ($refundId): RefundAnswer {
            $record = $this->record($order, $refundId);
            if ($record === null) {
                return RefundAnswer::failed(__('This refund does not belong to this order.', 'stablevoy-for-woocommerce'), 404);
            }
            $client->refunds()->cancel($refundId);
            $order->saveRefundRecord($record->withState(RefundRecord::CANCELLED));
            /* translators: 1: amount, 2: currency code, 3: Stablevoy refund id */
            $order->addNote(sprintf(__('Stablevoy: refund of %1$s %2$s cancelled (%3$s).', 'stablevoy-for-woocommerce'), $record->amount, $order->currency(), $refundId));
            return $this->state($order, $this->live($client, $invoiceId));
        });
    }

    /** @param \Closure(RefundOrder, string, Client): RefundAnswer $work */
    private function withOrder(int $orderId, \Closure $work): RefundAnswer
    {
        $order = $this->orders->find($orderId);
        if ($order === null || $order->paymentMethod() !== $this->gatewayId) {
            return RefundAnswer::failed(__('This order was not paid with Stablevoy.', 'stablevoy-for-woocommerce'), 404);
        }
        $invoiceId = $order->invoiceId();
        if ($invoiceId === null) {
            return RefundAnswer::failed(__('This order has no Stablevoy invoice.', 'stablevoy-for-woocommerce'), 404);
        }
        $settings = ($this->settings)();
        $missing = $settings->missing();
        if ($missing !== []) {
            /* translators: %s: comma-separated list of missing settings */
            return RefundAnswer::failed(sprintf(__('Stablevoy is not set up: missing or invalid %s.', 'stablevoy-for-woocommerce'), implode(', ', $missing)), 409);
        }
        try {
            return $work($order, $invoiceId, $this->clients->create($settings));
        } catch (StablevoyException $e) {
            /* translators: 1: error code from the Stablevoy API, 2: error message from the Stablevoy API */
            return RefundAnswer::failed(sprintf(__('Stablevoy refused (%1$s): %2$s', 'stablevoy-for-woocommerce'), ApiFailure::code($e), ApiFailure::detail($e)), 502);
        } catch (\InvalidArgumentException $e) {
            // A value the SDK refuses to send, such as an invoice id saved on the order that is not a UUID.
            /* translators: %s: why the request was not sent */
            return RefundAnswer::failed(sprintf(__('The refund request was not sent: %s', 'stablevoy-for-woocommerce'), $e->getMessage()), 409);
        }
    }

    /** @return array<string, Refund> the invoice's refunds as the API sees them now, by id */
    private function live(Client $client, string $invoiceId): array
    {
        $live = [];
        foreach ($client->refunds()->list($invoiceId)->refunds as $refund) {
            $live[$refund->id] = $refund;
        }
        return $live;
    }

    /** @param array<string, Refund> $live */
    private function state(RefundOrder $order, array $live): RefundAnswer
    {
        $decimals = $order->priceDecimals();
        return RefundAnswer::ok([
            'currency' => $order->currency(),
            'remaining' => $this->money->toDecimal($this->remaining($order, $live), $decimals),
            'rows' => $this->view->rows($order->refundRecords(), $live, $order->currency()),
            'errors' => $this->unreadable($order),
            'refundUrl' => null,
        ]);
    }

    /** @return list<string> the error line for the box when stored refund records cannot be read; each time also logged */
    private function unreadable(RefundOrder $order): array
    {
        $kinds = $order->unreadableRefundRecords();
        if ($kinds === []) {
            return [];
        }
        $this->log->warning(sprintf('Stablevoy: order %d has %d unreadable refund record(s) in its meta (kinds: %s); they are not shown in the refund box.', $order->id(), count($kinds), implode(', ', $kinds)));
        /* translators: %d: number of refund records that could not be read */
        return [sprintf(__('%d stored refund record(s) of this order could not be read and are not shown. Check the refunds of this order in the Stablevoy dashboard before refunding more.', 'stablevoy-for-woocommerce'), count($kinds))];
    }

    private function withLink(RefundAnswer $answer, ?string $url): RefundAnswer
    {
        return RefundAnswer::ok(['refundUrl' => $url] + $answer->data);
    }

    /**
     * The order total less what the shop refunded and the refunds still open. A refund the API already completed but whose
     * event has not arrived yet counts as open, so it is never refunded twice.
     *
     * @param array<string, Refund> $live
     */
    private function remaining(RefundOrder $order, array $live): int
    {
        $decimals = $order->priceDecimals();
        $open = 0;
        foreach ($order->refundRecords() as $record) {
            $cancelled = isset($live[$record->refundId]) && $live[$record->refundId]->status === RefundStatus::CANCELLED;
            if ($record->state === RefundRecord::OPEN && !$cancelled) {
                $open += $this->money->toMinor($record->amount, $decimals);
            }
        }
        return max(0, $order->totalMinor($decimals) - $order->refundedMinor($decimals) - $open);
    }

    private function record(RefundOrder $order, string $refundId): ?RefundRecord
    {
        foreach ($order->refundRecords() as $record) {
            if ($record->refundId === $refundId) {
                return $record;
            }
        }
        return null;
    }

    private function minor(string $amount, int $decimals): ?int
    {
        try {
            return $this->money->toMinor($amount, $decimals);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
