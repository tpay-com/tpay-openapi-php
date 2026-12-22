<?php

namespace Tpay\OpenApi\Model\Fields\Payer;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method string getValue()
 */
class UserAgent extends Field
{
    protected $name = __CLASS__;
    protected $type = self::STRING;
    protected $minLength = 0;
    protected $maxLength = 255;
}
