<?php

declare(strict_types=1);

namespace Stablevoy\WooCommerce\Insight;

use StablevoyWooVendor\Stablevoy\Exception\ApiException;
use StablevoyWooVendor\Stablevoy\Exception\AuthenticationException;
use StablevoyWooVendor\Stablevoy\Exception\NotFoundException;
use StablevoyWooVendor\Stablevoy\Exception\RateLimitedException;
use StablevoyWooVendor\Stablevoy\Exception\StablevoyException;
use StablevoyWooVendor\Stablevoy\Exception\TransportException;

/** Turns an SDK failure into what the payment page cards say, by the exception type and status, never by its text. */
final class InsightErrors
{
    public function explain(StablevoyException $e): InsightAnswer
    {
        return match (true) {
            $e instanceof RateLimitedException => InsightAnswer::failed(
                $e->retryAfterSeconds === null
                    ? __('Stablevoy got too many requests for this store, try again in a minute.', 'stablevoy-for-woocommerce')
                    /* translators: %d: seconds to wait */
                    : sprintf(__('Stablevoy got too many requests for this store, try again in %d seconds.', 'stablevoy-for-woocommerce'), $e->retryAfterSeconds),
                429,
            ),
            /* translators: %s: error message from the API */
            $e instanceof AuthenticationException => InsightAnswer::failed(sprintf(__('Stablevoy refused the API key (%s). Connect again or paste a new key in the Stablevoy settings.', 'stablevoy-for-woocommerce'), $e->detail), 502),
            /* translators: %s: error message from the API */
            $e instanceof NotFoundException => InsightAnswer::failed(sprintf(__('Stablevoy does not know this invoice for the connected store (%s). The order may have been paid while another store was connected.', 'stablevoy-for-woocommerce'), $e->detail), 404),
            /* translators: %s: error message from the API */
            $e instanceof ApiException => InsightAnswer::failed(sprintf(__('Stablevoy answered with an error: %s', 'stablevoy-for-woocommerce'), $e->getMessage()), 502),
            /* translators: %s: the network error */
            $e instanceof TransportException => InsightAnswer::failed(sprintf(__('Could not reach Stablevoy: %s', 'stablevoy-for-woocommerce'), $e->getMessage()), 502),
            /* translators: %s: what could not be read */
            default => InsightAnswer::failed(sprintf(__('Stablevoy sent an answer the plugin cannot read: %s', 'stablevoy-for-woocommerce'), $e->getMessage()), 502),
        };
    }
}
