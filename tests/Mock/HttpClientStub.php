<?php

namespace Tpay\Tests\OpenApi\Mock;

use PHPUnit\Framework\AssertionFailedError;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tpay\OpenApi\Http\Psr7\Response;
use Tpay\OpenApi\Http\Psr7Factory;
use Tpay\OpenApi\Http\Transport;

/**
 * PSR-18 client answering every request with the result of a callback and recording the requests.
 */
final class HttpClientStub implements ClientInterface
{
    /** @var array<RequestInterface> */
    public $requests = [];

    /** @var callable */
    private $handler;

    /** @param callable $handler function (RequestInterface $request): ResponseInterface (or throws) */
    public function __construct(callable $handler)
    {
        $this->handler = $handler;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return call_user_func($this->handler, $request);
    }

    /** @return self client failing on any request until respondWith() is called */
    public static function queue()
    {
        return (new self(static function () {}))->respondWith();
    }

    /**
     * Answers the next requests with these bodies (status 200), one each; a request beyond them fails the test.
     * Clears the recorded requests.
     *
     * @param string ...$bodies
     *
     * @return $this
     */
    public function respondWith(...$bodies)
    {
        $this->requests = [];
        $this->handler = static function () use (&$bodies) {
            if ([] === $bodies) {
                throw new AssertionFailedError('No HTTP request should be sent!');
            }

            return self::response(200, array_shift($bodies));
        };

        return $this;
    }

    /** @return Transport transport sending every request through this client */
    public function transport()
    {
        return new Transport($this);
    }

    /**
     * @param int                          $statusCode
     * @param string                       $body
     * @param array<array{string, string}> $headers
     *
     * @return self client answering every request with the same response
     */
    public static function responding($statusCode, $body = '', array $headers = [])
    {
        return new self(static function () use ($statusCode, $body, $headers) {
            return self::response($statusCode, $body, $headers);
        });
    }

    /**
     * @param int                          $statusCode
     * @param string                       $body
     * @param array<array{string, string}> $headers
     *
     * @return ResponseInterface
     */
    public static function response($statusCode, $body = '', array $headers = [])
    {
        return new Response($statusCode, $headers, (new Psr7Factory())->createStream($body));
    }
}
