<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Webhook;

/**
 * A secret of this shop that GitHub found in public code, as the api_key.leaked or webhook_secret.leaked event tells it
 * (spec SPEC-plugins-leaks-webhook-health 3.1). Holds the visible prefix only, never the secret.
 */
final class KeyLeak
{
    public const API_KEY = 'api_key';
    public const WEBHOOK_SECRET = 'webhook_secret';

    public function __construct(
        public readonly string $kind,
        public readonly string $prefix,
        public readonly string $url,
        public readonly string $foundAt,
    ) {
    }

    /**
     * The leak an event reports, or null when the event is not a leak event or misses a field.
     *
     * @param array<mixed> $data the event data as signed
     */
    public static function fromEvent(string $type, array $data): ?self
    {
        [$kind, $secretKey] = match ($type) {
            'api_key.leaked' => [self::API_KEY, 'apiKey'],
            'webhook_secret.leaked' => [self::WEBHOOK_SECRET, 'webhookSecret'],
            default => [null, null],
        };
        if ($kind === null) {
            return null;
        }
        $secret = $data[$secretKey] ?? null;
        $leak = $data['leak'] ?? null;
        if (!is_array($secret) || !is_array($leak) || !is_string($secret['prefix'] ?? null) || !is_string($leak['url'] ?? null) || !is_string($leak['foundAt'] ?? null) || $secret['prefix'] === '') {
            return null;
        }
        return new self($kind, $secret['prefix'], $leak['url'], $leak['foundAt']);
    }

    /** True while the saved secret is still the leaked one: the notice goes away by itself once it is replaced. */
    public function matches(string $savedSecret): bool
    {
        return $savedSecret !== '' && str_starts_with($savedSecret, $this->prefix);
    }

    /** The report link, only when it is https (the API refuses anything else; checked again before it is printed). */
    public function safeUrl(): ?string
    {
        return str_starts_with($this->url, 'https://') ? $this->url : null;
    }

    /** @return array{kind: string, prefix: string, url: string, foundAt: string} */
    public function toArray(): array
    {
        return ['kind' => $this->kind, 'prefix' => $this->prefix, 'url' => $this->url, 'foundAt' => $this->foundAt];
    }

    /** @param array<mixed> $row */
    public static function fromArray(array $row): ?self
    {
        foreach (['kind', 'prefix', 'url', 'foundAt'] as $field) {
            if (!is_string($row[$field] ?? null)) {
                return null;
            }
        }
        return new self($row['kind'], $row['prefix'], $row['url'], $row['foundAt']);
    }
}
