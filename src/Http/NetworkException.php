<?php

namespace Tpay\OpenApi\Http;

use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

final class NetworkException extends RuntimeException implements NetworkExceptionInterface
{
    /** @var RequestInterface */
    private $request;

    public function __construct(string $message, RequestInterface $request)
    {
        parent::__construct($message);
        $this->request = $request;
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}
