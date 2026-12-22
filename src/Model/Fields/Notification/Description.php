<?php

namespace Tpay\OpenApi\Model\Fields\Notification;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method string getValue()
 */
class Description extends Field
{
    protected $name = 'tr_desc';
    protected $type = self::STRING;
}
