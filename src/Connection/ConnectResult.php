<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** The outcome of a connect, disconnect or enable action, shown once to the shop manager. */
final class ConnectResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $message,
    ) {
    }

    public static function success(string $message): self
    {
        return new self(true, $message);
    }

    public static function failure(string $message): self
    {
        return new self(false, $message);
    }
}
