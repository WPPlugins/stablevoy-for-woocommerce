<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

/**
 * The admin-ajax endpoints of the refund box. Each checks the capability and the box's nonce first, then its inputs;
 * the answer carries plain strings only, the script writes them as text.
 */
final class RefundAjax
{
    public const NONCE = 'stablevoy_refund';
    /** Who may refund an order: those who may edit orders, as for the shop's own refunds. */
    public const CAPABILITY = 'edit_shop_orders';
    private const OVERVIEW = 'stablevoy_refunds';
    private const CREATE = 'stablevoy_refund_create';
    private const LINK = 'stablevoy_refund_link';
    private const CANCEL = 'stablevoy_refund_cancel';
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** @param \Closure(): RefundService $refunds built only when the box asks */
    public function __construct(private readonly \Closure $refunds)
    {
    }

    /** @return array<string, string> the ajax action of each operation, for the box's data attributes */
    public static function actions(): array
    {
        return ['overview' => self::OVERVIEW, 'create' => self::CREATE, 'link' => self::LINK, 'cancel' => self::CANCEL];
    }

    public function register(): void
    {
        add_action('wp_ajax_' . self::OVERVIEW, [$this, 'overview']);
        add_action('wp_ajax_' . self::CREATE, [$this, 'create']);
        add_action('wp_ajax_' . self::LINK, [$this, 'link']);
        add_action('wp_ajax_' . self::CANCEL, [$this, 'cancel']);
    }

    public function overview(): void
    {
        $orderId = $this->allowedOrder();
        if ($orderId !== null) {
            $this->send(($this->refunds)()->overview($orderId));
        }
    }

    public function create(): void
    {
        $orderId = $this->allowedOrder();
        if ($orderId === null) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in allowedOrder()
        $amount = isset($_POST['amount']) ? sanitize_text_field(wp_unslash($_POST['amount'])) : '';
        $reason = isset($_POST['reason']) ? sanitize_text_field(wp_unslash($_POST['reason'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $this->send(($this->refunds)()->create($orderId, $amount, $reason));
    }

    public function link(): void
    {
        $orderId = $this->allowedOrder();
        $refundId = $orderId === null ? null : $this->refundId();
        if ($orderId !== null && $refundId !== null) {
            $this->send(($this->refunds)()->newLink($orderId, $refundId));
        }
    }

    public function cancel(): void
    {
        $orderId = $this->allowedOrder();
        $refundId = $orderId === null ? null : $this->refundId();
        if ($orderId !== null && $refundId !== null) {
            $this->send(($this->refunds)()->cancel($orderId, $refundId));
        }
    }

    /** The order id of an allowed request; anything else is answered here and gives null. */
    private function allowedOrder(): ?int
    {
        if (!current_user_can(self::CAPABILITY) || !check_ajax_referer(self::NONCE, 'nonce', false)) {
            $this->send(RefundAnswer::failed(__('Not allowed.', 'stablevoy-for-woocommerce'), 403));
            return null;
        }
        $raw = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : '';
        if (!ctype_digit($raw) || (int) $raw < 1) {
            $this->send(RefundAnswer::failed(__('Unknown order.', 'stablevoy-for-woocommerce'), 400));
            return null;
        }
        return (int) $raw;
    }

    private function refundId(): ?string
    {
        $raw = isset($_POST['refund']) ? sanitize_text_field(wp_unslash($_POST['refund'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in allowedOrder()
        if (preg_match(self::UUID, $raw) !== 1) {
            $this->send(RefundAnswer::failed(__('Unknown refund.', 'stablevoy-for-woocommerce'), 400));
            return null;
        }
        return $raw;
    }

    private function send(RefundAnswer $answer): void
    {
        if ($answer->isOk()) {
            wp_send_json_success($answer->data);
            return;
        }
        wp_send_json_error(['message' => $answer->message], $answer->status);
    }
}
