<?php

namespace Tpay\OpenApi\Model\Fields\Recursive;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method int getValue()
 */
class Quantity extends Field
{
    protected $name = __CLASS__;
    protected $type = self::INT;
}
