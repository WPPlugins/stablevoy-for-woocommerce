<?php
/**
 * Plugin Name:       Stablevoy: USDT and USDC Crypto Payments for WooCommerce
 * Plugin URI:        https://stablevoy.com
 * Description:       Accept USDT (TRC20 on Tron, with no fee) and USDC straight to your own wallet. Non-custodial: funds can only reach your payout address.
 * Version:           1.11.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.5
 * WC tested up to: 11.3
 * Author:            Stablevoy
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stablevoy-for-woocommerce
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

(new Stablevoy\WooCommerce\Plugin(
    __FILE__,
    new Stablevoy\WooCommerce\Guard\CurrencyGuard(),
    new Stablevoy\WooCommerce\Guard\MoneyConverter(),
))->boot();
