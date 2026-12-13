<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Refund;

use StablevoyWooVendor\Stablevoy\Model\Refund;
use StablevoyWooVendor\Stablevoy\Model\RefundStatus;

/** The rows of the refund box: plain strings and flags only, the script writes them as text. */
final class RefundView
{
    /**
     * @param list<RefundRecord> $records the refunds created from this shop
     * @param array<string, Refund> $live the same refunds as the API sees them now, by id
     * @return list<array{id: string, amount: string, reason: string, status: string, canLink: bool, canCancel: bool}>
     */
    public function rows(array $records, array $live, string $currency): array
    {
        $rows = [];
        foreach (array_reverse($records) as $record) {
            $status = isset($live[$record->refundId]) ? $live[$record->refundId]->status : null;
            $rows[] = [
                'id' => $record->refundId,
                'amount' => $record->amount . ' ' . $currency,
                'reason' => $record->reason,
                'status' => $this->label($status, $record->state),
                'canLink' => $status === RefundStatus::AWAITING_ADDRESS,
                'canCancel' => $status === RefundStatus::AWAITING_ADDRESS || $status === RefundStatus::AWAITING_TRANSFER,
            ];
        }
        return $rows;
    }

    private function label(?string $status, string $state): string
    {
        return match ($status) {
            RefundStatus::AWAITING_ADDRESS => __('Waiting for the customer\'s address', 'stablevoy-for-woocommerce'),
            RefundStatus::AWAITING_TRANSFER => __('Address given: send the refund from your payout wallet in the Stablevoy dashboard', 'stablevoy-for-woocommerce'),
            RefundStatus::CONFIRMING => __('Transfer seen, waiting for confirmations', 'stablevoy-for-woocommerce'),
            RefundStatus::COMPLETED => $state === RefundRecord::NOT_RECORDED
                ? __('Completed, not recorded in the shop (see the order notes)', 'stablevoy-for-woocommerce')
                : __('Completed', 'stablevoy-for-woocommerce'),
            RefundStatus::CANCELLED => __('Cancelled', 'stablevoy-for-woocommerce'),
            /* translators: %s: refund status code from the Stablevoy API */
            default => $status === null ? __('Not found in Stablevoy', 'stablevoy-for-woocommerce') : sprintf(__('Status: %s', 'stablevoy-for-woocommerce'), $status),
        };
    }
}
