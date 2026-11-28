<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Gateway;

use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use StablevoyWooVendor\Stablevoy\Model\CreateInvoice;
use Stablevoy\WooCommerce\Api\ApiFailure;
use Stablevoy\WooCommerce\Api\CheckoutTerms;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Connection\ConnectionAjax;
use Stablevoy\WooCommerce\Connection\ConnectActions;
use Stablevoy\WooCommerce\Connection\ConnectPanel;
use Stablevoy\WooCommerce\Connection\ConnectionCheck;
use Stablevoy\WooCommerce\Connection\SettingsScreen;
use Stablevoy\WooCommerce\Guard\CurrencyGuard;
use Stablevoy\WooCommerce\Guard\CurrencyVerdict;
use Stablevoy\WooCommerce\Guard\MoneyConverter;
use Stablevoy\WooCommerce\Order\OrderRepository;
use Stablevoy\WooCommerce\Order\PayableOrder;
use Stablevoy\WooCommerce\Order\PriceLine;
use Stablevoy\WooCommerce\Payout\PayoutGuard;
use Stablevoy\WooCommerce\Payout\PayoutNotice;
use Stablevoy\WooCommerce\Payout\PayoutWalletStore;
use WC_Payment_Gateway;

/**
 * WooCommerce gateway, registered as a ready instance so every collaborator comes through the constructor.
 * Misconfiguration hides the gateway at checkout and shows an admin notice (Plugin::configurationNotice).
 */
final class Gateway extends WC_Payment_Gateway
{
    public const ID = 'stablevoy';
    /** Renamed in 1.6.0: CheckoutTerms gained fields, and a terms object cached by an older version must not be read. */
    /** v2 since 1.10.0: CheckoutTerms gained the webhook state, so an object cached by 1.9.x is never read back. */
    /** v3 since 1.11.0: CheckoutTerms gained the store currencies. */
    /** v4 since 1.14.0: CheckoutTerms gained the payout wallets the API names. */
    public const LIMITS_TRANSIENT = 'stablevoy_checkout_terms_v4';
    /** Set for a minute after a failed limits lookup, so an unreachable API does not slow every checkout page. */
    public const LIMITS_FAILED_TRANSIENT = 'stablevoy_limits_failed';
    private const SECRET_FIELDS = ['api_key', 'webhook_secret'];
    public const FLOW_REDIRECT = 'redirect';
    public const FLOW_WIDGET = 'widget';

    /**
     * @param StablevoyClientFactory $invoiceClients for invoice creation (generous timeout)
     * @param StablevoyClientFactory $checkoutClients for the checkout terms lookup while a checkout page renders (short timeout)
     */
    public function __construct(
        private readonly StablevoyClientFactory $invoiceClients,
        private readonly StablevoyClientFactory $checkoutClients,
        private readonly OrderRepository $orders,
        private readonly CurrencyGuard $currency,
        private readonly MoneyConverter $money,
        private readonly ConnectionCheck $connection,
        private readonly SettingsScreen $screen,
        private readonly ConnectPanel $connectPanel,
        private readonly ConnectActions $connectActions,
        private readonly PriceLine $priceLine,
        private readonly PayoutGuard $payouts,
        private readonly PayoutWalletStore $wallets,
    ) {
        $this->id = self::ID;
        $this->method_title = __('Stablevoy (USDT / USDC)', 'stablevoy-for-woocommerce');
        $this->method_description = __('Non-custodial stablecoin payments straight to your own wallet.', 'stablevoy-for-woocommerce');
        $this->has_fields = false;
        $this->supports = ['products'];
        $this->init_form_fields();
        $this->init_settings();
        $this->title = (string) $this->get_option('title');
        $this->description = (string) $this->get_option('description');
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
        add_action('woocommerce_thankyou_' . $this->id, [$this, 'thankYou']);
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, static function (): void {
            delete_transient(self::LIMITS_TRANSIENT);
            delete_transient(self::LIMITS_FAILED_TRANSIENT);
        });
    }

    public function init_form_fields(): void
    {
        $this->form_fields = [
            'enabled' => ['title' => __('Enable', 'stablevoy-for-woocommerce'), 'type' => 'checkbox', 'label' => __('Accept stablecoin payments', 'stablevoy-for-woocommerce'), 'default' => 'no'],
            'title' => ['title' => __('Title', 'stablevoy-for-woocommerce'), 'type' => 'text', 'default' => __('Pay with USDT or USDC', 'stablevoy-for-woocommerce')],
            'description' => ['title' => __('Description', 'stablevoy-for-woocommerce'), 'type' => 'textarea', 'default' => __('Pay with stablecoins on Base, Arbitrum, Optimism, Avalanche, Polygon, BNB Chain or Tron.', 'stablevoy-for-woocommerce')],
            'api_base_url' => ['title' => __('API URL', 'stablevoy-for-woocommerce'), 'type' => 'text', 'description' => __('Copy it from the WooCommerce card on the Integrations tab of your store in the Stablevoy dashboard, for example https://api.stablevoy.com', 'stablevoy-for-woocommerce'), 'default' => ''],
            'api_key' => ['title' => __('API key', 'stablevoy-for-woocommerce'), 'type' => 'password', 'description' => __('Created in the same place and shown once. Starts with svk_live_ or, for older keys, sk_live_ (svk_test_ or sk_test_ on testnets).', 'stablevoy-for-woocommerce'), 'default' => ''],
            'webhook_secret' => ['title' => __('Webhook signing secret', 'stablevoy-for-woocommerce'), 'type' => 'password', 'description' => __('Shown once when the webhook URL is set in the dashboard; a new one can be made there. Starts with svwhsec_ or, for older secrets, whsec_.', 'stablevoy-for-woocommerce'), 'default' => ''],
            'payment_flow' => [
                'title' => __('How the customer pays', 'stablevoy-for-woocommerce'),
                'type' => 'select',
                'options' => [
                    self::FLOW_REDIRECT => __('Stablevoy payment page', 'stablevoy-for-woocommerce'),
                    self::FLOW_WIDGET => __('On this site (widget)', 'stablevoy-for-woocommerce'),
                ],
                'description' => __('The widget shows the same payment page in a window on your order page. It loads a script from stablevoy.com and works only when the store website in the Stablevoy dashboard is this shop\'s address; "Test connection" checks it.', 'stablevoy-for-woocommerce'),
                'default' => self::FLOW_REDIRECT,
            ],
        ];
    }

    /**
     * Secret fields render empty: the saved value is never printed into the page. The placeholder says that one is
     * saved and shows its last four characters, so the merchant can tell which key it is.
     *
     * @param array<string, mixed> $data
     */
    public function generate_password_html($key, $data): string
    {
        $data = wp_parse_args($data, ['title' => '', 'description' => '', 'desc_tip' => false]);
        $field = $this->get_field_key($key);
        $saved = (string) $this->get_option($key);
        $placeholder = $saved === ''
            ? ''
            /* translators: %s: last four characters of the saved key or secret */
            : sprintf(__('Saved, ends with ...%s. Leave empty to keep it.', 'stablevoy-for-woocommerce'), substr($saved, -4));
        $title = (string) ($data['title'] ?? '');
        return '<tr valign="top"><th scope="row" class="titledesc"><label for="' . esc_attr($field) . '">' . esc_html($title) . '</label></th>'
            . '<td class="forminp"><fieldset><legend class="screen-reader-text"><span>' . esc_html($title) . '</span></legend>'
            . '<input class="input-text regular-input" type="password" name="' . esc_attr($field) . '" id="' . esc_attr($field) . '" value="" placeholder="' . esc_attr($placeholder) . '" autocomplete="new-password" /> '
            . $this->get_description_html($data)
            . '</fieldset></td></tr>';
    }

    /** An empty secret field keeps the saved value; anything typed replaces it. */
    public function validate_password_field($key, $value): string
    {
        $typed = trim((string) $value);
        return $typed === '' && in_array($key, self::SECRET_FIELDS, true) ? (string) $this->get_option($key) : $typed;
    }

    /** Help, the webhook address and the status above the fields; the fields themselves come from WooCommerce. */
    public function admin_options(): void
    {
        $settings = $this->settings();
        $connected = $settings->missing() === [];
        $storeName = trim((string) $this->get_option(WcGatewayOptions::STORE_OPTION));
        echo wp_kses(
            $this->connectPanel->render(
                $connected,
                $storeName === '' ? null : $storeName,
                $connected && $this->enabled !== 'yes' && $this->currencyVerdict()->ok,
                $this->connectActions->url(ConnectActions::START),
                $this->connectActions->url(ConnectActions::DISCONNECT),
                $this->connectActions->url(ConnectActions::ENABLE),
            ),
            SettingsScreen::ALLOWED_HTML,
        );
        $confirmed = $this->wallets->confirmed();
        echo '<p class="stablevoy-payout">' . esc_html($confirmed === null
            ? __('Payout wallets: not confirmed in this shop yet, see the notice above.', 'stablevoy-for-woocommerce')
            /* translators: %s: the confirmed payout wallets */
            : sprintf(__('Payments go to: %s (confirmed in this shop; the payment page refuses any other wallet).', 'stablevoy-for-woocommerce'), PayoutNotice::describe($confirmed))) . '</p>';
        echo wp_kses(
            $this->screen->render(
                rest_url('stablevoy/v1/webhook'),
                $this->connection->local($settings, $this->currencyVerdict()),
                wp_create_nonce(ConnectionAjax::ACTION),
            ),
            SettingsScreen::ALLOWED_HTML,
        );
        parent::admin_options();
    }

    public function settings(): GatewaySettings
    {
        return new GatewaySettings(
            trim((string) $this->get_option('api_base_url')),
            trim((string) $this->get_option('api_key')),
            trim((string) $this->get_option('webhook_secret')),
            $this->get_option('payment_flow') === self::FLOW_WIDGET,
        );
    }

    public function is_available(): bool
    {
        if (!parent::is_available() || $this->settings()->missing() !== []) {
            return false;
        }
        $verdict = $this->currencyVerdict();
        if (!$verdict->ok) {
            return false;
        }
        $total = WC()->cart?->get_total('edit');
        if ($total === null) {
            return true;
        }
        $terms = $this->checkoutTerms();
        if ($terms === null) {
            return false;
        }
        // Another currency is shown against the range at the rate in use now; the API converts the real price at creation.
        $cents = $verdict->currency === null
            ? $this->money->toCents((string) $total)
            : $verdict->currency->estimateUsdCents($this->money->toMinor((string) $total, $verdict->currency->exponent));
        return $cents !== null && $terms->allows($cents);
    }

    /** Whether the shop currency can be invoiced now (spec SPEC-multicurrency 3.7); the reason is shown in the admin. */
    public function currencyVerdict(): CurrencyVerdict
    {
        $currency = get_woocommerce_currency();
        // USD needs no API answer, so a USD shop's settings screen still makes no request.
        $terms = $currency !== CurrencyGuard::USD && $this->settings()->missing() === [] ? $this->checkoutTerms() : null;
        return $this->currency->verdict($currency, wc_get_price_decimals(), $terms);
    }

    /** @return array{result: string, redirect?: string} */
    public function process_payment($order_id): array
    {
        $order = $this->orders->find((int) $order_id);
        $wcOrder = wc_get_order($order_id);
        if ($order === null || $wcOrder === false) {
            wc_add_notice(__('Order not found.', 'stablevoy-for-woocommerce'), 'error');
            return ['result' => 'failure'];
        }
        $price = $this->price($order);
        if (is_string($price)) {
            wc_add_notice(__('This payment method is not available right now. Please choose another one or try again later.', 'stablevoy-for-woocommerce'), 'error');
            $order->addNote($price);
            return ['result' => 'failure'];
        }
        [$request, $key] = $price;
        try {
            $created = $this->invoiceClients->create($this->settings())->invoices()->create(
                new CreateInvoice($request['usdCents'], (string) $order->id(), $this->get_return_url($wcOrder), null, $request['amount'], $request['currency']),
                // The attempt number changes when an invoice expired unpaid, so paying again gets a fresh invoice.
                'wc-' . $order->id() . '-' . $key . '-' . $order->invoiceAttempt(),
            );
            // The link carries the confirmed payout wallets; with none of them left the buyer is not sent (PayoutGuard).
            $link = $this->payouts->link($created, $order);
        } catch (StablevoyException $e) {
            // The buyer gets no internals of the shop's setup; the merchant finds them in the order notes.
            wc_add_notice(__('This payment method is not available right now. Please choose another one or try again later.', 'stablevoy-for-woocommerce'), 'error');
            /* translators: 1: error code from the Stablevoy API, 2: error message from the Stablevoy API */
            $order->addNote(sprintf(__('Stablevoy: invoice creation failed (%1$s): %2$s', 'stablevoy-for-woocommerce'), ApiFailure::code($e), $e->getMessage()));
            return ['result' => 'failure'];
        }
        if ($link === null) {
            wc_add_notice(__('This payment method is not available right now. Please choose another one or try again later.', 'stablevoy-for-woocommerce'), 'error');
            return ['result' => 'failure'];
        }
        $order->setInvoiceId($created->invoice->id);
        if ($created->invoice->pricing !== null) {
            $line = $this->priceLine->of($created->invoice->pricing, $created->invoice->amountUsdCents);
            $order->setPriceLine($line);
            // Its own note: WooCommerce drops the note of a status change when the order is already pending.
            $order->addNote('Stablevoy: ' . $line);
        }
        /* translators: %s: Stablevoy invoice id */
        $order->setStatus('pending', sprintf(__('Stablevoy: waiting for the customer to pay invoice %s', 'stablevoy-for-woocommerce'), $created->invoice->id));
        // Widget: the order pay page of this shop opens the payment page in a window (PayPage, spec SPEC-widget C.3).
        return ['result' => 'success', 'redirect' => $this->settings()->widget ? $wcOrder->get_checkout_payment_url(true) : $link];
    }

    /**
     * What the invoice is created with: US cents for a USD order (the idempotency key of every earlier version), or the
     * total in the smallest units of the order currency. A string is the order note saying why it cannot be created.
     *
     * @return array{array{usdCents: ?int, amount: ?int, currency: ?string}, string}|string
     */
    private function price(PayableOrder $order): array|string
    {
        $code = $order->currency();
        if ($code === CurrencyGuard::USD) {
            $cents = $order->totalUsdCents();
            return [['usdCents' => $cents, 'amount' => null, 'currency' => null], (string) $cents];
        }
        $known = $this->checkoutTerms()?->currency($code);
        if ($known === null) {
            /* translators: %s: the order currency code */
            return sprintf(__('Stablevoy: no invoice was created because the order is in %s, which the Stablevoy API does not list for this store right now.', 'stablevoy-for-woocommerce'), $code);
        }
        try {
            $amount = $order->totalMinor($known->exponent);
        } catch (\InvalidArgumentException) {
            /* translators: 1: the order currency code, 2: decimals of that currency */
            return sprintf(__('Stablevoy: no invoice was created because the order total has more decimals than %1$s has (%2$d).', 'stablevoy-for-woocommerce'), $code, $known->exponent);
        }
        return [['usdCents' => null, 'amount' => $amount, 'currency' => $code], $amount . $code];
    }

    /** The price in the shop currency and the US dollars to pay, for an order in another currency. */
    public function thankYou($order_id): void
    {
        $line = $this->orders->find((int) $order_id)?->priceLine();
        if ($line !== null) {
            echo '<p class="stablevoy-price">' . esc_html($line) . '</p>';
        }
    }

    /** True for a minute after the API could not be reached for the checkout terms (shown in the admin notice). */
    public function limitsUnavailable(): bool
    {
        return get_transient(self::LIMITS_FAILED_TRANSIENT) !== false;
    }

    /** Invoice range and payable networks, cached for ten minutes; null while the API cannot be reached. */
    public function checkoutTerms(): ?CheckoutTerms
    {
        $cached = get_transient(self::LIMITS_TRANSIENT);
        if ($cached instanceof CheckoutTerms) {
            return $cached;
        }
        if ($this->limitsUnavailable()) {
            return null;
        }
        try {
            $terms = CheckoutTerms::read($this->checkoutClients->create($this->settings()));
        } catch (StablevoyException) {
            set_transient(self::LIMITS_FAILED_TRANSIENT, '1', MINUTE_IN_SECONDS);
            return null;
        }
        set_transient(self::LIMITS_TRANSIENT, $terms, 10 * MINUTE_IN_SECONDS);
        return $terms;
    }
}
