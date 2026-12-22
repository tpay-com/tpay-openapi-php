<?php

namespace Tpay\OpenApi\Model\Fields\Recurring\Schedule;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method string getValue()
 */
class Currency extends Field
{
    protected $name = __CLASS__;
    protected $type = self::STRING;
    protected $enum = ['PLN'];
}
