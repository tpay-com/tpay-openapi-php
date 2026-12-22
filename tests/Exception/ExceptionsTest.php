<?php

namespace Tpay\Tests\OpenApi\Exception;

use Doctrine\Common\Cache\ArrayCache;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\AbstractLogger;
use PSX\Cache\Pool;
use RuntimeException;
use Tpay\OpenApi\Api\ApiAction;
use Tpay\OpenApi\Exception\ApiException;
use Tpay\OpenApi\Exception\TpayThrowable;
use Tpay\OpenApi\Http\NetworkException;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Manager\Manager;
use Tpay\OpenApi\Model\Fields\Transaction\Amount;
use Tpay\OpenApi\Model\Objects\Authorization\Token;
use Tpay\OpenApi\Model\Objects\RequestBody\Auth;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\CacheCertificateProvider;
use Tpay\OpenApi\Utilities\Logger;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\Tests\OpenApi\Mock\HttpClientStub;
use Tpay\Tests\OpenApi\Mock\RequestParserMock;
use UnexpectedValueException;

/**
 * Every exception thrown by the SDK implements TpayThrowable and keeps its SPL type. The SDK logs an exception
 * only where it leaves the SDK, once.
 *
 * @covers \Tpay\OpenApi\Api\ApiAction
 * @covers \Tpay\OpenApi\Utilities\TpayException
 * @covers \Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification
 */
class ExceptionsTest extends TestCase
{
    /** @var AbstractLogger */
    private $logger;

    protected function setUp(): void
    {
        $this->logger = new class () extends AbstractLogger {
            /** @var array<array{string, string}> */
            public $records = [];

            public function log($level, $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message];
            }
        };
        Logger::setLogger($this->logger);
    }

    protected function tearDown(): void
    {
        Logger::disableLogging();
    }

    /**
     * @dataProvider sdkErrorProvider
     *
     * @param string $splType
     */
    public function testEverySdkExceptionImplementsTpayThrowable(callable $error, $splType)
    {
        try {
            $error();
            self::fail('Exception expected');
        } catch (TpayThrowable $exception) {
            self::assertInstanceOf($splType, $exception);
        }
    }

    public function sdkErrorProvider()
    {
        return [
            'invalid field value' => [static function () {
                (new Amount())->setValue('abc');
            }, InvalidArgumentException::class],
            'missing required field' => [static function () {
                (new Manager())->setRequestBody(new Auth())->setFields(['scope' => 'read']);
            }, UnexpectedValueException::class],
            'API URL' => [static function () {
                ApiAction::assertApiUrl('ftp://api.tpay.com');
            }, RuntimeException::class],
            'timeouts' => [static function () {
                new Transport(null, null, null, 0);
            }, InvalidArgumentException::class],
            'path segment' => [static function () {
                ApiAction::encodePathSegment('..');
            }, TpayException::class],
        ];
    }

    public function testApiErrorIsLoggedOnceWhenItLeavesTheSdk()
    {
        $api = new ApiAction(new Token(), false, new Transport(HttpClientStub::responding(500)));

        try {
            $api->run(ApiAction::GET, '/transactions');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame('Unknown error response code 500', $exception->getMessage());
        }

        $errors = array_values(array_filter($this->logger->records, static function ($record) {
            return 'error' === $record[0];
        }));
        self::assertCount(1, $errors);
        self::assertNotFalse(strpos($errors[0][1], 'Unknown error response code 500'), $errors[0][1]);
    }

    public function testTransportErrorKeepsTheClientExceptionAsPrevious()
    {
        $client = new HttpClientStub(static function (RequestInterface $request) {
            throw new NetworkException('cURL error 7', $request);
        });

        try {
            (new Transport($client))->send('GET', 'https://api.tpay.com/transactions');
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertInstanceOf(NetworkException::class, $exception->getPrevious());
        }
    }

    /** A failed certificate download used to leave two entries (one per exception created on the way). */
    public function testFailedCertificateDownloadIsLoggedOnce()
    {
        $client = new HttpClientStub(static function (RequestInterface $request) {
            throw new NetworkException('cURL error 7', $request);
        });
        $provider = new CacheCertificateProvider(new Cache(new Pool(new ArrayCache())), null, new Transport($client));
        $header = rtrim(strtr(base64_encode('{"alg":"RS256","x5u":"https://secure.tpay.com/x509/notifications-jws.pem"}'), '+/', '-_'), '=');
        $notification = new JWSVerifiedPaymentNotification(
            $provider,
            'secret',
            true,
            new RequestParserMock('application/x-www-form-urlencoded', null, 'tr_id=1', $header.'..c2ln')
        );

        try {
            $notification->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertSame('Unable to download certificate', $exception->getMessage());
        }

        self::assertCount(1, $this->logger->records);
        self::assertSame('error', $this->logger->records[0][0]);
    }
}
