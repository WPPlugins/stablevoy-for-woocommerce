<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use RuntimeException;

/** A problem of the calls the SDK does not make (connect exchange, key revoke): the RFC 7807 code, or "network_error". */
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
