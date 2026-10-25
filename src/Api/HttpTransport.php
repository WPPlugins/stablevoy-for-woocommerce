<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** Outbound HTTP. Production uses the WordPress HTTP API; tests use a fake. */
interface HttpTransport
{
    /**
     * @param array<string, string> $headers
     * @throws ApiException on transport failure (DNS, TLS, timeout)
     */
    public function request(string $method, string $url, array $headers, ?string $body): HttpResponse;
}
