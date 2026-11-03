<?php

namespace StablevoyWooVendor\Http\Discovery\Strategy;

use StablevoyWooVendor\Http\Client\HttpAsyncClient;
use StablevoyWooVendor\Http\Client\HttpClient;
use StablevoyWooVendor\Http\Mock\Client as Mock;
/**
 * Find the Mock client.
 *
 * @author Sam Rapaport <me@samrapdev.com>
 */
final class MockClientStrategy implements DiscoveryStrategy
{
    public static function getCandidates($type)
    {
        if (is_a(HttpClient::class, $type, \true) || is_a(HttpAsyncClient::class, $type, \true)) {
            return [['class' => Mock::class, 'condition' => Mock::class]];
        }
        return [];
    }
}
