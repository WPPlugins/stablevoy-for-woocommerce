<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

/** What a refund request of the order screen answers: data for the box, or a message with the HTTP status to send. */
final class RefundAnswer
{
    /** @param array<string, mixed> $data */
    private function __construct(
        public readonly int $status,
        public readonly string $message,
        public readonly array $data,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function ok(array $data): self
    {
        return new self(200, '', $data);
    }

    public static function failed(string $message, int $status): self
    {
        return new self($status, $message, []);
    }

    public function isOk(): bool
    {
        return $this->status === 200;
    }
}
