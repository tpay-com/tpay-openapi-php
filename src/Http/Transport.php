<?php

namespace Tpay\OpenApi\Http;

use InvalidArgumentException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Tpay\OpenApi\Utilities\SensitiveDataMasker;
use Tpay\OpenApi\Utilities\TpayException;

/**
 * Sends the HTTP requests of the SDK (API calls and downloads of the JWS signing certificate) through a PSR-18 client.
 *
 * Every argument is optional:
 *  - client: Guzzle (guzzlehttp/guzzle ^7) when it is installed, otherwise the built-in CurlClient;
 *    Transport::curl() always uses the built-in client,
 *  - factories: the minimal PSR-7 implementation shipped with the SDK,
 *  - timeouts: used only by the default client; a client passed in the first argument keeps its own settings.
 *
 * A custom client MUST verify TLS certificates and MUST NOT follow redirects.
 *
 * @psalm-api
 */
final class Transport
{
    /** Default request timeout of the default clients, in seconds. */
    const TIMEOUT = 5;

    /** Default connection timeout of the default clients, in seconds. */
    const CONNECT_TIMEOUT = 3;

    /** @var ClientInterface */
    private $client;

    /** @var RequestFactoryInterface */
    private $requestFactory;

    /** @var StreamFactoryInterface */
    private $streamFactory;

    /**
     * @param int $timeout        request timeout of the default client, in seconds
     * @param int $connectTimeout connection timeout of the default client, in seconds
     */
    public function __construct(
        ?ClientInterface $client = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        $timeout = self::TIMEOUT,
        $connectTimeout = self::CONNECT_TIMEOUT
    ) {
        // The @param types are not enforced (no native types), so the values are checked at runtime.
        // @phpstan-ignore-next-line
        if (!is_int($timeout) || !is_int($connectTimeout) || $timeout < 1 || $connectTimeout < 1) {
            throw new \Tpay\OpenApi\Exception\InvalidArgumentException('Timeouts must be positive integers (seconds)');
        }
        $this->client = null === $client ? self::createDefaultClient($timeout, $connectTimeout) : $client;
        $this->requestFactory = null === $requestFactory ? new Psr7Factory() : $requestFactory;
        $this->streamFactory = null === $streamFactory ? new Psr7Factory() : $streamFactory;
    }

    /**
     * Transport with the built-in cURL client, whatever else is installed.
     *
     * @param int $timeout        seconds
     * @param int $connectTimeout seconds
     */
    public static function curl($timeout = self::TIMEOUT, $connectTimeout = self::CONNECT_TIMEOUT): self
    {
        return new self(new CurlClient($timeout, $connectTimeout), null, null, $timeout, $connectTimeout);
    }

    public function getClient(): ClientInterface
    {
        return $this->client;
    }

    /**
     * @param array<string, string> $headers name => value
     *
     * @throws TpayException when the request cannot be built or sent (no HTTP response)
     */
    public function send(string $method, string $url, array $headers = [], ?string $body = null): ResponseInterface
    {
        try {
            $request = $this->requestFactory->createRequest($method, $url);
            foreach ($headers as $name => $value) {
                $request = $request->withHeader((string) $name, $value);
            }
            if (null !== $body && '' !== $body) {
                $request = $request->withBody($this->streamFactory->createStream($body));
            }
        } catch (InvalidArgumentException $exception) {
            // the message of a third-party factory may quote a header value (e.g. the access token)
            throw new TpayException('Invalid HTTP request (URL or header)');
        }

        try {
            return $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            // the original message is masked here; getPrevious() returns the client exception as it was thrown
            throw new TpayException('HTTP request failed: '.SensitiveDataMasker::maskString($exception->getMessage()), 0, $exception);
        }
    }

    /**
     * @param int $timeout
     * @param int $connectTimeout
     *
     * @return ClientInterface
     */
    private static function createDefaultClient($timeout, $connectTimeout)
    {
        // Guzzle 6 does not implement PSR-18. Guzzle is optional, hence the class name in a string.
        $guzzle = 'GuzzleHttp\Client';
        if (class_exists($guzzle) && is_subclass_of($guzzle, ClientInterface::class)) {
            return new $guzzle([
                'timeout' => $timeout,
                'connect_timeout' => $connectTimeout,
                'verify' => true,
                'allow_redirects' => false,
                'http_errors' => false,
            ]);
        }

        return new CurlClient($timeout, $connectTimeout);
    }
}
