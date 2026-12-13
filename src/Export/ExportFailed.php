<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Export;

/** An export that could not be made; the message is shown to the shop manager as it is. */
final class ExportFailed extends \RuntimeException
{
}
