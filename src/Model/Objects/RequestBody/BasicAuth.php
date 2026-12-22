<?php

namespace Tpay\OpenApi\Model\Objects\RequestBody;

use Tpay\OpenApi\Model\Fields\ApiCredentials\GrantType;
use Tpay\OpenApi\Model\Objects\Objects;

/**
 * @deprecated Unused request model; OAuth2 authentication uses Tpay\OpenApi\Model\Objects\RequestBody\Auth.
 *
 * @psalm-api
 */
class BasicAuth extends Objects
{
    const OBJECT_FIELDS = [
        'grant_type' => GrantType::class,
    ];

    /** @var GrantType */
    public $grant_type;
}
