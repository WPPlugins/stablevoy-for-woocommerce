<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** One line of the connection status: what was checked, whether it passed, and what to do when it did not. */
final class CheckLine
{
    public function __construct(
        public readonly string $label,
        public readonly bool $ok,
        public readonly string $detail,
    ) {
    }

    /** @return array{label: string, ok: bool, detail: string} */
    public function toArray(): array
    {
        return ['label' => $this->label, 'ok' => $this->ok, 'detail' => $this->detail];
    }
}
