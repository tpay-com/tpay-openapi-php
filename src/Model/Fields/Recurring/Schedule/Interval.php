<?php

namespace Tpay\OpenApi\Model\Fields\Recurring\Schedule;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method int getValue()
 */
class Interval extends Field
{
    protected $name = __CLASS__;
    protected $type = self::INT;
    protected $minimum = 1;
}
