<?php
/**
 * Removes everything the plugin stored when it is deleted: the gateway settings (including the API key and the
 * webhook signing secret), the cached limits, the recorded key leak notice, the confirmed payout wallets and any webhook locks left behind. Orders keep their Stablevoy notes
 * and metadata, which belong to the order history.
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('woocommerce_stablevoy_settings');
delete_transient('stablevoy_limits');
delete_transient('stablevoy_checkout_terms');
delete_transient('stablevoy_checkout_terms_v2');
delete_transient('stablevoy_checkout_terms_v3');
delete_transient('stablevoy_checkout_terms_v4');
delete_option('stablevoy_key_leak');
delete_option('stablevoy_payout_wallets');
delete_transient('stablevoy_limits_failed');

global $wpdb;
$stablevoy_locks = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('stablevoy_lock_') . '%')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-off cleanup of this plugin's own rows on uninstall
foreach ($stablevoy_locks as $stablevoy_lock) {
    delete_option($stablevoy_lock);
}
