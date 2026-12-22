<?php

namespace Tpay\OpenApi\Exception;

use Tpay\OpenApi\Utilities\TpayException;

/**
 * Error response of the Tpay API.
 *
 * @psalm-api
 */
class ApiException extends TpayException
{
    /** @var null|string */
    private $responseBody;

    public function __construct(string $message, int $statusCode, ?string $responseBody = null)
    {
        parent::__construct($message, $statusCode);
        $this->responseBody = $responseBody;
    }

    public function getStatusCode(): int
    {
        return $this->getCode();
    }

    /** @return null|string raw response body, null when the response was downloaded to a file */
    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }
}
