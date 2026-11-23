<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

use StablevoyWooVendor\Stablevoy\Model\CheckoutFunnel;
use StablevoyWooVendor\Stablevoy\Model\CheckoutStep;
use StablevoyWooVendor\Stablevoy\Model\CheckoutSurface;

/**
 * What the payment page card shows for a funnel: the same rows, shares and "biggest drop" sentence as the card in the
 * Stablevoy dashboard (spec SPEC-checkout-analytics 3.5 and 11.2).
 */
final class FunnelView
{
    /**
     * The rows, the drop sentence and the note; a failed answer when the funnel lacks a count the card needs, which is
     * shown as an error and never as 0.
     */
    public function card(CheckoutFunnel $f): InsightAnswer
    {
        $sideSteps = self::sideSteps();
        $missing = self::missing($f, array_keys($sideSteps));
        if ($missing !== null) {
            return InsightAnswer::failed(
                /* translators: %s: the missing field, such as steps.opened */
                sprintf(__('Stablevoy sent a payment page funnel without %s. Update the plugin, or tell Stablevoy support if it is the latest version.', 'stablevoy-for-woocommerce'), $missing),
                502,
            );
        }
        $opened = $f->steps[CheckoutStep::OPENED];
        $rows = [
            $this->row($f, __('Invoices created', 'stablevoy-for-woocommerce'), $f->invoices, false),
            /* translators: 1: invoices opened on the Stablevoy payment page, 2: invoices opened in the payment widget */
            $this->row($f, sprintf(__('Opened the payment page (%1$d on the page, %2$d in the widget)', 'stablevoy-for-woocommerce'), $f->openedOn[CheckoutSurface::PAGE], $f->openedOn[CheckoutSurface::WIDGET]), $opened, false),
        ];
        foreach ($sideSteps as $step => $label) {
            $rows[] = $this->row($f, $label, $f->steps[$step], true);
        }
        // A step the API added after this release: listed by its name, so nothing it counts is hidden.
        foreach ($f->steps as $step => $count) {
            if ($step !== CheckoutStep::OPENED && !array_key_exists($step, $sideSteps)) {
                $rows[] = $this->row($f, $step, $count, true);
            }
        }
        $rows[] = $this->row($f, __('Payment seen on chain', 'stablevoy-for-woocommerce'), $f->detected, false);
        $rows[] = $this->row($f, __('Paid', 'stablevoy-for-woocommerce'), $f->paid, false);
        return InsightAnswer::ok([
            'rows' => $rows,
            'drop' => self::biggestDrop($f->invoices, $opened, $f->detected, $f->paid),
            'note' => sprintf(
                /* translators: 1: first day counted, 2: last day counted, both YYYY-MM-DD */
                __('Counted on the payment page for the invoices created from %1$s to %2$s. A buyer who pays from another device or closes the page early may skip steps, and your own test visits count too.', 'stablevoy-for-woocommerce'),
                $f->createdFrom,
                $f->createdTo,
            ),
        ]);
    }

    /**
     * The first count the card needs that the funnel lacks, as "steps.opened", or null when all are there.
     *
     * @param list<string> $sideSteps
     */
    private static function missing(CheckoutFunnel $f, array $sideSteps): ?string
    {
        foreach ([CheckoutStep::OPENED, ...$sideSteps] as $step) {
            if (!array_key_exists($step, $f->steps)) {
                return 'steps.' . $step;
            }
        }
        foreach ([CheckoutSurface::PAGE, CheckoutSurface::WIDGET] as $surface) {
            if (!array_key_exists($surface, $f->openedOn)) {
                return 'openedOn.' . $surface;
            }
        }
        return null;
    }

    /** @return array<string, string> the side steps of the page, shown indented under "Opened the payment page", in this order */
    private static function sideSteps(): array
    {
        return [
            CheckoutStep::OPTION_CHANGED => __('Changed the network or token', 'stablevoy-for-woocommerce'),
            CheckoutStep::DETAILS_COPIED => __('Copied the amount or address', 'stablevoy-for-woocommerce'),
            CheckoutStep::WALLET_STARTED => __('Started paying from a wallet', 'stablevoy-for-woocommerce'),
            CheckoutStep::WALLET_REJECTED => __('Cancelled in the wallet', 'stablevoy-for-woocommerce'),
            CheckoutStep::WALLET_FAILED => __('Wallet error', 'stablevoy-for-woocommerce'),
            CheckoutStep::TX_SENT => __('Sent the payment from a wallet', 'stablevoy-for-woocommerce'),
        ];
    }

    /** @return array{label: string, count: int, share: string, detail: bool} */
    private function row(CheckoutFunnel $f, string $label, int $count, bool $detail): array
    {
        $share = $f->invoices === 0 ? '' : (int) round($count / $f->invoices * 100) . '%';
        return ['label' => $label, 'count' => $count, 'share' => $share, 'detail' => $detail];
    }

    /**
     * Where most buyers stop along the main path created, opened, payment seen, paid; null when nothing was created or
     * nobody was lost. Side steps are not compared: a buyer may copy the address and never use a wallet.
     */
    private static function biggestDrop(int $created, int $opened, int $detected, int $paid): ?string
    {
        if ($created === 0) {
            return null;
        }
        $stages = [
            [$created, __('Most buyers left before opening the payment page.', 'stablevoy-for-woocommerce')],
            [$opened, __('Most buyers left after opening the payment page, before any payment was seen.', 'stablevoy-for-woocommerce')],
            [$detected, __('Most of the payments seen did not complete the invoice (short, late or held).', 'stablevoy-for-woocommerce')],
            [$paid, ''],
        ];
        $worst = null;
        $text = null;
        for ($i = 0; $i < count($stages) - 1; $i++) {
            $lost = $stages[$i][0] - $stages[$i + 1][0];
            if ($lost > 0 && ($worst === null || $lost > $worst)) {
                $worst = $lost;
                $text = $stages[$i][1];
            }
        }
        return $text;
    }
}
