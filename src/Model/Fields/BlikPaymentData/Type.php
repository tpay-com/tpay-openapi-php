<?php

namespace Tpay\OpenApi\Model\Fields\BlikPaymentData;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method int getValue()
 */
class Type extends Field
{
    protected $name = __CLASS__;
    protected $type = self::INT;
    protected $enum = [0, 1, 2];
}
