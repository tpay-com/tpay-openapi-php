<?php

namespace Tpay\OpenApi\Model\Fields\Beneficiary;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method string getValue()
 *
 * @psalm-api
 */
class Swift extends Field
{
    protected $name = __CLASS__;
    protected $type = self::STRING;
}
