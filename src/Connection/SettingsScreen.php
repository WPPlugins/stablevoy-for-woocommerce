<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Connection;

/**
 * The help, webhook address and status shown above the gateway's settings fields. Plain HTML, every value escaped;
 * the caller prints it through wp_kses with ALLOWED_HTML. The copy and test buttons are wired by assets/admin.js.
 */
final class SettingsScreen
{
    public const DASHBOARD_URL = 'https://stablevoy.com/app/';
    public const GUIDE_URL = 'https://stablevoy.com/docs/#woocommerce';

    /** Exactly the tags and attributes render() and ConnectPanel::render() produce. */
    public const ALLOWED_HTML = [
        'div' => ['class' => true],
        'strong' => [],
        'em' => [],
        'ol' => [],
        'ul' => ['id' => true],
        'li' => ['class' => true],
        'p' => [],
        'br' => [],
        'a' => ['href' => true, 'target' => true, 'rel' => true, 'class' => true],
        'label' => ['for' => true],
        'input' => ['type' => true, 'id' => true, 'class' => true, 'readonly' => true, 'value' => true],
        'button' => ['type' => true, 'id' => true, 'class' => true, 'data-copy-target' => true, 'data-nonce' => true],
        'span' => ['class' => true, 'aria-hidden' => true],
    ];

    /** @param list<CheckLine> $status */
    public function render(string $webhookUrl, array $status, string $nonce): string
    {
        $lines = '';
        foreach ($status as $line) {
            $lines .= $this->line($line);
        }
        $dashboard = '<a href="' . esc_url(self::DASHBOARD_URL) . '" target="_blank" rel="noreferrer">' . esc_html__('Stablevoy dashboard', 'stablevoy-for-woocommerce') . '</a>';
        $guide = '<a href="' . esc_url(self::GUIDE_URL) . '" target="_blank" rel="noreferrer">stablevoy.com/docs</a>';
        return '<div class="stablevoy-admin">'
            . '<div class="stablevoy-admin-help"><strong>' . esc_html__('Or connect by hand in three steps', 'stablevoy-for-woocommerce') . '</strong><ol>'
            /* translators: 1: link to the Stablevoy dashboard, 2: name of the dashboard tab, 3: name of the card on that tab */
            . '<li>' . sprintf(esc_html__('In the %1$s open your store, tab %2$s, card %3$s, and enter this shop\'s address.', 'stablevoy-for-woocommerce'), $dashboard, '<em>' . esc_html__('Integrations', 'stablevoy-for-woocommerce') . '</em>', '<em>WooCommerce</em>') . '</li>'
            . '<li>' . esc_html__('Copy the API URL, the API key and the webhook signing secret from there into the fields below, tick Enable and save.', 'stablevoy-for-woocommerce') . '</li>'
            /* translators: 1: name of the Test connection button, 2: link to the setup guide */
            . '<li>' . sprintf(esc_html__('Click %1$s. Every line should turn green. Full guide: %2$s.', 'stablevoy-for-woocommerce'), '<em>' . esc_html__('Test connection', 'stablevoy-for-woocommerce') . '</em>', $guide) . '</li>'
            . '</ol></div>'
            . '<p><label for="stablevoy-webhook-url"><strong>' . esc_html__('Webhook URL of this shop', 'stablevoy-for-woocommerce') . '</strong></label><br>'
            . '<input type="text" id="stablevoy-webhook-url" class="regular-text code" readonly value="' . esc_attr($webhookUrl) . '"> '
            . '<button type="button" class="button stablevoy-copy" data-copy-target="stablevoy-webhook-url">' . esc_html__('Copy', 'stablevoy-for-woocommerce') . '</button>'
            . '<br><span class="description">' . esc_html__('The dashboard fills it in when you enter the shop address. If it shows a different one, paste this one into the store settings there.', 'stablevoy-for-woocommerce') . '</span></p>'
            . '<div class="stablevoy-status"><strong>' . esc_html__('Status', 'stablevoy-for-woocommerce') . '</strong><ul id="stablevoy-status-lines">' . $lines . '</ul>'
            . '<button type="button" class="button button-secondary" id="stablevoy-test" data-nonce="' . esc_attr($nonce) . '">' . esc_html__('Test connection', 'stablevoy-for-woocommerce') . '</button> '
            . '<span class="description">' . esc_html__('Uses the saved settings: save first if you changed them.', 'stablevoy-for-woocommerce') . '</span></div>'
            . '</div>';
    }

    private function line(CheckLine $line): string
    {
        $marks = ['ok' => '&#10003;', 'warn' => '!', 'bad' => '&#10007;'];
        return '<li class="is-' . $line->state() . '"><span aria-hidden="true">' . $marks[$line->state()] . '</span> <strong>'
            . esc_html($line->label) . ':</strong> ' . esc_html($line->detail) . '</li>';
    }
}
