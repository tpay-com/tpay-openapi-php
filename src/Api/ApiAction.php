<?php

namespace Tpay\OpenApi\Api;

use Psr\Http\Message\ResponseInterface;
use Psr\Log\LogLevel;
use Tpay\OpenApi\Dictionary\HttpCodesDictionary;
use Tpay\OpenApi\Exception\ApiException;
use Tpay\OpenApi\Exception\RuntimeException;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Manager\Manager;
use Tpay\OpenApi\Model\Objects\Authorization\Token;
use Tpay\OpenApi\Model\Objects\Objects;
use Tpay\OpenApi\SdkVersion;
use Tpay\OpenApi\Utilities\Logger;
use Tpay\OpenApi\Utilities\SensitiveDataMasker;
use Tpay\OpenApi\Utilities\TpayException;

/** @psalm-api */
class ApiAction
{
    const TPAY_API_URL_PRODUCTION = 'https://api.tpay.com';
    const TPAY_API_URL_SANDBOX = 'https://openapi.sandbox.tpay.com';
    const GET = 'GET';
    const POST = 'POST';
    const DELETE = 'DELETE';
    const PUT = 'PUT';

    /** At most this much of an error response of download() is kept in ApiException. */
    private const MAX_ERROR_BODY_SIZE = 65536;

    /** @var Transport */
    protected $transport;

    /** @var string */
    protected $apiUrl;

    /** @var bool */
    private $productionMode;

    /** @var Token */
    private $token;

    /** @var Manager */
    private $manager;

    private $clientName;

    /** @var string */
    private $clientId;

    /** @var null|ResponseInterface */
    private $response;

    /** @var null|string body of the last response, null after download() */
    private $result;

    /** @var null|callable(): (?Token) */
    private $tokenRefresher;

    /** @param null|Transport $transport PSR-18 client and PSR-17 factories; default: Guzzle when installed, otherwise the built-in cURL client */
    public function __construct(Token $Token, bool $productionMode, ?Transport $transport = null)
    {
        $this->productionMode = $productionMode;
        $this->token = $Token;
        $this->transport = null === $transport ? new Transport() : $transport;
        $this->manager = new Manager();
        $this->clientName
            = 'tpay-com/tpay-openapi-php:'.SdkVersion::VERSION
            .'|PHP:'.phpversion();
        $this->apiUrl = true === $this->productionMode
            ? ApiAction::TPAY_API_URL_PRODUCTION
            : ApiAction::TPAY_API_URL_SANDBOX;
    }

    /** @param bool $allowInsecure accept http:// as well; only for test environments */
    public function overrideApiUrl(string $apiUrl, bool $allowInsecure = false)
    {
        self::assertApiUrl($apiUrl, $allowInsecure);
        $this->apiUrl = rtrim($apiUrl, '/');

        return $this;
    }

    /** @throws RuntimeException */
    public static function assertApiUrl(string $apiUrl, bool $allowInsecure = false)
    {
        if (!filter_var($apiUrl, FILTER_VALIDATE_URL)) {
            throw new RuntimeException(sprintf('Invalid URL provided: %s', $apiUrl));
        }
        if (1 !== preg_match($allowInsecure ? '#^https?://#i' : '#^https://#i', $apiUrl)) {
            throw new RuntimeException(sprintf('API URL must use https: %s', $apiUrl));
        }
    }

    /**
     * Sends the request and returns the decoded JSON response.
     *
     * @param string                $requestMethod
     * @param string                $apiMethod     path (and query) of the API method
     * @param mixed                 $fields        sent as the JSON body (not with GET)
     * @param null|Objects          $requestBody   model the fields are validated against; without it they are sent as given
     * @param array<string, string> $headers       extra headers, name => value
     */
    public function run($requestMethod, $apiMethod, $fields = [], $requestBody = null, $headers = [])
    {
        $this->validate($fields, $requestBody);

        return $this->sendRequest($apiMethod, $requestMethod, $fields, $headers)->getRequestResult();
    }

    /**
     * Sends the request and returns the response body as a temporary file (arguments as in run()).
     *
     * @param string                $requestMethod
     * @param string                $apiMethod
     * @param mixed                 $fields
     * @param null|Objects          $requestBody
     * @param array<string, string> $headers
     *
     * @return false|resource
     */
    public function download($requestMethod, $apiMethod, $fields = [], $requestBody = null, $headers = [])
    {
        $this->validate($fields, $requestBody);
        $body = $this->request($apiMethod, $requestMethod, $fields, $headers)->getBody();
        $fp = tmpfile();
        if (false === $fp) {
            throw self::logged(new TpayException('Unable to create a temporary file for the response'));
        }
        if ($body->isSeekable()) {
            $body->rewind();
        }
        while (!$body->eof() && '' !== ($chunk = $body->read(65536))) {
            if (false === fwrite($fp, $chunk)) {
                fclose($fp);

                throw self::logged(new TpayException('Unable to write response body to temporary file'));
            }
        }
        $this->result = null;
        $this->logResponse();
        $this->checkResponse(0 === ftell($fp));
        fseek($fp, 0);
        $responseCode = $this->getHttpResponseCode();
        if (array_key_exists($responseCode, HttpCodesDictionary::HTTP_ERROR_CODES)) {
            // an error response (e.g. JSON with the error) is not the requested file
            $errorBody = (string) stream_get_contents($fp, self::MAX_ERROR_BODY_SIZE);
            fclose($fp);

            throw self::logged(new ApiException(HttpCodesDictionary::HTTP_ERROR_CODES[$responseCode], $responseCode, $errorBody));
        }

        return $fp;
    }

    /**
     * @param bool $associative
     *
     * @return null|array|string decoded JSON (or the raw body when $associative is false) of the last response
     */
    public function getRequestResult($associative = true)
    {
        if (true === $associative) {
            return json_decode((string) $this->result, true);
        }

        return $this->result;
    }

    public function getHttpResponseMessage()
    {
        $responseCode = $this->getHttpResponseCode();

        return HttpCodesDictionary::HTTP_ERROR_CODES[$responseCode]
            ?? HttpCodesDictionary::HTTP_SUCCESS_CODES[$responseCode]
            ?? 'Not supported response from Tpay server';
    }

    /** @return int */
    public function getHttpResponseCode()
    {
        return null === $this->response ? 0 : $this->response->getStatusCode();
    }

    public function setClientName($clientName)
    {
        $this->clientName = substr($clientName, 0, 255);
    }

    public function getClientName()
    {
        return $this->clientName;
    }

    /** @return $this */
    public function setToken(Token $token): self
    {
        $this->token = $token;

        return $this;
    }

    /**
     * Callback invoked at most once per request when the API responds with HTTP 401
     * (e.g. after the OAuth token was revoked); the request is repeated with the token it returns.
     *
     * @internal
     *
     * @param null|callable(): (?Token) $tokenRefresher
     *
     * @return $this
     */
    public function setTokenRefresher(?callable $tokenRefresher): self
    {
        $this->tokenRefresher = $tokenRefresher;

        return $this;
    }

    public function setClientId($clientId)
    {
        $parts = explode('-', $clientId);
        $this->clientId = $parts[0];
    }

    /**
     * Validates and RFC 3986 encodes a single URL path segment (e.g. transaction, recurring or alias id).
     * Values that could change the request target are rejected (see isSafePathSegment()), everything else
     * is encoded with rawurlencode().
     *
     * @param mixed $segment
     *
     * @throws TpayException
     */
    public static function encodePathSegment($segment): string
    {
        if (is_int($segment)) {
            $segment = (string) $segment;
        }
        if (!is_string($segment) || !self::isSafePathSegment($segment)) {
            throw new TpayException('Invalid path segment parameter');
        }

        return rawurlencode($segment);
    }

    protected function sendRequest($apiMethod, $requestMethod, $fields = [], $headers = [])
    {
        $this->result = (string) $this->request($apiMethod, $requestMethod, $fields, $headers)->getBody();
        $this->logResponse();
        $this->checkResponse(empty($this->getRequestResult()));

        return $this;
    }

    /**
     * Builds an API path from a sprintf() template in which every %s is replaced
     * by a validated and encoded path segment (see encodePathSegment()).
     *
     * @param string $template    e.g. '/recurring/%s/cancel'
     * @param mixed  ...$segments
     *
     * @throws TpayException
     */
    protected function buildPath(string $template, ...$segments): string
    {
        return vsprintf($template, array_map([static::class, 'encodePathSegment'], $segments));
    }

    /**
     * The API method must be an absolute path of segments accepted by isSafePathSegment() (after
     * percent-decoding), with an optional trailing slash and query string.
     *
     * @param string $apiMethod
     *
     * @throws TpayException
     */
    protected static function assertSafeApiPath($apiMethod)
    {
        if (
            !is_string($apiMethod)
            || '/' !== substr($apiMethod, 0, 1)
            || 1 === preg_match('~[#\\\\\x00-\x20\x7F]~', $apiMethod)
        ) {
            throw new TpayException('Invalid API path');
        }
        $segments = explode('/', substr(explode('?', $apiMethod, 2)[0], 1));
        if ('' === end($segments)) {
            array_pop($segments); // trailing slash
        }
        foreach ($segments as $segment) {
            if (!self::isSafePathSegment(rawurldecode($segment))) {
                throw new TpayException('Invalid API path');
            }
        }
    }

    /**
     * @param string $requestUrl
     * @param array  $queryFields
     *
     * @return string
     */
    protected function addQueryFields($requestUrl, $queryFields)
    {
        if (is_array($queryFields) && count($queryFields) > 0) {
            $requestUrl .= '?'.http_build_query($queryFields);
        }

        return $requestUrl;
    }

    protected function isProductionMode()
    {
        return true === $this->productionMode;
    }

    /**
     * @param string                $requestUrl
     * @param string                $requestMethod
     * @param mixed                 $fields
     * @param array<string, string> $headers
     */
    private function logRequest($requestUrl, $requestMethod, $fields, array $headers)
    {
        Logger::log(LogLevel::INFO, 'Tpay API request', [
            'method' => $requestMethod,
            'url' => SensitiveDataMasker::maskString($requestUrl),
            'fields' => $fields,
            'headers' => SensitiveDataMasker::maskHeaders($headers),
        ]);
    }

    /**
     * Builds the request (URL, authorization and client headers, JSON body), logs it and sends it.
     *
     * @param string                $apiMethod
     * @param string                $requestMethod
     * @param mixed                 $fields
     * @param array<string, string> $headers       extra headers, name => value
     *
     * @throws TpayException
     *
     * @return ResponseInterface
     */
    private function request($apiMethod, $requestMethod, $fields, array $headers)
    {
        static::assertSafeApiPath($apiMethod);
        if (!in_array($requestMethod, [self::GET, self::POST, self::PUT, self::DELETE], true)) {
            throw new TpayException('HTTP method is not allowed');
        }
        $requestUrl = $this->apiUrl.$apiMethod;
        if (is_string($this->token->access_token->getValue()) && '/oauth/auth' !== $apiMethod) {
            $headers['Authorization'] = 'Bearer '.$this->token->access_token->getValue();
        }
        $body = null;
        if (!empty($fields) && self::GET !== $requestMethod) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($fields, JSON_PRESERVE_ZERO_FRACTION);
        }
        if ($this->clientName) {
            $headers['X-Client-Source'] = $this->clientName;
        }
        $headers['User-Agent'] = 'tpay.com PHP SDK Client/'.$this->clientName.('' !== (string) $this->clientId ? '/'.$this->clientId : '');

        $this->logRequest($requestUrl, $requestMethod, $fields, $headers);
        $this->response = null;
        $this->result = null;

        try {
            $this->response = $this->transport->send($requestMethod, $requestUrl, $headers, $body);
        } catch (TpayException $exception) {
            throw self::logged($exception);
        }

        if (
            401 === $this->response->getStatusCode()
            && '/oauth/auth' !== $apiMethod
            && null !== $this->tokenRefresher
        ) {
            $refreshedToken = ($this->tokenRefresher)();
            if ($refreshedToken instanceof Token && is_string($refreshedToken->access_token->getValue())) {
                $this->token = $refreshedToken;
                $headers['Authorization'] = 'Bearer '.$this->token->access_token->getValue();
                $this->logRequest($requestUrl, $requestMethod, $fields, $headers);
                $this->response = null;
                $this->result = null;

                try {
                    $this->response = $this->transport->send($requestMethod, $requestUrl, $headers, $body);
                } catch (TpayException $exception) {
                    throw self::logged($exception);
                }
            }
        }

        return $this->response;
    }

    private function logResponse()
    {
        Logger::log(LogLevel::INFO, 'Tpay API response', [
            'status' => $this->getHttpResponseCode(),
            'body' => $this->getRequestResult(),
        ]);
    }

    /**
     * Validates the fields against the request model, when there is one. An empty array is validated too:
     * a model with required fields rejects it.
     *
     * @param mixed        $fields
     * @param null|Objects $requestBody
     */
    private function validate($fields, $requestBody)
    {
        if (null !== $requestBody && is_array($fields)) {
            $this->manager->setRequestBody($requestBody)->setFields($fields);
        }
    }

    /** @param bool $emptyResult */
    private function checkResponse($emptyResult)
    {
        $responseCode = $this->getHttpResponseCode();
        $errorCodesDict = HttpCodesDictionary::HTTP_ERROR_CODES;
        $successCodesDict = HttpCodesDictionary::HTTP_SUCCESS_CODES;
        if (array_key_exists($responseCode, $errorCodesDict) && $emptyResult) {
            throw self::logged(new ApiException($errorCodesDict[$responseCode], $responseCode, $this->result));
        }
        if (!array_key_exists($responseCode, $errorCodesDict) && !array_key_exists($responseCode, $successCodesDict)) {
            throw self::logged(new ApiException(sprintf('Unknown error response code %s', $responseCode), $responseCode, $this->result));
        }
    }

    /**
     * Logs an error that leaves the SDK.
     *
     * @return TpayException the same exception
     */
    private static function logged(TpayException $exception)
    {
        // the previous exception of a transport error comes from the HTTP client and its message is not masked
        $context = null === $exception->getPrevious() ? ['exception' => $exception] : [];
        Logger::log(LogLevel::ERROR, 'Tpay API request failed: '.$exception->getMessage(), $context);

        return $exception;
    }

    /**
     * The single rule for a (decoded) URL path segment: not empty, not a dot-segment and without characters
     * that separate path segments, start a query or a fragment, or are control characters.
     *
     * @param string $segment
     *
     * @return bool
     */
    private static function isSafePathSegment($segment)
    {
        return '' !== $segment
            && '.' !== $segment
            && '..' !== $segment
            && 1 !== preg_match('~[/\\\\?#\x00-\x1F\x7F]~', $segment);
    }
}
