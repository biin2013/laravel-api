<?php

namespace Biin2013\LaravelApi\Tests\Fixtures\Acme\Order\Enums;

use Biin2013\LaravelApi\Support\AbstractEnum;

final class OrderStatusEnum extends AbstractEnum
{
    final public const PENDING = 1;
    final public const PAID = 2;
    final public const SHIPPED = 3;
}
