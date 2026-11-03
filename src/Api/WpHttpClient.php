<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped where it is shown (esc_html, textContent)

use StablevoyWooVendor\Psr\Http\Client\ClientInterface;
use StablevoyWooVendor\Psr\Http\Message\RequestInterface;
use StablevoyWooVendor\Psr\Http\Message\ResponseFactoryInterface;
use StablevoyWooVendor\Psr\Http\Message\ResponseInterface;
use StablevoyWooVendor\Psr\Http\Message\StreamFactoryInterface;

/**
 * PSR-18 over the WordPress HTTP API, so the SDK talks through wp_remote_request (WordPress.org plugins must not use
 * cURL directly). Redirects are never followed and certificates are always verified, as in the SDK's own client.
 */
final class WpHttpClient implements ClientInterface
{
    public function __construct(
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
        private readonly float $timeoutSeconds,
    ) {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[$name] = implode(', ', $values);
        }
        $result = wp_remote_request((string) $request->getUri(), [
            'method' => $request->getMethod(),
            'headers' => $headers,
            'body' => (string) $request->getBody(),
            'timeout' => $this->timeoutSeconds,
            'redirection' => 0,
            'sslverify' => true,
        ]);
        if (is_wp_error($result)) {
            throw new WpHttpException($result->get_error_message());
        }
        $response = $this->responses->createResponse((int) wp_remote_retrieve_response_code($result))->withBody($this->streams->createStream((string) wp_remote_retrieve_body($result)));
        foreach (wp_remote_retrieve_headers($result) as $name => $value) {
            $response = $response->withHeader((string) $name, $value);
        }
        return $response;
    }
}
