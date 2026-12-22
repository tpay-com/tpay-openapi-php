<?php

namespace Tpay\OpenApi\Model\Fields\Notification;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @deprecated Unused legacy class with a typo in its name; use Tpay\OpenApi\Model\Fields\Notification\Tokenization\CardTail instead.
 *
 * @method string getValue()
 *
 * @psalm-api
 */
class CardTrail extends Field
{
    protected $name = 'tokenPaymentData_cardTail';
    protected $type = self::STRING;
}
