<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Support;

final class WcPluginLog implements PluginLog
{
    public function warning(string $message): void
    {
        wc_get_logger()->warning($message, ['source' => 'stablevoy']);
    }
}
