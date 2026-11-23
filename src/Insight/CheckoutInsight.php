<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

use StablevoyWooVendor\Stablevoy\Client;
use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Order\OrderRepository;

/** Fills the two payment page cards: the store funnel and the steps of one order's invoice. */
final class CheckoutInsight
{
    /**
     * @param \Closure(): GatewaySettings $settings
     * @param string $gatewayId the id of this plugin's gateway: only its orders have steps to show
     */
    public function __construct(
        private readonly StablevoyClientFactory $clients,
        private readonly \Closure $settings,
        private readonly OrderRepository $orders,
        private readonly FunnelView $funnelView,
        private readonly TrailView $trailView,
        private readonly InsightErrors $errors,
        private readonly string $gatewayId,
    ) {
    }

    public function funnel(FunnelPeriod $period): InsightAnswer
    {
        return $this->ask(fn (Client $client): InsightAnswer => $this->funnelView->card($client->stores()->checkoutFunnel($period->name)));
    }

    /** The invoice is read from the order itself; the caller only names the order. */
    public function trail(int $orderId): InsightAnswer
    {
        $order = $this->orders->find($orderId);
        if ($order === null || $order->paymentMethod() !== $this->gatewayId) {
            return InsightAnswer::failed(__('This order was not paid with Stablevoy.', 'stablevoy-for-woocommerce'), 404);
        }
        $invoiceId = $order->invoiceId();
        if ($invoiceId === null) {
            return InsightAnswer::failed(__('This order has no Stablevoy invoice yet.', 'stablevoy-for-woocommerce'), 404);
        }
        return $this->ask(fn (Client $client): InsightAnswer => InsightAnswer::ok(['lines' => $this->trailView->lines($client->invoices()->checkoutTrail($invoiceId))]));
    }

    /** @param \Closure(Client): InsightAnswer $read */
    private function ask(\Closure $read): InsightAnswer
    {
        $settings = ($this->settings)();
        $missing = $settings->missing();
        if ($missing !== []) {
            /* translators: %s: comma-separated list of missing settings */
            return InsightAnswer::failed(sprintf(__('Stablevoy is not set up: missing or invalid %s.', 'stablevoy-for-woocommerce'), implode(', ', $missing)), 409);
        }
        try {
            return $read($this->clients->create($settings));
        } catch (StablevoyException $e) {
            return $this->errors->explain($e);
        }
    }
}
