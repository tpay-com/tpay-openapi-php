<?php

namespace Tpay\OpenApi\Utilities;

use Exception;
use Tpay\OpenApi\Exception\TpayThrowable;

/** @psalm-api */
class TpayException extends Exception implements TpayThrowable
{
    /** @deprecated Kept for backward compatibility; CurlClient throws Tpay\OpenApi\Http\NetworkException when ext-curl is unavailable. */
    public static function curlNotAvailable()
    {
        return new self('Curl not available');
    }
}
