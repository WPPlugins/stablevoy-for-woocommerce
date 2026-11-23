<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

/**
 * What a payment page card gets back: its data, or the message for the shop admin with the status of the admin-ajax
 * answer. A failure is a value, not an exception: a key that was revoked or an API that is down is an expected answer.
 */
final class InsightAnswer
{
    /** @param array<string, mixed>|null $data */
    private function __construct(
        public readonly ?array $data,
        public readonly ?string $message,
        public readonly int $status,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function ok(array $data): self
    {
        return new self($data, null, 200);
    }

    public static function failed(string $message, int $status): self
    {
        return new self(null, $message, $status);
    }

    public function isOk(): bool
    {
        return $this->data !== null;
    }
}
