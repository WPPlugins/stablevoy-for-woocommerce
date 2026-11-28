<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Payout;

use StablevoyWooVendor\Stablevoy\Checkout\PayoutAnchor;

/** The confirmed payout wallets in one WordPress option, removed by uninstall.php. */
final class WpOptionPayoutWalletStore implements PayoutWalletStore
{
    public const OPTION = 'stablevoy_payout_wallets';

    public function confirmed(): ?PayoutAnchor
    {
        $row = $this->row();
        $evm = isset($row['evm']) && is_string($row['evm']) ? $row['evm'] : null;
        $tron = isset($row['tron']) && is_string($row['tron']) ? $row['tron'] : null;
        // A value that is no wallet any more (edited by hand) stops here loudly instead of leaving links unanchored.
        return $evm === null && $tron === null ? null : new PayoutAnchor($evm, $tron);
    }

    public function confirm(PayoutAnchor $wallets): void
    {
        update_option(self::OPTION, ['evm' => $wallets->evm, 'tron' => $wallets->tron, 'confirmedAt' => time(), 'notified' => null], false);
    }

    public function wasNotified(string $change): bool
    {
        return ($this->row()['notified'] ?? null) === $change;
    }

    public function rememberNotified(string $change): void
    {
        update_option(self::OPTION, ['notified' => $change] + $this->row(), false);
    }

    /** @return array<mixed> */
    private function row(): array
    {
        $value = get_option(self::OPTION, []);
        return is_array($value) ? $value : [];
    }
}
