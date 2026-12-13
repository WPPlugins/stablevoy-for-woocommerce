<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Export;

/** One CSV download asked on the settings page: which file and which UTC days, both included. */
final class ExportRequest
{
    public const TRANSACTIONS = 'transactions';
    public const INVOICES = 'invoices';
    /** The longest period the API exports at once. */
    private const MAX_DAYS = 366;

    private function __construct(
        public readonly string $kind,
        public readonly string $from,
        public readonly string $to,
    ) {
    }

    /**
     * @return self|string the request, or why it is refused
     */
    public static function parse(string $kind, string $from, string $to): self|string
    {
        if ($kind !== self::TRANSACTIONS && $kind !== self::INVOICES) {
            return __('Unknown export.', 'stablevoy-for-woocommerce');
        }
        $start = self::day($from);
        $end = self::day($to);
        if ($start === null || $end === null) {
            return __('Choose both days of the period.', 'stablevoy-for-woocommerce');
        }
        if ($end < $start) {
            return __('The last day is before the first day.', 'stablevoy-for-woocommerce');
        }
        if ($start->diff($end)->days >= self::MAX_DAYS) {
            /* translators: %d: the longest period, in days */
            return sprintf(__('One export covers at most %d days.', 'stablevoy-for-woocommerce'), self::MAX_DAYS);
        }
        return new self($kind, $from, $to);
    }

    public function filename(): string
    {
        return sprintf('stablevoy-%s-%s-to-%s.csv', $this->kind, $this->from, $this->to);
    }

    private static function day(string $value): ?\DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
    }
}
