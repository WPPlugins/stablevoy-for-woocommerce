<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

/**
 * Verifies X-Stablevoy-Signature: t=<unix>,v1=<hex hmac-sha256(secret, t + "." + raw body)>.
 * Rejects stale timestamps (replay window) and compares in constant time.
 */
final class SignatureVerifier
{
    public function __construct(
        private readonly string $secret,
        private readonly int $toleranceSeconds,
    ) {
    }

    public function isValid(string $rawBody, string $header, int $now): bool
    {
        if ($this->secret === '' || $header === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $pair) {
            $kv = explode('=', trim($pair), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }
        $timestamp = isset($parts['t']) && ctype_digit($parts['t']) ? (int) $parts['t'] : 0;
        if ($timestamp === 0 || abs($now - $timestamp) > $this->toleranceSeconds || !isset($parts['v1'])) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $this->secret);
        return hash_equals($expected, $parts['v1']);
    }
}
