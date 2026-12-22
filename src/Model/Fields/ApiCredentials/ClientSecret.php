<?php

namespace Tpay\OpenApi\Model\Fields\ApiCredentials;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method string getValue()
 */
class ClientSecret extends Field
{
    protected $name = 'client_secret';
    protected $type = self::STRING;
}
