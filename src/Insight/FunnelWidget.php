<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

use Stablevoy\WooCommerce\Gateway\GatewaySettings;

/**
 * The "Stablevoy payment page" card on the WordPress Dashboard: where buyers of the store stop on the payment page, for
 * a period. The numbers are loaded after the page by InsightAjax, so the Dashboard never waits for the Stablevoy API.
 */
final class FunnelWidget
{
    private const ID = 'stablevoy_checkout_funnel';

    /** @param \Closure(): GatewaySettings $settings */
    public function __construct(
        private readonly \Closure $settings,
        private readonly InsightScript $script,
        private readonly string $settingsUrl,
        private readonly string $dashboardUrl,
    ) {
    }

    public function register(): void
    {
        add_action('wp_dashboard_setup', [$this, 'add']);
    }

    public function add(): void
    {
        if (!current_user_can(InsightAjax::FUNNEL_CAPABILITY)) {
            return;
        }
        wp_add_dashboard_widget(self::ID, __('Stablevoy payment page', 'stablevoy-for-woocommerce'), [$this, 'render']);
    }

    public function render(): void
    {
        $missing = ($this->settings)()->missing();
        if ($missing !== []) {
            // Nothing to ask the API with: say so instead of an empty card.
            /* translators: %s: comma-separated list of missing settings */
            echo '<p>' . esc_html(sprintf(__('Stablevoy is not set up: missing or invalid %s.', 'stablevoy-for-woocommerce'), implode(', ', $missing))) . '</p>';
            echo '<p><a href="' . esc_url($this->settingsUrl) . '">' . esc_html__('Open the Stablevoy settings', 'stablevoy-for-woocommerce') . '</a></p>';
            return;
        }
        $this->script->enqueue();
        echo '<div class="stablevoy-insight" data-kind="funnel"';
        $this->script->printAttributes(InsightAjax::FUNNEL);
        echo '><p><select class="stablevoy-insight-period" aria-label="' . esc_attr__('Period', 'stablevoy-for-woocommerce') . '">';
        foreach (FunnelPeriod::choices() as $name => $label) {
            echo '<option value="' . esc_attr($name) . '"';
            selected($name, FunnelPeriod::INITIAL);
            echo '>' . esc_html($label) . '</option>';
        }
        echo '</select></p><div class="stablevoy-insight-body" aria-live="polite"></div>';
        echo '<p><a href="' . esc_url($this->dashboardUrl) . '" target="_blank" rel="noreferrer">' . esc_html__('Open in the Stablevoy dashboard', 'stablevoy-for-woocommerce') . '</a></p></div>';
    }
}
