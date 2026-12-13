<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Export;

/**
 * The "Stablevoy export" part of the plugin's settings page. Its inputs carry no name, so saving the settings never sends
 * them; assets/admin.js builds the download address from them.
 */
final class ExportForm
{
    private const ALLOWED_HTML = [
        'div' => ['class' => true],
        'h3' => [],
        'p' => ['class' => true],
        'label' => ['for' => true],
        'input' => ['type' => true, 'id' => true, 'value' => true, 'max' => true],
        'button' => ['type' => true, 'class' => true, 'data-export-kind' => true, 'data-export-url' => true],
    ];

    public function __construct(private readonly string $gatewayId)
    {
    }

    public function register(): void
    {
        add_action('woocommerce_after_settings_checkout', [$this, 'render']);
    }

    public function render(): void
    {
        $section = isset($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check, nothing is changed
        if ($section !== $this->gatewayId || !current_user_can(ExportDownload::CAPABILITY)) {
            return;
        }
        $today = gmdate('Y-m-d');
        $url = ExportDownload::url();
        $button = static fn (string $kind, string $text): string => '<button type="button" class="button stablevoy-export" data-export-kind="' . esc_attr($kind) . '" data-export-url="' . esc_url($url) . '">' . esc_html($text) . '</button> ';
        echo wp_kses(
            '<div class="stablevoy-export-form"><h3>' . esc_html__('Stablevoy export', 'stablevoy-for-woocommerce') . '</h3>'
            . '<p class="description">' . esc_html__('CSV files for your accounting, for whole UTC days (at most 366 days at once).', 'stablevoy-for-woocommerce') . '</p>'
            . '<p><label for="stablevoy-export-from">' . esc_html__('From', 'stablevoy-for-woocommerce') . '</label> <input type="date" id="stablevoy-export-from" max="' . esc_attr($today) . '" value="' . esc_attr(gmdate('Y-m-01')) . '"> '
            . '<label for="stablevoy-export-to">' . esc_html__('To', 'stablevoy-for-woocommerce') . '</label> <input type="date" id="stablevoy-export-to" max="' . esc_attr($today) . '" value="' . esc_attr($today) . '"></p>'
            . '<p>' . $button(ExportRequest::TRANSACTIONS, __('Download transactions', 'stablevoy-for-woocommerce')) . $button(ExportRequest::INVOICES, __('Download invoices', 'stablevoy-for-woocommerce')) . '</p></div>',
            self::ALLOWED_HTML,
        );
    }
}
