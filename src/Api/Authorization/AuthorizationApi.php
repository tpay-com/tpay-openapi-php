<?php

namespace Tpay\OpenApi\Api\Authorization;

use Tpay\OpenApi\Api\ApiAction;
use Tpay\OpenApi\Model\Objects\RequestBody\Auth;

/** @psalm-api */
class AuthorizationApi extends ApiAction
{
    /** @param array $fields */
    public function getNewToken($fields)
    {
        return $this->run(static::POST, '/oauth/auth', $fields, new Auth());
    }

    public function getTokenInfo()
    {
        return $this->run(static::GET, '/oauth/tokeninfo');
    }
}
