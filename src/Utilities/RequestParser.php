<?php

namespace Tpay\OpenApi\Utilities;

class RequestParser
{
    /** @var null|string */
    private $rawBody;

    /** @return string */
    public function getContentType()
    {
        return isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
    }

    /**
     * Parses the notification ONLY from the raw request body (php://input), i.e. from the same bytes that are
     * covered by the JWS signature. $_POST is never used and the unsigned Content-Type header never selects
     * the data source:
     *  - an empty body is rejected,
     *  - multipart/* is rejected (PHP does not expose such a body in php://input, so it cannot be signed),
     *  - a body that is a JSON object is decoded as JSON,
     *  - a body that looks like JSON ("{" / "[") or is declared as application/json must be a valid JSON object,
     *  - any other body is parsed as application/x-www-form-urlencoded (parse_str of the raw body).
     *
     * @throws TpayException
     *
     * @return array
     */
    public function getParsedContent()
    {
        $contentType = strtolower($this->getContentType());
        if (false !== strpos($contentType, 'multipart/')) {
            throw new TpayException('Unsupported notification content type');
        }

        $body = $this->getRawBody();
        if (!is_string($body) || '' === $body) {
            throw new TpayException('Empty notification body');
        }

        $firstCharacter = substr(ltrim($body), 0, 1);
        if ('{' === $firstCharacter || '[' === $firstCharacter || false !== strpos($contentType, 'application/json')) {
            $jsonData = json_decode($body, true);

            if ('{' !== $firstCharacter || !is_array($jsonData)) {
                // the request body is not quoted in the message
                throw new TpayException('Invalid JSON body. Json Error: '.json_last_error_msg());
            }

            return $jsonData;
        }

        $formData = [];
        parse_str($body, $formData);

        return $formData;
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
        $jws = isset($_SERVER['HTTP_X_JWS_SIGNATURE']) ? $_SERVER['HTTP_X_JWS_SIGNATURE'] : null;
        if (null === $jws) {
            throw new TpayException('Missing JWS header');
        }

        return $jws;
    }

    /**
     * The raw request body: the bytes covered by the JWS signature and the only source of notification data.
     *
     * @return string
     */
    protected function getRawBody()
    {
        if (null === $this->rawBody) {
            $rawBody = file_get_contents('php://input');
            $this->rawBody = is_string($rawBody) ? $rawBody : '';
        }

        return $this->rawBody;
    }
}
