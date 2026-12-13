<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Export;

use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use Stablevoy\WooCommerce\Api\ApiFailure;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;

/** Reads a CSV file of the store from the API with the shop's key (spec SPEC-release-refunds-csv-integrations 3.3). */
final class ExportService
{
    /** Byte order mark: spreadsheets open the file as UTF-8 with it. The SDK returns the text without one. */
    private const BOM = "\xEF\xBB\xBF";

    /** @param \Closure(): GatewaySettings $settings */
    public function __construct(
        private readonly StablevoyClientFactory $clients,
        private readonly \Closure $settings,
    ) {
    }

    /** @throws ExportFailed with the message to show when the file cannot be made */
    public function download(ExportRequest $request): string
    {
        $settings = ($this->settings)();
        if ($settings->missing() !== []) {
            /* translators: %s: comma-separated list of missing settings */
            $message = sprintf(__('Stablevoy is not set up: missing or invalid %s.', 'stablevoy-for-woocommerce'), implode(', ', $settings->missing()));
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where it is shown (ExportDownload)
            throw new ExportFailed($message);
        }
        try {
            $exports = $this->clients->create($settings)->exports();
            return self::BOM . ($request->kind === ExportRequest::TRANSACTIONS
                ? $exports->transactions($request->from, $request->to)
                : $exports->invoices($request->from, $request->to));
        } catch (StablevoyException $e) {
            /* translators: 1: error code from the Stablevoy API, 2: error message from the Stablevoy API */
            $message = sprintf(__('Stablevoy refused the export (%1$s): %2$s', 'stablevoy-for-woocommerce'), ApiFailure::code($e), ApiFailure::detail($e));
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where it is shown (ExportDownload)
            throw new ExportFailed($message);
        }
    }
}
