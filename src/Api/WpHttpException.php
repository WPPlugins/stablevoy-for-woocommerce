<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use StablevoyWooVendor\Psr\Http\Client\ClientExceptionInterface;

/** The WordPress HTTP API could not complete a request (no connection, timeout, TLS failure). */
final class WpHttpException extends \RuntimeException implements ClientExceptionInterface
{
}
