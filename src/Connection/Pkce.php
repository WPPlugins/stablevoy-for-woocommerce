<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/** PKCE S256 (RFC 7636): a random verifier and its challenge, base64url without padding. */
final class Pkce
{
    public function verifier(): string
    {
        return self::base64url(random_bytes(32));
    }

    public function challenge(string $verifier): string
    {
        return self::base64url(hash('sha256', $verifier, true));
    }

    public function state(): string
    {
        return self::base64url(random_bytes(24));
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
