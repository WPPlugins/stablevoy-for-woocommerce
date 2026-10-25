<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

use Stablevoy\WooCommerce\Order\OrderPaymentService;
use WP_REST_Request;
use WP_REST_Response;

/** POST /wp-json/stablevoy/v1/webhook. Signature first, then parsing, then the order logic. */
final class WebhookController
{
    public function __construct(
        private readonly SignatureVerifier $verifier,
        private readonly OrderPaymentService $payments,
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
        if (!$this->verifier->isValid($body, $signature, time())) {
            return new WP_REST_Response(['error' => 'invalid signature'], 401);
        }
        $event = WebhookEvent::fromJson($body);
        if ($event === null) {
            return new WP_REST_Response(['error' => 'malformed event'], 400);
        }
        $outcome = $this->payments->handle($event);
        return new WP_REST_Response(['result' => $outcome->message], $outcome->status);
    }
}
