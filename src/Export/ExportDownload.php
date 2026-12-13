<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Export;

/**
 * admin-post.php?action=stablevoy_export: streams a CSV file of the store to a shop manager. Capability and nonce first,
 * then the inputs; the file is never cached.
 */
final class ExportDownload
{
    public const ACTION = 'stablevoy_export';
    public const CAPABILITY = 'manage_woocommerce';

    /** @param \Closure(): ExportService $exports built only when a file is asked */
    public function __construct(private readonly \Closure $exports)
    {
    }

    public function register(): void
    {
        add_action('admin_post_' . self::ACTION, [$this, 'handle']);
    }

    /** The address the export buttons start from; the script adds the kind and the days. */
    public static function url(): string
    {
        return wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION), self::ACTION);
    }

    public function handle(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('Not allowed.', 'stablevoy-for-woocommerce'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        $request = ExportRequest::parse(
            isset($_GET['kind']) ? sanitize_key(wp_unslash($_GET['kind'])) : '',
            isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : '',
            isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : '',
        );
        if (is_string($request)) {
            wp_die(esc_html($request), '', ['response' => 400, 'back_link' => true]);
        }
        try {
            $csv = ($this->exports)()->download($request);
        } catch (ExportFailed $e) {
            wp_die(esc_html($e->getMessage()), '', ['response' => 502, 'back_link' => true]);
        }
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $request->filename() . '"');
        header('X-Content-Type-Options: nosniff');
        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file sent as an attachment, not HTML
        exit;
    }
}
