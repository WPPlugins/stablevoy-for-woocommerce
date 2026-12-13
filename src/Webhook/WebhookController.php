<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

use StablevoyWooVendor\Stablevoy\Exception\SignatureException;
use StablevoyWooVendor\Stablevoy\Model\RefundEventType;
use StablevoyWooVendor\Stablevoy\Webhook\Verifier;
use Stablevoy\WooCommerce\Gateway\CheckoutTermsCache;
use Stablevoy\WooCommerce\Order\OrderPaymentService;
use Stablevoy\WooCommerce\Refund\RefundEventHandler;
use WP_REST_Request;
use WP_REST_Response;

/** POST /wp-json/stablevoy/v1/webhook. The SDK checks the signature and reads the event, then the order logic runs. */
final class WebhookController
{
    /** @param Verifier|null $verifier null while no webhook signing secret is saved: every delivery is refused */
    public function __construct(
        private readonly ?Verifier $verifier,
        private readonly OrderPaymentService $payments,
        private readonly CheckoutTermsCache $terms,
        private readonly KeyLeakHandler $leaks,
        private readonly SubscriptionEventFilter $subscriptions,
        private readonly RefundEventHandler $refunds,
    ) {
    }

    public function register(): void
    {
        register_rest_route('stablevoy/v1', '/webhook', [
            'methods' => 'POST',
            'callback' => [$this, 'handle'],
            // Authentication is the HMAC signature, checked in handle(); the endpoint must be reachable anonymously.
            'permission_callback' => '__return_true',
        ]);
    }

    public function handle(WP_REST_Request $request): WP_REST_Response
    {
        $body = (string) $request->get_body();
        $signature = (string) $request->get_header('x_stablevoy_signature');
        if ($this->verifier === null) {
            return new WP_REST_Response(['error' => 'invalid signature'], 401);
        }
        try {
            $event = $this->verifier->verify($body, $signature);
        } catch (SignatureException $e) {
            // A signed body the SDK cannot read as a Stablevoy event carries the parse error as its cause.
            return $e->getPrevious() === null
                ? new WP_REST_Response(['error' => 'invalid signature'], 401)
                : new WP_REST_Response(['error' => 'malformed event'], 400);
        }
        if ($event->type === 'store.payout_attention' || $event->type === 'store.payout_changed') {
            // The payout state of the store changed: the next checkout and admin page read it fresh from the API. A new
            // wallet is never taken from the event; the admin notice asks the merchant to confirm it (PayoutNotice).
            $this->terms->clear();
            return new WP_REST_Response(['result' => 'store terms refreshed'], 200);
        }
        if (in_array($event->type, KeyLeakHandler::TYPES, true)) {
            // Carries no order: answered here, never as a failed order event (spec SPEC-plugins-leaks-webhook-health 3.1).
            $leak = $this->leaks->handle($event);
            return new WP_REST_Response(['result' => $leak->message], $leak->status);
        }
        if (RefundEventType::isRefundEvent($event->type)) {
            // Carries the refund and no invoice (spec SPEC-release-refunds-csv-integrations 3.3).
            $outcome = $this->refunds->handle($event);
            return new WP_REST_Response(['result' => $outcome->message], $outcome->status);
        }
        if ($this->subscriptions->isSubscriptionEvent($event)) {
            // Stablevoy bills subscriptions itself, never through an order of this shop (spec SPEC-plugins-subscriptions-wp72 3.2).
            return new WP_REST_Response(['result' => 'subscription events are not handled by this plugin'], 200);
        }
        $outcome = $this->payments->handle(WebhookEvent::fromSdk($event));
        return new WP_REST_Response(['result' => $outcome->message], $outcome->status);
    }
}
