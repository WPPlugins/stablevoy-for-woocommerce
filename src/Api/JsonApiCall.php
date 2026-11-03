<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use StablevoyWooVendor\Psr\Http\Client\ClientExceptionInterface;
use StablevoyWooVendor\Psr\Http\Client\ClientInterface;
use StablevoyWooVendor\Psr\Http\Message\RequestFactoryInterface;
use StablevoyWooVendor\Psr\Http\Message\StreamFactoryInterface;

/**
 * One JSON request for the two calls the SDK does not make (the one-click connect exchange and revoking the shop's key):
 * any non-2xx answer becomes an ApiException with the problem code and detail.
 */
final class JsonApiCall
{
    public function __construct(
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    public function send(string $method, string $url, ?array $body, array $headers = []): array
    {
        $request = $this->requests->createRequest($method, $url)->withHeader('accept', 'application/json');
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request->withHeader('content-type', 'application/json')->withBody($this->streams->createStream((string) json_encode($body)));
        }
        // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped where it is shown (esc_html, textContent)
        try {
            $response = $this->http->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new ApiException('network_error', 'Cannot reach Stablevoy: ' . $e->getMessage(), 0);
        }
        $decoded = json_decode((string) $response->getBody(), true);
        $data = is_array($decoded) ? $decoded : [];
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new ApiException(
                is_string($data['code'] ?? null) ? $data['code'] : 'http_error',
                is_string($data['detail'] ?? null) ? $data['detail'] : 'HTTP ' . $status,
                $status,
            );
        }
        // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        return $data;
    }
}
