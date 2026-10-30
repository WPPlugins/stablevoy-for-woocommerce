<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** A connect a shop manager started: the state the return must carry and the PKCE verifier that never leaves the shop. */
final class PendingConnect
{
    public function __construct(
        public readonly string $state,
        public readonly string $codeVerifier,
    ) {
    }
}
