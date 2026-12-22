<?php

namespace Tpay\Tests\OpenApi\Mock;

use Tpay\OpenApi\Utilities\RequestParser;
use Tpay\OpenApi\Utilities\TpayException;

class RequestParserMock extends RequestParser
{
    private $contentType;
    private $payload;
    private $signature;

    /**
     * The notification data is parsed by the real RequestParser::getParsedContent() from $payload (the signed
     * bytes), exactly like in production. $data is kept for readability of the test cases only: it is never
     * returned as the parsed content.
     *
     * @param string      $contentType
     * @param null|array  $data
     * @param string      $payload
     * @param null|string $signature
     */
    public function __construct($contentType, $data, $payload, $signature)
    {
        $this->contentType = $contentType;
        $this->payload = $payload;
        $this->signature = $signature;
    }

    /** @return string */
    public function getContentType()
    {
        return $this->contentType;
    }

    /** @return string */
    public function getPayload()
    {
        return $this->getRawBody();
    }

    /**
     * @throws TpayException
     *
     * @return string
     */
    public function getSignature()
    {
        if (null === $this->signature) {
            throw new TpayException('Missing JSW header');
        }

        return $this->signature;
    }

    /** @return string */
    protected function getRawBody()
    {
        return (string) $this->payload;
    }
}
