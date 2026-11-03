<?php

declare (strict_types=1);
namespace StablevoyWooVendor\Stablevoy\Time;

final class SystemClock implements Clock
{
    public function now(): int
    {
        return time();
    }
}
