<?php

namespace Tpay\Tests\OpenApi\Http;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Tpay\OpenApi\Api\ApiAction;
use Tpay\OpenApi\Http\CurlClient;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Model\Objects\Authorization\Token;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Tests\OpenApi\Mock\CertificateFactory;

/**
 * The HTTP clients used by default (the built-in cURL client and, when it is installed, Guzzle) against
 * a local HTTP server: requests, responses, no redirects, timeouts and TLS verification.
 *
 * @covers \Tpay\OpenApi\Api\ApiAction
 * @covers \Tpay\OpenApi\Http\CurlClient
 * @covers \Tpay\OpenApi\Http\Transport
 */
class HttpClientsTest extends TestCase
{
    /** @var array<array{resource, array<resource>}> */
    private static $servers = [];

    /** @var int */
    private static $port;

    /** @var int */
    private static $tlsPort;

    /** @var string */
    private static $certificateFile;

    public static function setUpBeforeClass(): void
    {
        self::$certificateFile = (string) tempnam(sys_get_temp_dir(), 'tpay-test-cert');
        file_put_contents(self::$certificateFile, CertificateFactory::pemWithKey());
        self::$port = self::startServer([]);
        self::$tlsPort = self::startServer([self::$certificateFile]);
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$servers as $server) {
            proc_terminate($server[0]);
            array_map('fclose', $server[1]);
            proc_close($server[0]);
        }
        self::$servers = [];
        unlink(self::$certificateFile);
    }

    public function transportProvider()
    {
        $transports = ['built-in cURL client' => [Transport::curl()]];
        if (self::isGuzzleAvailable()) {
            $transports['Guzzle (default when installed)'] = [new Transport()];
        }

        return $transports;
    }

    public function testDefaultClient()
    {
        $client = (new Transport())->getClient();

        if (!self::isGuzzleAvailable()) {
            self::assertInstanceOf(CurlClient::class, $client);

            return;
        }
        self::assertInstanceOf('GuzzleHttp\Client', $client);
        self::assertSame(Transport::TIMEOUT, $client->getConfig('timeout'));
        self::assertSame(Transport::CONNECT_TIMEOUT, $client->getConfig('connect_timeout'));
        self::assertTrue($client->getConfig('verify'));
        self::assertFalse($client->getConfig('allow_redirects'));
        self::assertFalse($client->getConfig('http_errors'));
    }

    public function testTimeoutsOfTheDefaultClientAreConfigurableInTheConstructor()
    {
        $client = (new Transport(null, null, null, 20, 7))->getClient();

        if (self::isGuzzleAvailable()) {
            self::assertSame(20, $client->getConfig('timeout'));
            self::assertSame(7, $client->getConfig('connect_timeout'));
        } else {
            self::assertInstanceOf(CurlClient::class, $client);
            self::assertSame(20, $client->getTimeout());
            self::assertSame(7, $client->getConnectTimeout());
        }

        $default = (new Transport())->getClient();
        if ($default instanceof CurlClient) {
            self::assertSame(Transport::TIMEOUT, $default->getTimeout());
            self::assertSame(Transport::CONNECT_TIMEOUT, $default->getConnectTimeout());
        }
    }

    /**
     * @dataProvider invalidTimeoutProvider
     *
     * @param mixed $timeout
     * @param mixed $connectTimeout
     */
    public function testInvalidTimeoutIsRejected($timeout, $connectTimeout)
    {
        $this->expectException(InvalidArgumentException::class);

        new Transport(null, null, null, $timeout, $connectTimeout);
    }

    public function invalidTimeoutProvider()
    {
        return [[0, 3], [5, 0], [-1, 3], ['5', 3], [5, 1.5], [null, 3]];
    }

    /** @dataProvider transportProvider */
    public function testRequestWithBody(Transport $transport)
    {
        $response = $transport->send(
            'POST',
            $this->url('/echo?page=2'),
            ['Authorization' => 'Bearer token-value', 'Content-Type' => 'application/json', 'X-Client-Source' => 'test: client'],
            '{"amount":1.0}'
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('content-type'));
        $request = json_decode((string) $response->getBody(), true);
        self::assertSame('POST', $request['method']);
        self::assertSame('/echo?page=2', $request['target']);
        self::assertSame('{"amount":1.0}', $request['body']);
        self::assertSame('Bearer token-value', $request['headers']['authorization']);
        self::assertSame('application/json', $request['headers']['content-type']);
        self::assertSame('test: client', $request['headers']['x-client-source']);
        self::assertSame('127.0.0.1:'.self::$port, $request['headers']['host']);
    }

    /** @dataProvider transportProvider */
    public function testRequestsWithoutBody(Transport $transport)
    {
        foreach (['GET', 'DELETE', 'POST', 'PUT'] as $method) {
            $request = json_decode((string) $transport->send($method, $this->url('/echo'))->getBody(), true);

            self::assertSame($method, $request['method']);
            self::assertSame('', $request['body']);
            if ('POST' === $method || 'PUT' === $method) {
                self::assertSame('0', $request['headers']['content-length']);
            }
        }
    }

    /** @dataProvider transportProvider */
    public function testErrorStatusIsAResponse(Transport $transport)
    {
        $response = $transport->send('GET', $this->url('/status/404'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('Test Status', $response->getReasonPhrase());
        self::assertSame('status 404', (string) $response->getBody());
        self::assertSame('first, second', $response->getHeaderLine('X-Test'));

        $response = $transport->send('GET', $this->url('/status/204'));

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
    }

    /** @dataProvider transportProvider */
    public function testRedirectIsNotFollowed(Transport $transport)
    {
        $response = $transport->send('GET', $this->url('/redirect'));

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/echo', $response->getHeaderLine('Location'));
        self::assertSame('redirect', (string) $response->getBody());
    }

    /** @dataProvider transportProvider */
    public function testConnectionFailure(Transport $transport)
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('HTTP request failed');

        $transport->send('GET', 'http://127.0.0.1:1/echo');
    }

    /**
     * The certificate of the local server is not issued by a trusted CA: the request must fail.
     *
     * @dataProvider transportProvider
     */
    public function testTlsCertificateIsVerified(Transport $transport)
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('HTTP request failed');

        $transport->send('GET', 'https://127.0.0.1:'.self::$tlsPort.'/echo');
    }

    public function testTimeoutOfTheBuiltInClient()
    {
        $transport = new Transport(new CurlClient(1, 1));
        $start = microtime(true);

        try {
            $transport->send('GET', $this->url('/slow'));
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'HTTP request failed'), $exception->getMessage());
        }
        self::assertLessThan(1.9, microtime(true) - $start);
    }

    public function testBuiltInClientAllowsHttpAndHttpsOnly()
    {
        $transport = new Transport(new CurlClient());

        foreach (['file:///etc/hostname', 'ftp://127.0.0.1:'.self::$port.'/echo', 'gopher://127.0.0.1:'.self::$port.'/_'] as $url) {
            try {
                $transport->send('GET', $url);
                self::fail('TpayException expected for '.$url);
            } catch (TpayException $exception) {
                self::assertNotFalse(strpos($exception->getMessage(), 'HTTP request failed'), $exception->getMessage());
            }
        }
    }

    /**
     * API call through the real HTTP clients.
     *
     * @dataProvider transportProvider
     */
    public function testApiRequest(Transport $transport)
    {
        $token = new Token();
        $token->access_token->setValue('access-token-value');
        $api = new class ($token, false, $transport) extends ApiAction {
            public function post(array $fields)
            {
                return $this->sendRequest('/echo', self::POST, $fields)->getRequestResult();
            }
        };
        $api->overrideApiUrl($this->url(''), true);
        $api->setClientName('test-client');

        $request = $api->post(['amount' => 1.0, 'description' => 'zażółć']);

        self::assertSame(200, $api->getHttpResponseCode());
        self::assertSame('POST', $request['method']);
        self::assertSame('/echo', $request['target']);
        self::assertSame(json_encode(['amount' => 1.0, 'description' => 'zażółć'], JSON_PRESERVE_ZERO_FRACTION), $request['body']);
        self::assertNotFalse(strpos($request['body'], '"amount":1.0,'));
        self::assertSame('Bearer access-token-value', $request['headers']['authorization']);
        self::assertSame('application/json', $request['headers']['content-type']);
        self::assertSame('test-client', $request['headers']['x-client-source']);
        self::assertSame(0, strpos($request['headers']['user-agent'], 'tpay.com PHP SDK Client/'));

        $file = $api->download(ApiAction::GET, '/status/200');

        self::assertSame('status 200', stream_get_contents($file));
    }

    /**
     * @param string $path
     *
     * @return string
     */
    private function url($path)
    {
        return 'http://127.0.0.1:'.self::$port.$path;
    }

    /** @return bool */
    private static function isGuzzleAvailable()
    {
        return class_exists('GuzzleHttp\Client') && is_subclass_of('GuzzleHttp\Client', ClientInterface::class);
    }

    /**
     * @param array<string> $arguments
     *
     * @return int port of the started server
     */
    private static function startServer(array $arguments)
    {
        $command = array_merge([PHP_BINARY, __DIR__.'/../Mock/http-server.php'], $arguments);
        $process = proc_open(
            implode(' ', array_map('escapeshellarg', $command)),
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $port = is_resource($process) ? (int) fgets($pipes[1]) : 0;
        if ($port <= 0) {
            self::fail('Unable to start the local HTTP server');
        }
        self::$servers[] = [$process, $pipes];

        return $port;
    }
}
