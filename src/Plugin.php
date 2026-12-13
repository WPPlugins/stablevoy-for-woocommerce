<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce;

use StablevoyWooVendor\Stablevoy\Checkout\CheckoutLink;
use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Automattic\WooCommerce\Utilities\FeaturesUtil;
use StablevoyWooVendor\Nyholm\Psr7\Factory\Psr17Factory;
use StablevoyWooVendor\Stablevoy\Http\RetryPolicy;
use StablevoyWooVendor\Stablevoy\Webhook\Verifier;
use Stablevoy\WooCommerce\Api\StablevoyClientFactory;
use Stablevoy\WooCommerce\Api\WpHttpClient;
use Stablevoy\WooCommerce\Connection\ConnectActions;
use Stablevoy\WooCommerce\Connection\ConnectCallback;
use Stablevoy\WooCommerce\Connection\ConnectController;
use Stablevoy\WooCommerce\Connection\ConnectEndpoints;
use Stablevoy\WooCommerce\Connection\ConnectNotices;
use Stablevoy\WooCommerce\Connection\ConnectPanel;
use Stablevoy\WooCommerce\Connection\ConnectStart;
use Stablevoy\WooCommerce\Connection\Disconnect;
use Stablevoy\WooCommerce\Connection\Pkce;
use Stablevoy\WooCommerce\Connection\WpTransientConnectSessions;
use Stablevoy\WooCommerce\Connection\ConnectionAjax;
use Stablevoy\WooCommerce\Connection\ConnectionCheck;
use Stablevoy\WooCommerce\Connection\SettingsScreen;
use Stablevoy\WooCommerce\Gateway\BlocksPaymentMethod;
use Stablevoy\WooCommerce\Gateway\Gateway;
use Stablevoy\WooCommerce\Gateway\WcGatewayOptions;
use Stablevoy\WooCommerce\Guard\CurrencyGuard;
use Stablevoy\WooCommerce\Guard\MoneyConverter;
use Stablevoy\WooCommerce\Order\OrderPaymentService;
use Stablevoy\WooCommerce\Order\PriceLine;
use Stablevoy\WooCommerce\Order\WcOrderRepository;
use Stablevoy\WooCommerce\Order\WpOptionOrderLock;
use Stablevoy\WooCommerce\Webhook\SubscriptionEventFilter;
use Stablevoy\WooCommerce\Webhook\WebhookController;
use Stablevoy\WooCommerce\Webhook\KeyLeakHandler;
use Stablevoy\WooCommerce\Webhook\WpOptionKeyLeakStore;
use Stablevoy\WooCommerce\Payout\PayoutController;
use Stablevoy\WooCommerce\Payout\PayoutGuard;
use Stablevoy\WooCommerce\Payout\PayoutNotice;
use Stablevoy\WooCommerce\Payout\PayoutReview;
use Stablevoy\WooCommerce\Payout\PayoutWalletStore;
use Stablevoy\WooCommerce\Payout\WpAdminMailer;
use Stablevoy\WooCommerce\Payout\WpOptionPayoutWalletStore;
use Stablevoy\WooCommerce\Support\WcPluginLog;
use Stablevoy\WooCommerce\Connection\AdminAlerts;
use Stablevoy\WooCommerce\Gateway\GatewaySettings;
use Stablevoy\WooCommerce\Gateway\CheckoutTermsCache;
use Stablevoy\WooCommerce\Gateway\PayPage;
use Stablevoy\WooCommerce\Order\CancellationGuard;
use Stablevoy\WooCommerce\Order\InvoiceCanceller;
use Stablevoy\WooCommerce\Insight\CheckoutInsight;
use Stablevoy\WooCommerce\Insight\FunnelView;
use Stablevoy\WooCommerce\Insight\FunnelWidget;
use Stablevoy\WooCommerce\Insight\InsightAjax;
use Stablevoy\WooCommerce\Insight\InsightErrors;
use Stablevoy\WooCommerce\Insight\InsightScript;
use Stablevoy\WooCommerce\Insight\TrailBox;
use Stablevoy\WooCommerce\Insight\TrailView;
use Stablevoy\WooCommerce\Export\ExportDownload;
use Stablevoy\WooCommerce\Export\ExportForm;
use Stablevoy\WooCommerce\Export\ExportService;
use Stablevoy\WooCommerce\Refund\RefundAjax;
use Stablevoy\WooCommerce\Refund\RefundBox;
use Stablevoy\WooCommerce\Refund\RefundEventHandler;
use Stablevoy\WooCommerce\Refund\RefundService;
use Stablevoy\WooCommerce\Refund\RefundView;
use Stablevoy\WooCommerce\Refund\WcRefundOrders;

/** Composition root: the only place that constructs the plugin's objects, and hook registration. */
final class Plugin
{
    private const WEBHOOK_TOLERANCE_SECONDS = 300;
    private const HTTP_TIMEOUT_SECONDS = 15;
    /** The limits lookup runs while a checkout page renders; it must not hold the page up for long. */
    private const CHECKOUT_HTTP_TIMEOUT_SECONDS = 5;
    private const ORDER_LOCK_SECONDS = 60;
    private const PLUGINS_SCREEN = 'plugins';
    private const WOOCOMMERCE_SETTINGS_SCREEN = 'woocommerce_page_wc-settings';
    /** Production endpoints of the one-click connect; development sites override them with filters (ConnectEndpoints). */
    private const DEFAULT_API_BASE_URL = 'https://api.stablevoy.com';
    private const DEFAULT_CONNECT_URL = 'https://stablevoy.com/app/connect/';
    /** The payment widget and the hosted payment page; development sites override them with filters. */
    private const DEFAULT_WIDGET_SCRIPT_URL = 'https://stablevoy.com/js/v1/stablevoy.js';
    private const DEFAULT_PAY_PAGE_URL = 'https://stablevoy.com/pay/?i=';
    /** The site the payment links are built on (CheckoutLink); a checkoutUrl of another site is refused. */
    private const DEFAULT_SITE_URL = 'https://stablevoy.com';

    private ?Gateway $gateway = null;
    private ?StablevoyClientFactory $clients = null;
    private ?StablevoyClientFactory $checkoutClients = null;
    private ?ConnectActions $connectActions = null;
    private ?PayoutWalletStore $wallets = null;
    private ?PayoutController $payoutController = null;
    /** Shared by the webhook handler and the order-cancelled listener of one request. */
    private readonly CancellationGuard $cancellations;
    private readonly Psr17Factory $psr17;

    public function __construct(
        private readonly string $pluginFile,
        private readonly CurrencyGuard $currency,
        private readonly MoneyConverter $money,
    ) {
        $this->psr17 = new Psr17Factory();
        $this->cancellations = new CancellationGuard();
    }

    public function boot(): void
    {
        add_action('before_woocommerce_init', function (): void {
            if (class_exists(FeaturesUtil::class)) {
                FeaturesUtil::declare_compatibility('custom_order_tables', $this->pluginFile, true);
                FeaturesUtil::declare_compatibility('cart_checkout_blocks', $this->pluginFile, true);
            }
        });
        add_action('plugins_loaded', [$this, 'onPluginsLoaded']);
    }

    public function onPluginsLoaded(): void
    {
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', function (): void {
                if (!$this->onAdminScreen(self::PLUGINS_SCREEN)) {
                    return;
                }
                echo '<div class="notice notice-error"><p>' . esc_html__('Stablevoy needs WooCommerce to be installed and active.', 'stablevoy-for-woocommerce') . '</p></div>';
            });
            return;
        }
        add_filter('woocommerce_payment_gateways', fn (array $gateways): array => [...$gateways, $this->gateway()]);
        add_action('woocommerce_blocks_payment_method_type_registration', function (PaymentMethodRegistry $registry): void {
            $registry->register(new BlocksPaymentMethod($this->pluginFile));
        });
        add_action('rest_api_init', function (): void {
            $this->webhookController()->register();
        });
        add_action('woocommerce_order_status_cancelled', [$this, 'onOrderCancelled'], 10, 2);
        $this->payPage()->register();
        add_action('admin_notices', [$this, 'configurationNotice']);
        add_action('admin_notices', [$this, 'alertsNotice']);
        add_action('admin_enqueue_scripts', [$this, 'adminAssets']);
        (new ConnectionAjax($this->connectionCheck(), fn () => $this->gateway()->settings(), fn () => $this->gateway()->currencyVerdict()))->register();
        $this->connectController()->register();
        $this->payoutController()->register();
        $this->registerInsight();
        $this->registerRefunds();
    }

    /** The refund box of each Stablevoy order and the CSV export of the settings page (spec SPEC-release-refunds-csv-integrations 3.3). */
    private function registerRefunds(): void
    {
        $settings = fn (): GatewaySettings => $this->gateway()->settings();
        (new RefundBox(new WcOrderRepository($this->money), $this->pluginFile, $this->version(), Gateway::ID))->register();
        (new RefundAjax(fn (): RefundService => new RefundService($this->clients(), $settings, new WcRefundOrders($this->money), new RefundView(), $this->money, Gateway::ID, new WcPluginLog())))->register();
        (new ExportForm(Gateway::ID))->register();
        (new ExportDownload(fn (): ExportService => new ExportService($this->clients(), $settings)))->register();
    }

    /** The payment page cards: the store funnel on the WordPress Dashboard and the steps of each Stablevoy order. */
    private function registerInsight(): void
    {
        $script = new InsightScript($this->pluginFile, $this->version());
        $settings = fn (): GatewaySettings => $this->gateway()->settings();
        (new FunnelWidget($settings, $script, admin_url('admin.php?page=wc-settings&tab=checkout&section=' . Gateway::ID), SettingsScreen::DASHBOARD_URL))->register();
        (new TrailBox(new WcOrderRepository($this->money), $script))->register();
        (new InsightAjax(fn (): CheckoutInsight => new CheckoutInsight(
            $this->clients(),
            $settings,
            new WcOrderRepository($this->money),
            new FunnelView(),
            new TrailView(static fn (\DateTimeImmutable $at): string => (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $at->getTimestamp())),
            new InsightErrors(),
            Gateway::ID,
        )))->register();
    }

    /** An unpaid Stablevoy order cancelled in the shop cancels its invoice (spec SPEC-widget D.1). */
    public function onOrderCancelled(int $orderId, mixed $wcOrder): void
    {
        if (!$wcOrder instanceof \WC_Order || $wcOrder->get_payment_method() !== Gateway::ID) {
            return;
        }
        $order = (new WcOrderRepository($this->money))->find($orderId);
        if ($order !== null) {
            (new InvoiceCanceller($this->clients(), fn () => $this->gateway()->settings(), $this->cancellations))->orderCancelled($order);
        }
    }

    private function payPage(): PayPage
    {
        return new PayPage(
            new WcOrderRepository($this->money),
            $this->pluginFile,
            $this->version(),
            (string) apply_filters('stablevoy_widget_script_url', self::DEFAULT_WIDGET_SCRIPT_URL),
            (string) apply_filters('stablevoy_pay_page_url', self::DEFAULT_PAY_PAGE_URL),
            fn (\WC_Order $order): string => $this->gateway()->get_return_url($order),
        );
    }

    /** A misconfigured gateway is hidden at checkout, so the admin must see why (no silent failure). */
    public function configurationNotice(): void
    {
        if (!$this->onAdminScreen(self::PLUGINS_SCREEN, self::WOOCOMMERCE_SETTINGS_SCREEN) || $this->gateway()->enabled !== 'yes') {
            return;
        }
        $problems = $this->gateway()->settings()->missing();
        $currency = $problems === [] ? $this->gateway()->currencyVerdict() : null;
        if ($currency !== null && !$currency->ok) {
            $problems[] = $currency->detail;
        }
        $terms = $problems === [] ? $this->gateway()->checkoutTerms() : null;
        if ($this->gateway()->limitsUnavailable()) {
            $problems[] = __('the Stablevoy API could not be reached for the invoice limits a moment ago (checked again in a minute)', 'stablevoy-for-woocommerce');
        }
        if ($terms !== null && $terms->blockedOnlyByEvmReview()) {
            $problems[] = __('your EVM payout address is not confirmed in the Stablevoy dashboard (or it changed since you confirmed it), so every invoice would be refused until you review it there', 'stablevoy-for-woocommerce');
        } elseif ($terms !== null && !$terms->canAcceptPayments()) {
            $problems[] = __('no payout address is set in the Stablevoy dashboard for any network of the store, so every invoice would be refused', 'stablevoy-for-woocommerce');
        }
        if ($problems !== []) {
            /* translators: %s: semicolon-separated list of problems */
            echo '<div class="notice notice-error"><p>' . esc_html(sprintf(__('Stablevoy is enabled but not offered at checkout: %s', 'stablevoy-for-woocommerce'), rtrim(implode('; ', $problems), '.') . '.')) . '</p></div>';
            return;
        }
        if ($currency?->currency?->ownRateDiverges === true) {
            printf(
                '<div class="notice notice-warning"><p>%s <a href="%s" target="_blank" rel="noreferrer">%s</a></p></div>',
                /* translators: %s: the store's currency code */
                esc_html(sprintf(__('Stablevoy: your own %s rate for this store is more than 10%% away from the market rate, and every invoice uses it. Check it in the Stablevoy dashboard.', 'stablevoy-for-woocommerce'), $currency->currency->code)),
                esc_url(SettingsScreen::DASHBOARD_URL),
                esc_html__('Open the Stablevoy dashboard', 'stablevoy-for-woocommerce'),
            );
        }
        if ($terms !== null && $terms->evmPayoutNeedsReview) {
            printf(
                '<div class="notice notice-warning"><p>%s <a href="%s" target="_blank" rel="noreferrer">%s</a></p></div>',
                /* translators: %s: comma-separated network keys */
                esc_html(sprintf(__('Stablevoy: your EVM payout address is not confirmed in the Stablevoy dashboard (or it changed since you confirmed it). Customers cannot pay with USDC or USDT on %s until you review it there. Your other networks are not affected.', 'stablevoy-for-woocommerce'), implode(', ', $terms->evmNetworksBlocked))),
                esc_url(SettingsScreen::DASHBOARD_URL),
                esc_html__('Open the Stablevoy dashboard', 'stablevoy-for-woocommerce'),
            );
        }
        if ($terms !== null && $terms->networksWithoutPayout !== []) {
            /* translators: %s: comma-separated network names */
            echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(__('Stablevoy: no payout address for %s, so buyers are not offered these networks. Set the address in the Stablevoy dashboard or turn the networks off for the store.', 'stablevoy-for-woocommerce'), implode(', ', $terms->networksWithoutPayout))) . '</p></div>';
        }
    }

    /**
     * Key leaks and the webhook endpoint state (spec SPEC-plugins-leaks-webhook-health 3.2, 3.3), on the plugin's screens,
     * for shop managers, also while the gateway is switched off (a revoked key is why it may have been switched off).
     */
    public function alertsNotice(): void
    {
        if (!$this->onAdminScreen(self::PLUGINS_SCREEN, self::WOOCOMMERCE_SETTINGS_SCREEN) || !current_user_can('manage_woocommerce')) {
            return;
        }
        $settings = $this->gateway()->settings();
        $terms = $settings->missing() === [] ? $this->gateway()->checkoutTerms() : null;
        $alerts = (new AdminAlerts(new WpOptionKeyLeakStore(), static fn (\DateTimeImmutable $at): string => (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $at->getTimestamp()), SettingsScreen::DASHBOARD_URL))->for($settings, $terms);
        $payout = $terms === null ? null : (new PayoutNotice($this->wallets(), new PayoutReview(), fn (PayoutAnchor $wallets): string => $this->payoutController()->url($wallets)))->for($terms);
        if ($payout !== null) {
            $alerts[] = $payout;
        }
        foreach ($alerts as $alert) {
            $class = $alert->level === 'error' ? 'notice-error' : 'notice-warning';
            if ($alert->linkUrl === null) {
                printf('<div class="notice %s"><p>%s</p></div>', esc_attr($class), esc_html($alert->text));
                continue;
            }
            printf('<div class="notice %s"><p>%s <a href="%s"%s>%s</a></p></div>', esc_attr($class), esc_html($alert->text), esc_url($alert->linkUrl), $alert->external ? ' target="_blank" rel="noreferrer"' : '', esc_html((string) $alert->linkText));
        }
    }

    /** Notices stay on the screens where the admin deals with the plugin, never on every admin page. */
    private function onAdminScreen(string ...$screenIds): bool
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        return $screen !== null && in_array($screen->id, $screenIds, true);
    }

    private function gateway(): Gateway
    {
        return $this->gateway ??= new Gateway(
            $this->clients(),
            $this->checkoutClients ??= $this->clientFactory(self::CHECKOUT_HTTP_TIMEOUT_SECONDS),
            new WcOrderRepository($this->money),
            $this->currency,
            $this->money,
            $this->connectionCheck(),
            new SettingsScreen(),
            new ConnectPanel(),
            $this->connectActions(),
            new PriceLine($this->money),
            new PayoutGuard($this->wallets(), new CheckoutLink((string) apply_filters('stablevoy_site_url', self::DEFAULT_SITE_URL)), new WpAdminMailer(new WcPluginLog()), $this->connectActions()->settingsUrl()),
            $this->wallets(),
        );
    }

    private function wallets(): PayoutWalletStore
    {
        return $this->wallets ??= new WpOptionPayoutWalletStore();
    }

    private function payoutController(): PayoutController
    {
        return $this->payoutController ??= new PayoutController($this->wallets(), new ConnectNotices(), $this->connectActions()->settingsUrl());
    }

    private function clients(): StablevoyClientFactory
    {
        return $this->clients ??= $this->clientFactory(self::HTTP_TIMEOUT_SECONDS);
    }

    /** No retries: a checkout page or a "Place order" click must not wait out back-offs; the buyer can simply try again. */
    private function clientFactory(int $timeoutSeconds): StablevoyClientFactory
    {
        return new StablevoyClientFactory($this->http($timeoutSeconds), $this->psr17, $this->psr17, 'stablevoy-woocommerce/' . $this->version(), RetryPolicy::none());
    }

    private function http(int $timeoutSeconds): WpHttpClient
    {
        return new WpHttpClient($this->psr17, $this->psr17, $timeoutSeconds);
    }

    private function connectionCheck(): ConnectionCheck
    {
        return new ConnectionCheck($this->clients());
    }

    /** The settings screen's copy and test buttons, loaded only on the Stablevoy section of WooCommerce settings. */
    public function adminAssets(string $hook): void
    {
        $section = isset($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check, nothing is changed
        if ($hook !== 'woocommerce_page_wc-settings' || $section !== Gateway::ID) {
            return;
        }
        $version = $this->version();
        wp_enqueue_script('stablevoy-admin', plugins_url('assets/admin.js', $this->pluginFile), [], $version, true);
        wp_enqueue_style('stablevoy-admin', plugins_url('assets/admin.css', $this->pluginFile), [], $version);
    }

    private function connectController(): ConnectController
    {
        $endpoints = new ConnectEndpoints(
            (string) apply_filters('stablevoy_api_base_url', self::DEFAULT_API_BASE_URL),
            (string) apply_filters('stablevoy_connect_url', self::DEFAULT_CONNECT_URL),
        );
        $sessions = new WpTransientConnectSessions();
        $options = new WcGatewayOptions(fn (): Gateway => $this->gateway());
        return new ConnectController(
            new ConnectStart($sessions, new Pkce(), $endpoints->connectPageUrl, $this->version()),
            new ConnectCallback($sessions, $this->clients(), $options, $this->wallets()),
            new Disconnect($this->clients(), $options),
            $options,
            new ConnectNotices(),
            $endpoints,
            $this->connectActions(),
            fn () => $this->gateway()->settings(),
        );
    }

    private function connectActions(): ConnectActions
    {
        return $this->connectActions ??= new ConnectActions();
    }

    private function version(): string
    {
        return (string) (get_file_data($this->pluginFile, ['Version' => 'Version'])['Version'] ?? '');
    }

    private function webhookController(): WebhookController
    {
        $secret = $this->gateway()->settings()->webhookSecret;
        return new WebhookController(
            $secret === '' ? null : new Verifier($secret, self::WEBHOOK_TOLERANCE_SECONDS),
            new OrderPaymentService(new WcOrderRepository($this->money), new WpOptionOrderLock(self::ORDER_LOCK_SECONDS), $this->cancellations),
            new CheckoutTermsCache(),
            new KeyLeakHandler(new WpOptionKeyLeakStore(), fn (): GatewaySettings => $this->gateway()->settings(), new WcPluginLog()),
            new SubscriptionEventFilter(),
            new RefundEventHandler($this->clients(), fn (): GatewaySettings => $this->gateway()->settings(), new WcRefundOrders($this->money), new WpOptionOrderLock(self::ORDER_LOCK_SECONDS), new WcPluginLog(), SettingsScreen::DASHBOARD_URL),
        );
    }
}
