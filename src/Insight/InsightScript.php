<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

/** The script and style of the payment page cards, and the data attributes that tell the script what to ask. */
final class InsightScript
{
    private const HANDLE = 'stablevoy-insight';

    public function __construct(
        private readonly string $pluginFile,
        private readonly string $version,
    ) {
    }

    /** Enqueued only by a card that is shown. */
    public function enqueue(): void
    {
        wp_enqueue_script(self::HANDLE, plugins_url('assets/insight.js', $this->pluginFile), [], $this->version, true);
        wp_enqueue_style(self::HANDLE, plugins_url('assets/insight.css', $this->pluginFile), [], $this->version);
    }

    /**
     * Prints the data attributes of a card: where to ask, the nonce of its action and the texts the script shows itself,
     * so the script holds no wording of its own. Each value is escaped where it is printed.
     */
    public function printAttributes(string $action): void
    {
        $attributes = [
            'ajax' => admin_url('admin-ajax.php'),
            'action' => $action,
            'nonce' => wp_create_nonce($action),
            'loading' => __('Loading...', 'stablevoy-for-woocommerce'),
            'failed' => __('The card could not load:', 'stablevoy-for-woocommerce'),
        ];
        foreach ($attributes as $name => $value) {
            echo ' data-' . esc_attr($name) . '="' . esc_attr($value) . '"';
        }
    }
}
