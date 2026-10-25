=== Stablevoy: USDT and USDC Crypto Payments for WooCommerce ===
Contributors: stablevoy
Tags: usdt, usdc, trc20, crypto payments, stablecoin
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept USDT (TRC20 on Tron, with no fee) and USDC crypto payments in WooCommerce, paid straight to your own wallet. Non-custodial.

== Description ==

Stablevoy is a non-custodial crypto payment gateway for WooCommerce for the two biggest stablecoins, USDT (Tether) and USDC. Customers pay a dollar amount on chain, and the money goes straight to your own wallet. USDC and USDT are accepted on Base, Arbitrum, Optimism, Avalanche, Polygon and BNB Chain, and USDT on Tron.

Each order gets its own deposit address, backed by an immutable contract that can only forward funds to your payout wallet (minus a fixed fee). Stablevoy never holds your money.

On Tron (USDT TRC20, also written TRC-20) there is no contract at all: the customer pays your own wallet directly, an exact amount identifies the order, and Stablevoy takes no fee. A payment that arrives with another amount, for example from an exchange that took its withdrawal fee out of it, is listed in your Stablevoy dashboard for you to match to the order.

On the payment page the customer can pay on Tron with TronLink in the browser or from a mobile wallet that supports Tron, such as Trust Wallet, over WalletConnect: the page prepares the transfer of the exact amount and the customer confirms it in the wallet.

= External service =

This plugin connects to the Stablevoy API (the URL you configure, for example https://api.stablevoy.com) to create an invoice for each order and to read your invoice limits. It sends the order total, the order id and the order return URL. Stablevoy sends signed webhooks back to your site when a payment is confirmed. Terms of service: https://stablevoy.com/terms/ Privacy policy: https://stablevoy.com/privacy/

== Installation ==

1. Install and activate the plugin. Your store currency must be USD.
2. In the Stablevoy dashboard create a store and an API key, and set the webhook URL shown on the gateway settings page.
3. In WooCommerce, Settings, Payments, Stablevoy: paste the API URL, API key and webhook signing secret, then enable.

== Screenshots ==

1. The Stablevoy payment method at checkout.
2. The payment page: the buyer picks a network and pays to the order's own deposit address, checked in the browser before payment.
3. Gateway settings in WooCommerce with the connection test.
4. A paid order: the payment is confirmed on-chain and the order moves to Processing.

== Changelog ==

= 1.3.1 =
* Clearer plugin name, tags and description in the plugin directory. No change in how the plugin works.

= 1.3.0 =
* USDT on Tron: the customer pays your own wallet directly, with no fee from Stablevoy. The order note says so.
* On Tron the customer can pay with TronLink or from a mobile wallet such as Trust Wallet over WalletConnect.

= 1.2.1 =
* Taking over a stale webhook lock is now atomic, so two deliveries can no longer both process the same order.
* Admin notices appear only on the Plugins screen and the WooCommerce settings screens.

= 1.2.0 =
* Paying again for an order after its invoice expired creates a new invoice instead of reopening the expired one.
* A late underpayment or hold notice no longer moves an already paid order back to on hold.
* Checkout stays fast when the Stablevoy API cannot be reached: the failed lookup is remembered for a minute and uses a short timeout.
* Buyers see a neutral message when a payment cannot be started; the details go to the order notes.
* Webhook deliveries for the same order are handled one at a time.
* The saved API key and webhook secret are never printed back into the settings page.
* Deleting the plugin removes its settings, including the API key and the webhook secret.
* All texts are translatable. The plugin folder and text domain are now stablevoy-for-woocommerce.

= 1.1.0 =
* Setup help on the settings screen, the shop's webhook URL with a copy button, and a Test connection button that checks the key, the webhook URL and the invoice range.

= 1.0.0 =
* First release.
