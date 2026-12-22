<?php

namespace Tpay\OpenApi\Model\Fields\Recurring\Schedule;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method float|int getValue()
 */
class Amount extends Field
{
    protected $name = __CLASS__;
    protected $type = self::NUMBER;
    protected $minimum = 0.01;
}
