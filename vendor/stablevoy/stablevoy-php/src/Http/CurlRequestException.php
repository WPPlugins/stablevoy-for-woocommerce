<?php

declare (strict_types=1);
namespace StablevoyWooVendor\Stablevoy\Http;

use StablevoyWooVendor\Psr\Http\Client\RequestExceptionInterface;
use StablevoyWooVendor\Psr\Http\Message\RequestInterface;
/** A request that cannot be sent at all, such as one without a URL or a method. */
final class CurlRequestException extends \InvalidArgumentException implements RequestExceptionInterface
{
    public function __construct(string $message, private readonly RequestInterface $request)
    {
        parent::__construct($message);
    }
    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
