<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Support;

/** The plugin's log (WooCommerce > Status > Logs, source stablevoy). */
interface PluginLog
{
    public function warning(string $message): void;
}
