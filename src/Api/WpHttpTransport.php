<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** WordPress HTTP API transport (honours site proxy settings). Disclosed in the plugin readme. */
final class WpHttpTransport implements HttpTransport
{
    public function __construct(private readonly int $timeoutSeconds)
    {
    }

    public function request(string $method, string $url, array $headers, ?string $body): HttpResponse
    {
        $args = ['method' => $method, 'headers' => $headers, 'timeout' => $this->timeoutSeconds, 'redirection' => 0];
        if ($body !== null) {
            $args['body'] = $body;
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped where it is shown (esc_html, textContent)
            throw new ApiException('network_error', 'Cannot reach Stablevoy: ' . $response->get_error_message(), 0);
        }
        return new HttpResponse((int) wp_remote_retrieve_response_code($response), (string) wp_remote_retrieve_body($response));
    }
}
