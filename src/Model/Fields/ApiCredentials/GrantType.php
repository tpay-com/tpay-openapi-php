<?php

namespace Tpay\OpenApi\Model\Fields\ApiCredentials;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @deprecated Unused field class; OAuth2 authentication uses Tpay\OpenApi\Model\Objects\RequestBody\Auth.
 *
 * @method string getValue()
 */
class GrantType extends Field
{
    protected $name = 'grant_type';
    protected $type = self::STRING;
    protected $enum = [
        'client_credentials',
    ];
}
