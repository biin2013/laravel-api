<?php

namespace Biin2013\LaravelApi\Tests\Fixtures\Acme\Order\Enums;

use Biin2013\LaravelApi\Support\AbstractEnum;

final class OrderTypeEnum extends AbstractEnum
{
    final public const NORMAL = 1;
    final public const PRESALE = 2;
}
