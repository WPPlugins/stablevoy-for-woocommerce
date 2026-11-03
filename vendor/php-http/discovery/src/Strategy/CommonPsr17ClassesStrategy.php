<?php

namespace StablevoyWooVendor\Http\Discovery\Strategy;

use StablevoyWooVendor\Psr\Http\Message\RequestFactoryInterface;
use StablevoyWooVendor\Psr\Http\Message\ResponseFactoryInterface;
use StablevoyWooVendor\Psr\Http\Message\ServerRequestFactoryInterface;
use StablevoyWooVendor\Psr\Http\Message\StreamFactoryInterface;
use StablevoyWooVendor\Psr\Http\Message\UploadedFileFactoryInterface;
use StablevoyWooVendor\Psr\Http\Message\UriFactoryInterface;
/**
 * @internal
 *
 * @author Tobias Nyholm <tobias.nyholm@gmail.com>
 *
 * Don't miss updating src/Composer/Plugin.php when adding a new supported class.
 */
final class CommonPsr17ClassesStrategy implements DiscoveryStrategy
{
    /**
     * @var array
     */
    private static $classes = [RequestFactoryInterface::class => ['StablevoyWooVendor\Phalcon\Http\Message\RequestFactory', 'StablevoyWooVendor\Nyholm\Psr7\Factory\Psr17Factory', 'StablevoyWooVendor\GuzzleHttp\Psr7\HttpFactory', 'StablevoyWooVendor\Http\Factory\Diactoros\RequestFactory', 'StablevoyWooVendor\Http\Factory\Guzzle\RequestFactory', 'StablevoyWooVendor\Http\Factory\Slim\RequestFactory', 'StablevoyWooVendor\Laminas\Diactoros\RequestFactory', 'StablevoyWooVendor\Slim\Psr7\Factory\RequestFactory', 'StablevoyWooVendor\HttpSoft\Message\RequestFactory'], ResponseFactoryInterface::class => ['StablevoyWooVendor\Phalcon\Http\Message\ResponseFactory', 'StablevoyWooVendor\Nyholm\Psr7\Factory\Psr17Factory', 'StablevoyWooVendor\GuzzleHttp\Psr7\HttpFactory', 'StablevoyWooVendor\Http\Factory\Diactoros\ResponseFactory', 'StablevoyWooVendor\Http\Factory\Guzzle\ResponseFactory', 'StablevoyWooVendor\Http\Factory\Slim\ResponseFactory', 'StablevoyWooVendor\Laminas\Diactoros\ResponseFactory', 'StablevoyWooVendor\Slim\Psr7\Factory\ResponseFactory', 'StablevoyWooVendor\HttpSoft\Message\ResponseFactory'], ServerRequestFactoryInterface::class => ['StablevoyWooVendor\Phalcon\Http\Message\ServerRequestFactory', 'StablevoyWooVendor\Nyholm\Psr7\Factory\Psr17Factory', 'StablevoyWooVendor\GuzzleHttp\Psr7\HttpFactory', 'StablevoyWooVendor\Http\Factory\Diactoros\ServerRequestFactory', 'StablevoyWooVendor\Http\Factory\Guzzle\ServerRequestFactory', 'StablevoyWooVendor\Http\Factory\Slim\ServerRequestFactory', 'StablevoyWooVendor\Laminas\Diactoros\ServerRequestFactory', 'StablevoyWooVendor\Slim\Psr7\Factory\ServerRequestFactory', 'StablevoyWooVendor\HttpSoft\Message\ServerRequestFactory'], StreamFactoryInterface::class => ['StablevoyWooVendor\Phalcon\Http\Message\StreamFactory', 'StablevoyWooVendor\Nyholm\Psr7\Factory\Psr17Factory', 'StablevoyWooVendor\GuzzleHttp\Psr7\HttpFactory', 'StablevoyWooVendor\Http\Factory\Diactoros\StreamFactory', 'StablevoyWooVendor\Http\Factory\Guzzle\StreamFactory', 'StablevoyWooVendor\Http\Factory\Slim\StreamFactory', 'StablevoyWooVendor\Laminas\Diactoros\StreamFactory', 'StablevoyWooVendor\Slim\Psr7\Factory\StreamFactory', 'StablevoyWooVendor\HttpSoft\Message\StreamFactory'], UploadedFileFactoryInterface::class => ['StablevoyWooVendor\Phalcon\Http\Message\UploadedFileFactory', 'StablevoyWooVendor\Nyholm\Psr7\Factory\Psr17Factory', 'StablevoyWooVendor\GuzzleHttp\Psr7\HttpFactory', 'StablevoyWooVendor\Http\Factory\Diactoros\UploadedFileFactory', 'StablevoyWooVendor\Http\Factory\Guzzle\UploadedFileFactory', 'StablevoyWooVendor\Http\Factory\Slim\UploadedFileFactory', 'StablevoyWooVendor\Laminas\Diactoros\UploadedFileFactory', 'StablevoyWooVendor\Slim\Psr7\Factory\UploadedFileFactory', 'StablevoyWooVendor\HttpSoft\Message\UploadedFileFactory'], UriFactoryInterface::class => ['StablevoyWooVendor\Phalcon\Http\Message\UriFactory', 'StablevoyWooVendor\Nyholm\Psr7\Factory\Psr17Factory', 'StablevoyWooVendor\GuzzleHttp\Psr7\HttpFactory', 'StablevoyWooVendor\Http\Factory\Diactoros\UriFactory', 'StablevoyWooVendor\Http\Factory\Guzzle\UriFactory', 'StablevoyWooVendor\Http\Factory\Slim\UriFactory', 'StablevoyWooVendor\Laminas\Diactoros\UriFactory', 'StablevoyWooVendor\Slim\Psr7\Factory\UriFactory', 'StablevoyWooVendor\HttpSoft\Message\UriFactory']];
    public static function getCandidates($type)
    {
        $candidates = [];
        if (isset(self::$classes[$type])) {
            foreach (self::$classes[$type] as $class) {
                $candidates[] = ['class' => $class, 'condition' => [$class]];
            }
        }
        return $candidates;
    }
}
