<?php

namespace Tpay\OpenApi\Model\Fields\CardPaymentData;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @deprecated Unused field class; CardPaymentData uses Tpay\OpenApi\Model\Fields\CardPaymentData\Token instead.
 *
 * @method string getValue()
 *
 * @psalm-api
 */
class CardToken extends Field
{
    protected $name = __CLASS__;
    protected $type = self::STRING;
}
