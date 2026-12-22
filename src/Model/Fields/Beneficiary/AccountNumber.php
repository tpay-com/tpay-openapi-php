<?php

namespace Tpay\OpenApi\Model\Fields\Beneficiary;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method string getValue()
 *
 * @psalm-api
 */
class AccountNumber extends Field
{
    protected $name = __CLASS__;
    protected $type = self::STRING;
    protected $maxLength = 26;
    protected $minLength = 26;
    protected $pattern = '^[0-9]{26}$';
}
