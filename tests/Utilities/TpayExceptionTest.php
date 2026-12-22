<?php

namespace Tpay\Tests\OpenApi\Utilities;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Throwable;
use Tpay\OpenApi\Exception\TpayThrowable;
use Tpay\OpenApi\Utilities\Logger;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\Tests\OpenApi\Mock\CertificateProviderMock;
use Tpay\Tests\OpenApi\Mock\RequestParserMock;

/**
 * Since 3.0.0 the exception itself logs nothing; the SDK logs only where an exception leaves it.
 *
 * @covers \Tpay\OpenApi\Utilities\TpayException
 * @covers \Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification
 */
class TpayExceptionTest extends TestCase
{
    const SECRET = 'ShopA-Secret-0123456789';

    /** @var null|resource */
    private static $privateKey;

    /** @var null|string */
    private static $certificate;

    /** @var null|false|string */
    private $ignoreArgs;

    /** @var AbstractLogger */
    private $logger;

    protected function setUp(): void
    {
        self::resetLogger();
        $this->logger = new class () extends AbstractLogger {
            /** @var array<string> */
            public $records = [];

            /** The exception from the context is rendered with its trace, as a logger might do. */
            public function log($level, $message, array $context = []): void
            {
                $exception = isset($context['exception']) ? $context['exception'] : null;
                $this->records[] = $message.($exception instanceof Throwable ? ' '.$exception->getTraceAsString() : '');
            }
        };
        Logger::setLogger($this->logger);
        // PHP < 7.4 always records arguments; on 7.4+ this is the PHP default without php.ini (and php.ini-development).
        $this->ignoreArgs = ini_get('zend.exception_ignore_args');
        if (false !== $this->ignoreArgs) {
            ini_set('zend.exception_ignore_args', '0');
        }
    }

    protected function tearDown(): void
    {
        if (false !== $this->ignoreArgs && null !== $this->ignoreArgs) {
            ini_set('zend.exception_ignore_args', (string) $this->ignoreArgs);
        }
        self::resetLogger();
    }

    /** A TpayException is a plain exception: creating it logs nothing and the message is kept as given. */
    public function testExceptionIsNotLoggedWhenCreated()
    {
        try {
            $this->throwWithSecretArgument(self::SECRET);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertSame('test', $exception->getMessage());
            self::assertSame(0, $exception->getCode());
            self::assertInstanceOf(TpayThrowable::class, $exception);
        }

        self::assertSame([], $this->logger->records);
    }

    public function testPreviousExceptionIsKept()
    {
        $previous = new RuntimeException('cause');
        $exception = new TpayException('test', 5, $previous);

        self::assertSame($previous, $exception->getPrevious());
        self::assertSame(5, $exception->getCode());
    }

    public function testMd5MismatchDoesNotLogMerchantSecret()
    {
        // a correctly signed BasicPayment of ANOTHER merchant (md5sum computed with another secret)
        $data = [
            'id' => '2020',
            'tr_id' => 'TR-BBB-1X',
            'tr_date' => '2026-12-15 10:00:00',
            'tr_desc' => 'Order 1',
            'tr_crc' => 'o1',
            'tr_amount' => '10.00',
            'tr_paid' => '10.00',
            'tr_status' => 'TRUE',
            'tr_error' => 'none',
            'tr_email' => 'payer@example.com',
            'md5sum' => md5('2020TR-BBB-1X10.00o1ShopB-Secret'),
        ];
        $payload = http_build_query($data);
        $notification = new JWSVerifiedPaymentNotification(
            new CertificateProviderMock(self::certificate()),
            self::SECRET,
            true,
            new RequestParserMock('application/x-www-form-urlencoded', $data, $payload, self::sign($payload))
        );

        try {
            $notification->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'MD5 checksum is invalid'), $exception->getMessage());
        }

        $this->assertSecretIsNotLogged();
    }

    public function testInvalidConstructorArgumentDoesNotLogMerchantSecret()
    {
        try {
            new JWSVerifiedPaymentNotification(
                new CertificateProviderMock(self::certificate()),
                self::SECRET,
                true,
                null,
                'not-a-merchant-id'
            );
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'Merchant id must be a positive integer'));
        }

        // thrown straight to the caller, never logged by the SDK
        self::assertSame([], $this->logger->records);
    }

    /**
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @param string $secret
     *
     * @throws TpayException
     */
    private function throwWithSecretArgument($secret)
    {
        throw new TpayException('test');
    }

    private function assertSecretIsNotLogged()
    {
        self::assertNotSame([], $this->logger->records);
        foreach ($this->logger->records as $record) {
            self::assertFalse(strpos($record, substr(self::SECRET, 0, 15)), $record);
            self::assertFalse(strpos($record, substr(self::SECRET, 0, 8)), $record);
        }
    }

    private static function resetLogger()
    {
        Logger::disableLogging();
    }

    /** @return string */
    private static function certificate()
    {
        if (null === self::$certificate) {
            $privateKey = self::privateKey();
            $csr = openssl_csr_new([], $privateKey);
            $cert = openssl_csr_sign($csr, null, $privateKey, 365);
            openssl_x509_export($cert, $pem);
            self::$certificate = $pem;
        }

        return self::$certificate;
    }

    private static function privateKey()
    {
        if (null === self::$privateKey) {
            self::$privateKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        }

        return self::$privateKey;
    }

    /**
     * @param string $payload
     *
     * @return string
     */
    private static function sign($payload)
    {
        $encode = function ($value) {
            return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        };
        $header = $encode((string) json_encode(['alg' => 'RS256', 'x5u' => 'https://secure.tpay.com/x509/notifications-jws.pem']));
        $signature = '';
        openssl_sign($header.'.'.$encode($payload), $signature, self::privateKey(), OPENSSL_ALGO_SHA256);

        return $header.'..'.$encode($signature);
    }
}
