<?php

namespace Tpay\Tests\OpenApi\Http;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use ReflectionClass;
use RuntimeException;
use Tpay\OpenApi\Http\CurlClient;
use Tpay\OpenApi\Http\NetworkException;
use Tpay\OpenApi\Http\Psr7Factory;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Tests\OpenApi\Mock\HttpClientStub;

/**
 * @covers \Tpay\OpenApi\Http\Transport
 */
class TransportTest extends TestCase
{
    public function testRequestIsBuiltFromHeadersAndBody()
    {
        $client = HttpClientStub::responding(201, 'created');
        $transport = new Transport($client);

        $response = $transport->send(
            'POST',
            'https://api.tpay.com/transactions?page=1',
            ['Authorization' => 'Bearer abc', 'X-Client-Source' => 'name: with colon', 'Content-Type' => 'application/json'],
            '{"a":1}'
        );

        self::assertSame(201, $response->getStatusCode());
        self::assertSame($client, $transport->getClient());
        self::assertCount(1, $client->requests);
        $request = $client->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.tpay.com/transactions?page=1', (string) $request->getUri());
        self::assertSame('Bearer abc', $request->getHeaderLine('Authorization'));
        self::assertSame('name: with colon', $request->getHeaderLine('X-Client-Source'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('{"a":1}', (string) $request->getBody());
    }

    public function testRequestWithoutBody()
    {
        $client = HttpClientStub::responding(200);

        (new Transport($client))->send('GET', 'https://api.tpay.com/transactions');

        self::assertSame('', (string) $client->requests[0]->getBody());
        self::assertSame(['Host' => ['api.tpay.com']], $client->requests[0]->getHeaders());
    }

    public function testCustomFactoriesAreUsed()
    {
        $factory = new class () implements RequestFactoryInterface, StreamFactoryInterface {
            /** @var array<string> */
            public $calls = [];

            public function createRequest(string $method, $uri): RequestInterface
            {
                $this->calls[] = 'request';

                return (new Psr7Factory())->createRequest($method, $uri);
            }

            public function createStream(string $content = ''): StreamInterface
            {
                $this->calls[] = 'stream';

                return (new Psr7Factory())->createStream($content);
            }

            public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
            {
                throw new RuntimeException('not used');
            }

            public function createStreamFromResource($resource): StreamInterface
            {
                throw new RuntimeException('not used');
            }
        };

        (new Transport(HttpClientStub::responding(200), $factory, $factory))->send('POST', 'https://api.tpay.com/x', [], 'body');

        self::assertSame(['request', 'stream'], $factory->calls);
    }

    /** A failure of the HTTP client becomes a TpayException; credentials quoted by the client are masked. */
    public function testClientExceptionIsConvertedAndMasked()
    {
        $client = new HttpClientStub(static function (RequestInterface $request) {
            throw new NetworkException('Connection refused for Authorization: Bearer secret-access-token', $request);
        });

        try {
            (new Transport($client))->send('GET', 'https://api.tpay.com/transactions');
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotInstanceOf(ClientExceptionInterface::class, $exception);
            self::assertNotFalse(strpos($exception->getMessage(), 'HTTP request failed: Connection refused'), $exception->getMessage());
            self::assertFalse(strpos($exception->getMessage(), 'secret-access-token'), $exception->getMessage());
        }
    }

    /**
     * @dataProvider invalidRequestProvider
     *
     * @param string                $url
     * @param array<string, string> $headers
     */
    public function testInvalidRequestIsNotSentAndItsValuesAreNotQuoted($url, array $headers)
    {
        $client = HttpClientStub::responding(200);

        try {
            (new Transport($client))->send('GET', $url, $headers);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'Invalid HTTP request'), $exception->getMessage());
            self::assertFalse(strpos($exception->getMessage(), 'secret'), $exception->getMessage());
        }
        self::assertSame([], $client->requests);
    }

    public function invalidRequestProvider()
    {
        return [
            'header injection (CRLF in value)' => ['https://api.tpay.com/x', ['Authorization' => "Bearer secret\r\nX-Injected: 1"]],
            'header injection (LF in value)' => ['https://api.tpay.com/x', ['X-Client-Source' => "secret\nX-Injected: 1"]],
            'NUL byte in value' => ['https://api.tpay.com/x', ['X-Client-Source' => "secret\0value"]],
            'invalid header name' => ['https://api.tpay.com/x', ['X Client Source' => 'secret']],
            'empty header name' => ['https://api.tpay.com/x', ['' => 'secret']],
            'whitespace in URL' => ["https://api.tpay.com/x\r\nX-Injected: secret", []],
        ];
    }

    public function testCurlUsesTheBuiltInClientWithTheGivenTimeouts()
    {
        $client = Transport::curl(20, 7)->getClient();

        self::assertInstanceOf(CurlClient::class, $client);
        self::assertSame(20, $client->getTimeout());
        self::assertSame(7, $client->getConnectTimeout());
        self::assertInstanceOf(CurlClient::class, Transport::curl()->getClient());
    }

    public function testCurlRejectsInvalidTimeouts()
    {
        $this->expectException(InvalidArgumentException::class);

        Transport::curl(0);
    }

    public function testTransportIsFinal()
    {
        self::assertTrue((new ReflectionClass(Transport::class))->isFinal());
    }
}
