<?php

namespace Tpay\OpenApi\Model\Fields\Recurring\Schedule;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method int getValue()
 */
class AnchorDay extends Field
{
    protected $name = __CLASS__;
    protected $type = self::INT;
    protected $minimum = 1;
    protected $maximum = 31;
}
