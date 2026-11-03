<?php

declare (strict_types=1);
namespace StablevoyWooVendor\Stablevoy\Resource;

use StablevoyWooVendor\Stablevoy\Exception\UnexpectedResponseException;
use StablevoyWooVendor\Stablevoy\Http\Transport;
use StablevoyWooVendor\Stablevoy\Model\Fields;
use StablevoyWooVendor\Stablevoy\Model\Limits;
use StablevoyWooVendor\Stablevoy\Model\Network;
use StablevoyWooVendor\Stablevoy\Model\Pricing;
/** Public facts about the platform: invoice limits, the price list and the supported networks. */
final class Platform
{
    public function __construct(private readonly Transport $transport)
    {
    }
    public function limits(): Limits
    {
        return Limits::fromFields(Fields::of($this->transport->get('/v1/limits'), 'limits'));
    }
    public function pricing(): Pricing
    {
        return Pricing::fromFields(Fields::of($this->transport->get('/v1/pricing'), 'pricing'));
    }
    /**
     * @return list<Network>
     */
    public function networks(): array
    {
        $data = $this->transport->get('/v1/networks');
        if (!array_is_list($data)) {
            throw new UnexpectedResponseException('networks is not a list');
        }
        return array_map(static fn(mixed $item, int $i): Network => Network::fromFields(Fields::of($item, "networks[{$i}]")), $data, array_keys($data));
    }
}
