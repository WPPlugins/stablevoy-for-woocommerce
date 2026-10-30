<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** One JSON request to the Stablevoy API: any non-2xx answer becomes an ApiException with the problem code and detail. */
final class JsonApiCall
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    public function send(string $method, string $url, ?array $body, array $headers = []): array
    {
        $headers = ['accept' => 'application/json'] + $headers;
        if ($body !== null) {
            $headers['content-type'] = 'application/json';
        }
        $response = $this->transport->request($method, $url, $headers, $body === null ? null : (string) json_encode($body));
        $decoded = json_decode($response->body, true);
        $data = is_array($decoded) ? $decoded : [];
        if ($response->status < 200 || $response->status >= 300) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped where it is shown (esc_html, textContent)
            throw new ApiException(
                is_string($data['code'] ?? null) ? $data['code'] : 'http_error',
                is_string($data['detail'] ?? null) ? $data['detail'] : 'HTTP ' . $response->status,
                $response->status,
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $data;
    }
}
