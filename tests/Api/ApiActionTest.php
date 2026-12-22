<?php

namespace Tpay\Tests\OpenApi\Api;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\AbstractLogger;
use ReflectionProperty;
use RuntimeException;
use Tpay\OpenApi\Api\ApiAction;
use Tpay\OpenApi\Exception\ApiException;
use Tpay\OpenApi\Exception\UnexpectedValueException;
use Tpay\OpenApi\Http\NetworkException;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Model\Objects\Authorization\Token;
use Tpay\OpenApi\Model\Objects\RequestBody\Pay;
use Tpay\OpenApi\Model\Objects\RequestBody\Refund;
use Tpay\OpenApi\Utilities\Logger;
use Tpay\OpenApi\Utilities\SensitiveDataMasker;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Tests\OpenApi\Mock\HttpClientStub;

/**
 * Requests built by ApiAction and sent through a PSR-18 client, and the handling of its responses.
 *
 * @covers \Tpay\OpenApi\Api\ApiAction
 */
class ApiActionTest extends TestCase
{
    const ACCESS_TOKEN = 'secret-access-token-value';

    public function testRequestSentToThePsr18Client()
    {
        $client = HttpClientStub::responding(200, '{"result":"success"}');
        $api = $this->api($client);
        $api->setClientName('shop-plugin:1.0');
        $api->setClientId('12345-abcdef');

        $result = $api->send(ApiAction::POST, '/transactions', ['amount' => 10.0, 'description' => 'Order 1']);

        self::assertSame(['result' => 'success'], $result);
        self::assertSame('{"result":"success"}', $api->getRequestResult(false));
        self::assertSame(200, $api->getHttpResponseCode());
        self::assertCount(1, $client->requests);
        $request = $client->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://openapi.sandbox.tpay.com/transactions', (string) $request->getUri());
        self::assertSame('{"amount":10.0,"description":"Order 1"}', (string) $request->getBody());
        self::assertSame('Bearer '.self::ACCESS_TOKEN, $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('shop-plugin:1.0', $request->getHeaderLine('X-Client-Source'));
        self::assertSame('tpay.com PHP SDK Client/shop-plugin:1.0/12345', $request->getHeaderLine('User-Agent'));
    }

    public function testProductionUrlAndCustomHeaders()
    {
        $client = HttpClientStub::responding(200, '[]');
        $api = new SendingApi($this->token(), true, new Transport($client));

        $api->send(ApiAction::GET, '/transactions?page=2', [], ['X-Custom' => 'value']);

        self::assertSame('https://api.tpay.com/transactions?page=2', (string) $client->requests[0]->getUri());
        self::assertSame('value', $client->requests[0]->getHeaderLine('X-Custom'));
        self::assertFalse($client->requests[0]->hasHeader('Content-Type'));
        self::assertSame('', (string) $client->requests[0]->getBody());
    }

    /**
     * @dataProvider bodyByMethodProvider
     *
     * @param string $method
     * @param string $expectedBody
     */
    public function testFieldsAreSentAsJsonBodyExceptForGet($method, $expectedBody)
    {
        $client = HttpClientStub::responding(200, '[]');

        $this->api($client)->send($method, '/blik/alias/value', ['aliasType' => 'UID']);

        self::assertSame($method, $client->requests[0]->getMethod());
        self::assertSame($expectedBody, (string) $client->requests[0]->getBody());
        // Content-Type only describes a body that is sent
        self::assertSame('' === $expectedBody ? '' : 'application/json', $client->requests[0]->getHeaderLine('Content-Type'));
    }

    public function testManagerAndTokenAreNotPublic()
    {
        self::assertFalse(property_exists(ApiAction::class, 'Manager'));
        self::assertFalse(property_exists(ApiAction::class, 'Token'));
        self::assertFalse((new ReflectionProperty(ApiAction::class, 'manager'))->isPublic());
    }

    public function bodyByMethodProvider()
    {
        return [
            [ApiAction::GET, ''],
            [ApiAction::POST, '{"aliasType":"UID"}'],
            [ApiAction::PUT, '{"aliasType":"UID"}'],
            [ApiAction::DELETE, '{"aliasType":"UID"}'],
        ];
    }

    /**
     * @dataProvider notHttpsUrlProvider
     *
     * @param string $url
     */
    public function testApiUrlMustUseHttps($url)
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API URL must use https');

        $this->api(HttpClientStub::responding(200))->overrideApiUrl($url);
    }

    public function notHttpsUrlProvider()
    {
        return [['http://api.example'], ['ftp://api.example/a'], ['file:///etc/passwd'], ['javascript://api.example/a']];
    }

    public function testHttpApiUrlIsAcceptedOnlyWithTheOptOut()
    {
        $client = HttpClientStub::responding(200, '[]');
        $api = $this->api($client)->overrideApiUrl('http://127.0.0.1:8080', true);

        $api->send(ApiAction::GET, '/transactions');

        self::assertSame('http://127.0.0.1:8080/transactions', (string) $client->requests[0]->getUri());
        $this->expectException(RuntimeException::class);
        $api->overrideApiUrl('ftp://api.example/a', true);
    }

    public function testFieldsWithoutARequestBodyModelAreSentAsGiven()
    {
        $client = HttpClientStub::responding(200, '{"result":"success"}');

        $result = $this->api($client)->run(ApiAction::POST, '/transactions', ['amount' => 1.5]);

        self::assertSame(['result' => 'success'], $result);
        self::assertSame('{"amount":1.5}', (string) $client->requests[0]->getBody());
    }

    public function testAccessTokenIsNotSentToTheAuthorizationEndpoint()
    {
        $client = HttpClientStub::responding(200, '{}');

        $this->api($client)->send(ApiAction::POST, '/oauth/auth', ['client_id' => '1']);

        self::assertFalse($client->requests[0]->hasHeader('Authorization'));
    }

    public function testNotAllowedMethodIsNotSent()
    {
        $client = HttpClientStub::responding(200, '{}');

        try {
            $this->api($client)->send('TRACE', '/transactions');
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'HTTP method is not allowed'));
        }
        self::assertSame([], $client->requests);
    }

    /**
     * @dataProvider responseMessageProvider
     *
     * @param int    $code
     * @param string $body
     * @param string $message
     */
    public function testGettingHttpResponseMessage($code, $body, $message)
    {
        $api = $this->api(HttpClientStub::responding($code, $body));

        $api->send(ApiAction::GET, '/transactions');

        self::assertSame($code, $api->getHttpResponseCode());
        self::assertSame($message, $api->getHttpResponseMessage());
    }

    public function responseMessageProvider()
    {
        yield [200, '["transactions"]', 'OK - default successful outcome of the request'];
        yield [204, '', 'No Content - successful outcome of the request, but no content to return'];
        yield [404, '{"result":"failed"}', 'Not Found - object with requested ID could not be found'];
        yield [400, '{"result":"failed"}', 'Bad Request - request could not be accepted, either due to missing required parameters or one of the parameters not passing through validation'];
    }

    public function testErrorResponseWithBodyIsReturned()
    {
        $api = $this->api(HttpClientStub::responding(400, '{"result":"failed","errors":[{"errorCode":"x"}]}'));

        self::assertSame(['result' => 'failed', 'errors' => [['errorCode' => 'x']]], $api->send(ApiAction::POST, '/transactions'));
        self::assertSame(400, $api->getHttpResponseCode());
    }

    /**
     * @dataProvider emptyBodyProvider
     *
     * @param string $body
     */
    public function testErrorResponseWithoutBodyThrows($body)
    {
        $api = $this->api(HttpClientStub::responding(401, $body));

        try {
            $api->send(ApiAction::GET, '/transactions');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame(401, $exception->getCode());
            self::assertSame(401, $exception->getStatusCode());
            self::assertSame($body, $exception->getResponseBody());
            self::assertStringStartsWith('Unauthorized - authorization failed, the request has not been applied because', $exception->getMessage());
        }
    }

    public function emptyBodyProvider()
    {
        return [[''], ['[]'], ['not json']];
    }

    /**
     * @dataProvider unknownStatusProvider
     *
     * @param int $code
     */
    public function testUnknownStatusCodeThrows($code)
    {
        $api = $this->api(HttpClientStub::responding($code, '{"result":"x"}', [['Location', 'https://attacker.example/']]));

        try {
            $api->send(ApiAction::GET, '/transactions');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertStringStartsWith('Unknown error response code '.$code, $exception->getMessage());
            self::assertSame($code, $exception->getStatusCode());
            self::assertSame('{"result":"x"}', $exception->getResponseBody());
        }
    }

    public function unknownStatusProvider()
    {
        return [[302], [422], [429], [500], [503]];
    }

    /** A failure of the HTTP client is reported without the access token and the API state is reset. */
    public function testClientFailure()
    {
        $fail = false;
        $client = new HttpClientStub(static function (RequestInterface $request) use (&$fail) {
            if ($fail) {
                throw new NetworkException('cURL error 28: timeout, headers: '.$request->getHeaderLine('Authorization'), $request);
            }

            return HttpClientStub::response(200, '{"result":"success"}');
        });
        $api = $this->api($client);
        $api->send(ApiAction::GET, '/transactions');
        $fail = true;

        try {
            $api->send(ApiAction::GET, '/transactions');
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'HTTP request failed: cURL error 28'), $exception->getMessage());
            self::assertFalse(strpos($exception->getMessage(), self::ACCESS_TOKEN), $exception->getMessage());
        }
        self::assertSame(0, $api->getHttpResponseCode());
        self::assertNull($api->getRequestResult());
        self::assertSame('Not supported response from Tpay server', $api->getHttpResponseMessage());
    }

    public function testDownloadReturnsTheBodyAsAStream()
    {
        $content = str_repeat("line;of;report\n", 20000);
        $client = HttpClientStub::responding(200, $content);
        $api = $this->api($client);

        $file = $api->download(ApiAction::GET, '/reports/1/files/2');

        self::assertTrue(is_resource($file));
        self::assertSame($content, stream_get_contents($file));
        self::assertSame('Bearer '.self::ACCESS_TOKEN, $client->requests[0]->getHeaderLine('Authorization'));
        self::assertSame(200, $api->getHttpResponseCode());
    }

    /** An error response with a body (e.g. JSON with the error) is not returned as the requested file. */
    public function testDownloadOfAnErrorWithBodyThrows()
    {
        $body = '{"result":"failed","errors":[{"errorCode":"report_not_found"}]}';

        try {
            $this->api(HttpClientStub::responding(404, $body))->download(ApiAction::GET, '/reports/1/files/2');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame(404, $exception->getStatusCode());
            self::assertSame($body, $exception->getResponseBody());
        }
    }

    /** An empty array is validated against the request model: required fields are reported before sending. */
    public function testEmptyFieldsAreValidatedAgainstTheRequestModel()
    {
        $client = HttpClientStub::responding(200, '{"result":"success"}');

        try {
            $this->api($client)->run(ApiAction::POST, '/transactions/TR-1/pay', [], new Pay());
            self::fail('UnexpectedValueException expected');
        } catch (UnexpectedValueException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'is required'), $exception->getMessage());
        }
        self::assertSame([], $client->requests);

        // a model without required fields accepts an empty array (e.g. a full refund)
        self::assertSame(['result' => 'success'], $this->api($client)->run(ApiAction::POST, '/transactions/TR-1/refunds', [], new Refund()));
    }

    public function testDownloadOfAnErrorWithoutBodyThrows()
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Not Found');

        $this->api(HttpClientStub::responding(404))->download(ApiAction::GET, '/reports/1/files/2');
    }

    /** The request and the response are logged as PSR-3 context with sensitive values masked. */
    public function testRequestAndResponseAreLoggedMasked()
    {
        $logger = new class () extends AbstractLogger {
            /** @var array<array{string, string, array}> */
            public $entries = [];

            public function log($level, $message, array $context = []): void
            {
                $this->entries[] = [$level, (string) $message, $context];
            }
        };
        Logger::setLogger($logger);

        try {
            $this->api(HttpClientStub::responding(200, '{"result":"success","alias":"alias_secret"}'))
                ->send(ApiAction::POST, '/blik/alias/alias_secret', ['blikToken' => '777123', 'amount' => 1.5]);
        } finally {
            Logger::disableLogging();
        }

        self::assertCount(2, $logger->entries);
        [$request, $response] = $logger->entries;
        self::assertSame(['info', 'Tpay API request'], [$request[0], $request[1]]);
        self::assertSame('https://openapi.sandbox.tpay.com/blik/alias/***', $request[2]['url']);
        self::assertSame(SensitiveDataMasker::MASK, $request[2]['headers']['Authorization']);
        self::assertSame(1.5, $request[2]['fields']['amount']);
        self::assertSame(['info', 'Tpay API response'], [$response[0], $response[1]]);
        self::assertSame(200, $response[2]['status']);
        $encoded = (string) json_encode($logger->entries);
        foreach ([self::ACCESS_TOKEN, 'alias_secret', '777123'] as $secret) {
            self::assertFalse(strpos($encoded, $secret), $secret);
        }
    }

    /** @return SendingApi */
    private function api(HttpClientStub $client)
    {
        return new SendingApi($this->token(), false, new Transport($client));
    }

    /** @return Token */
    private function token()
    {
        $token = new Token();
        $token->access_token->setValue(self::ACCESS_TOKEN);

        return $token;
    }
}

class SendingApi extends ApiAction
{
    public function send($requestMethod, $apiMethod, $fields = [], $headers = [])
    {
        return $this->sendRequest($apiMethod, $requestMethod, $fields, $headers)->getRequestResult();
    }
}
