<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

/** Calls the Stablevoy REST API with the store's API key. Every failure is an ApiException. */
final class StablevoyClient
{
    public function __construct(
        private readonly HttpTransport $transport,
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {
    }

    public function createInvoice(int $amountUsdCents, string $externalReference, string $idempotencyKey, string $returnUrl): CreatedInvoice
    {
        $data = $this->call('POST', '/v1/invoices', [
            'amountUsdCents' => $amountUsdCents,
            'externalReference' => $externalReference,
            'returnUrl' => $returnUrl,
        ], ['idempotency-key' => $idempotencyKey]);

        if (!isset($data['id'], $data['checkoutUrl'], $data['amountUsdCents']) || !is_string($data['id']) || !is_string($data['checkoutUrl'])) {
            throw new ApiException('unexpected_response', 'The API answered without an invoice id or checkout URL', 0);
        }
        return new CreatedInvoice($data['id'], $data['checkoutUrl'], (int) $data['amountUsdCents']);
    }

    public function store(): StoreInfo
    {
        $data = $this->call('GET', '/v1/store', null);
        if (!is_string($data['name'] ?? null) || !is_string($data['status'] ?? null)) {
            throw new ApiException('unexpected_response', 'The API answered without the store name', 0);
        }
        $networks = array_values(array_filter(is_array($data['enabledNetworks'] ?? null) ? $data['enabledNetworks'] : [], 'is_string'));
        return new StoreInfo($data['name'], $data['status'], $networks, is_string($data['webhookUrl'] ?? null) ? $data['webhookUrl'] : null);
    }

    public function limits(): StoreLimits
    {
        $platform = $this->call('GET', '/v1/limits', null);
        $store = $this->call('GET', '/v1/store', null);
        $min = max((int) ($platform['minInvoiceUsdCents'] ?? 0), (int) ($store['minInvoiceUsdCents'] ?? 0));
        $platformMax = (int) ($platform['maxInvoiceUsdCents'] ?? 0);
        $storeMax = isset($store['maxInvoiceUsdCents']) ? (int) $store['maxInvoiceUsdCents'] : $platformMax;
        if ($min <= 0 || $platformMax <= 0) {
            throw new ApiException('unexpected_response', 'The API returned no invoice limits', 0);
        }
        return new StoreLimits($min, min($platformMax, $storeMax));
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $extraHeaders
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body, array $extraHeaders = []): array
    {
        $headers = ['authorization' => 'Bearer ' . $this->apiKey, 'accept' => 'application/json'] + $extraHeaders;
        if ($body !== null) {
            $headers['content-type'] = 'application/json';
        }
        $response = $this->transport->request($method, rtrim($this->baseUrl, '/') . $path, $headers, $body === null ? null : (string) json_encode($body));
        $decoded = json_decode($response->body, true);
        $data = is_array($decoded) ? $decoded : [];
        if ($response->status < 200 || $response->status >= 300) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped where it is shown (esc_html, textContent)
            throw new ApiException(
                is_string($data['code'] ?? null) ? $data['code'] : 'http_error',
                is_string($data['detail'] ?? null) ? $data['detail'] : 'HTTP ' . $response->status,
                $response->status,
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $data;
    }
}
