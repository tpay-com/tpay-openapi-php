<?php

namespace Tpay\OpenApi\Model\Fields\Token;

use Tpay\OpenApi\Model\Fields\Field;

/**
 * @method string getValue()
 */
class TokenType extends Field
{
    protected $name = 'token_type';
    protected $type = self::STRING;
    // Not checked against "Bearer": the value is not used by the library and RFC 6749 compares it case-insensitively.
}
