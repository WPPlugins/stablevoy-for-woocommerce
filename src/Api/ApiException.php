<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use RuntimeException;

/** An API problem (code from the RFC 7807 body) or a transport failure (code "network_error"). */
final class ApiException extends RuntimeException
{
    public function __construct(
        public readonly string $problemCode,
        string $message,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }
}
