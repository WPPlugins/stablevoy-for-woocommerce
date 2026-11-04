<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Api;

use StablevoyWooVendor\Stablevoy\Exception\ApiException as SdkApiException;
use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use StablevoyWooVendor\Stablevoy\Exception\TransportException;

/** The error code and HTTP status of an SDK failure, for order notes and the settings screen. */
final class ApiFailure
{
    /** The API problem code, "network_error" when the API was not reached, "unexpected_response" for an unreadable answer. */
    public static function code(StablevoyException $e): string
    {
        return match (true) {
            $e instanceof SdkApiException => $e->errorCode,
            $e instanceof TransportException => 'network_error',
            default => 'unexpected_response',
        };
    }

    /** The API's readable detail without the status and code the SDK adds to the message, for texts that show the code themselves. */
    public static function detail(StablevoyException $e): string
    {
        return $e instanceof SdkApiException ? $e->detail : $e->getMessage();
    }

    /** 0 when there was no HTTP answer to read. */
    public static function status(StablevoyException $e): int
    {
        return $e instanceof SdkApiException ? $e->status : 0;
    }
}
