<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/**
 * One admin notice: its level ('error' or 'warning'), the plain text and an optional link, opened in a new tab when it
 * leads off this site. Escaped where it is printed.
 */
final class AdminAlert
{
    public function __construct(
        public readonly string $level,
        public readonly string $text,
        public readonly ?string $linkUrl = null,
        public readonly ?string $linkText = null,
        public readonly bool $external = true,
    ) {
    }
}
