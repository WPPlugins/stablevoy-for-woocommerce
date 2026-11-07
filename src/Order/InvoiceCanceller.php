<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Order;

use StablevoyWooVendor\Stablevoy\Exception\ApiException;
use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use Stablevoy\WooCommerce\Api\ApiFailure;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;

/**
 * When an unpaid order is cancelled in the shop, its Stablevoy invoice is cancelled too, so the payment page tells the
 * buyer not to pay (spec SPEC-widget D.1). Never fatal: every outcome other than success is an order note.
 */
final class InvoiceCanceller
{
    /** @param \Closure(): GatewaySettings $settings read when an order is cancelled, so saved changes apply at once */
    public function __construct(
        private readonly StablevoyClientFactory $clients,
        private readonly \Closure $settings,
        private readonly CancellationGuard $guard,
    ) {
    }

    public function orderCancelled(PayableOrder $order): void
    {
        $invoiceId = $order->invoiceId();
        if ($invoiceId === null || $order->isPaid() || $this->guard->isQuiet($order->id())) {
            return;
        }
        try {
            $this->clients->create(($this->settings)())->invoices()->cancel($invoiceId);
            /* translators: %s: Stablevoy invoice id */
            $order->addNote(sprintf(__('Stablevoy: invoice %s cancelled, the payment page tells the customer not to pay.', 'stablevoy-for-woocommerce'), $invoiceId));
        } catch (ApiException $e) {
            if ($e->errorCode === ApiException::INVOICE_NOT_CANCELLABLE) {
                $order->addNote(__('Stablevoy: the invoice could not be cancelled because it is no longer waiting for payment (a payment was already seen, or it expired). If a payment arrives, the order is marked as paid late; refund or fulfil it then.', 'stablevoy-for-woocommerce'));
                return;
            }
            $order->addNote($this->failed($e));
        } catch (StablevoyException $e) {
            $order->addNote($this->failed($e));
        } catch (\InvalidArgumentException $e) {
            // An invoice id the SDK refuses to send (not a UUID): nothing to cancel, but the merchant should know.
            /* translators: %s: the invoice id saved on the order */
            $order->addNote(sprintf(__('Stablevoy: the saved invoice id %s is not valid, so no invoice was cancelled.', 'stablevoy-for-woocommerce'), $invoiceId));
        }
    }

    private function failed(StablevoyException $e): string
    {
        /* translators: 1: error code from the Stablevoy API, 2: error message from the Stablevoy API */
        return sprintf(__('Stablevoy: the invoice could not be cancelled (%1$s): %2$s. Cancel it in the Stablevoy dashboard so the customer is not asked to pay.', 'stablevoy-for-woocommerce'), ApiFailure::code($e), $e->getMessage());
    }
}
