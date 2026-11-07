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
        /** Works, but something is left out that the shop owner should fix (shown with "!", not a check mark). */
        public readonly bool $warning = false,
    ) {
    }

    /** "ok", "warn" or "bad": how the status list marks the line. */
    public function state(): string
    {
        return !$this->ok ? 'bad' : ($this->warning ? 'warn' : 'ok');
    }

    /** @return array{label: string, ok: bool, state: string, detail: string} */
    public function toArray(): array
    {
        return ['label' => $this->label, 'ok' => $this->ok, 'state' => $this->state(), 'detail' => $this->detail];
    }
}
