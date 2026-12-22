<?php

namespace Tpay\Tests\OpenApi\Webhook;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment;
use Tpay\OpenApi\Utilities\CertificateProvider;
use Tpay\OpenApi\Utilities\phpseclib\File\X509;
use Tpay\OpenApi\Utilities\RequestParser;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\Tests\OpenApi\Mock\RequestParserMock;

/**
 * Validation of the x5u header and exception messages for unsigned or invalid requests.
 *
 * @covers \Tpay\OpenApi\Utilities\RequestParser
 * @covers \Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification
 */
class JWSHardeningTest extends TestCase
{
    const SECRET = '1234567890';
    const XSS = '<script>alert(1)</script>';

    /** @var null|resource */
    private static $privateKey;

    /** @var null|string */
    private static $certificate;

    /**
     * @dataProvider maliciousX5uProvider
     *
     * @param mixed $x5u
     * @param bool  $productionMode
     */
    public function testMaliciousX5uIsRejectedBeforeAnyDownload($x5u, $productionMode)
    {
        $provider = $this->spyProvider();
        $payload = 'tr_id=TR-1&id=1';
        $notification = new JWSVerifiedPaymentNotification(
            $provider,
            self::SECRET,
            $productionMode,
            new RequestParserMock('application/x-www-form-urlencoded', ['tr_id' => 'TR-1'], $payload, $this->sign($payload, $x5u))
        );

        try {
            $notification->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'Wrong x5u url'), $exception->getMessage());
        }
        self::assertSame([], $provider->calls);
    }

    public function maliciousX5uProvider()
    {
        return [
            'attacker domain with Tpay prefix' => ['https://secure.tpay.com.attacker.invalid/x509/notifications-jws.pem', true],
            'attacker domain with sandbox prefix' => ['https://secure.sandbox.tpay.com.attacker.invalid/x509/notifications-jws.pem', false],
            'cache busting query' => ['https://secure.tpay.com/x509/notifications-jws.pem?r=1', true],
            'fragment' => ['https://secure.tpay.com/x509/notifications-jws.pem#a', true],
            'user info' => ['https://secure.tpay.com@attacker.invalid/x509/notifications-jws.pem', true],
            'credentials' => ['https://user:pass@secure.tpay.com/x509/notifications-jws.pem', true],
            'port' => ['https://secure.tpay.com:8443/x509/notifications-jws.pem', true],
            'plain http' => ['http://secure.tpay.com/x509/notifications-jws.pem', true],
            'encoded dot segments' => ['https://secure.tpay.com/x509/%2e%2e/notifications-jws.pem', true],
            'backslash' => ['https://secure.tpay.com\\@attacker.invalid/x509/a.pem', true],
            'whitespace' => ["https://secure.tpay.com/x509/a.pem\n", true],
            'uppercase host' => ['https://SECURE.TPAY.COM/x509/notifications-jws.pem', true],
            'sandbox url in production mode' => ['https://secure.sandbox.tpay.com/x509/notifications-jws.pem', true],
            'production url in sandbox mode' => ['https://secure.tpay.com/x509/notifications-jws.pem', false],
            'not a string' => [['https://secure.tpay.com/x509/notifications-jws.pem'], true],
            'encoded slash' => ['https://secure.tpay.com/x509/a%2Fnotifications-jws.pem', true],
            'text before the url' => ['https://attacker.invalid/?https://secure.tpay.com/x509/notifications-jws.pem', true],
            'host with a wildcard character' => ['https://secureXtpay.com/x509/notifications-jws.pem', true],
            'host only' => ['https://secure.tpay.com', true],
            'empty path' => ['https://secure.tpay.com/', true],
            // one accepted URL per certificate: /x509/<file>.pem only (CL-26-010, CL-26-011)
            'dot segment' => ['https://secure.tpay.com/x509/./notifications-jws.pem', true],
            'dot-dot segment' => ['https://secure.tpay.com/x509/a1/../notifications-jws.pem', true],
            'dot-dot segment (sandbox)' => ['https://secure.sandbox.tpay.com/x509/a1/../notifications-jws.pem', false],
            'double slash before the path' => ['https://secure.tpay.com//x509/notifications-jws.pem', true],
            'double slash in the path' => ['https://secure.tpay.com/x509//notifications-jws.pem', true],
            'subdirectory' => ['https://secure.tpay.com/x509/2027/notifications-jws.pem', true],
            'file name starting with a dot' => ['https://secure.tpay.com/x509/..pem', true],
            'other directory' => ['https://secure.tpay.com/certs/2027/notifications-jws.pem', true],
            'other extension' => ['https://secure.tpay.com/x509/notifications-jws.crt', true],
            'no extension' => ['https://secure.sandbox.tpay.com/jws', false],
            'directory only' => ['https://secure.tpay.com/x509/', true],
        ];
    }

    /**
     * @dataProvider validX5uProvider
     *
     * @param string $x5u
     * @param bool   $productionMode
     */
    public function testValidX5uIsAccepted($x5u, $productionMode)
    {
        $provider = $this->spyProvider();
        $data = [
            'id' => '1010',
            'tr_id' => 'TR-1',
            'tr_date' => '2024-12-10 09:27:59',
            'tr_crc' => 'crc',
            'tr_amount' => '10.00',
            'tr_paid' => '10.00',
            'tr_desc' => 'Order',
            'tr_status' => 'TRUE',
            'tr_error' => 'none',
            'tr_email' => 'test@example.com',
            'test_mode' => '0',
        ];
        $data['md5sum'] = md5($data['id'].$data['tr_id'].$data['tr_amount'].$data['tr_crc'].self::SECRET);
        $payload = http_build_query($data);
        $notification = new JWSVerifiedPaymentNotification(
            $provider,
            self::SECRET,
            $productionMode,
            new RequestParserMock('application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, $x5u))
        );

        self::assertInstanceOf(BasicPayment::class, $notification->getNotification());
        self::assertSame([[$x5u, $productionMode]], $provider->calls);
    }

    public function validX5uProvider()
    {
        return [
            'production' => ['https://secure.tpay.com/x509/notifications-jws.pem', true],
            'sandbox' => ['https://secure.sandbox.tpay.com/x509/notifications-jws.pem', false],
            'file name after a certificate rotation' => ['https://secure.tpay.com/x509/notifications-jws_2027-01.v2.pem', true],
            'file name after a certificate rotation (sandbox)' => ['https://secure.sandbox.tpay.com/x509/a1.pem', false],
        ];
    }

    /**
     * An unsigned request is rejected on the missing signature, before its body is parsed.
     *
     * @dataProvider unsignedPayloadProvider
     */
    public function testUnsignedRequestIsRejectedBeforeParsing(array $data)
    {
        $notification = new JWSVerifiedPaymentNotification(
            $this->spyProvider(),
            self::SECRET,
            true,
            new RequestParserMock('application/x-www-form-urlencoded', $data, http_build_query($data), null)
        );

        try {
            $notification->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'Missing JSW header'), $exception->getMessage());
            self::assertFalse(strpos($exception->getMessage(), '<script>'));
        }
    }

    public function unsignedPayloadProvider()
    {
        return [
            'unknown type' => [['type' => self::XSS, 'data' => []]],
            'unknown event' => [['event' => self::XSS, 'msg_value' => []]],
            'no data' => [['type' => 'tokenization', 'x' => self::XSS]],
            'unknown payload' => [['x' => self::XSS]],
            'type as array' => [['type' => [self::XSS], 'data' => []]],
            'event as array' => [['event' => [self::XSS], 'msg_value' => []]],
        ];
    }

    /**
     * A JWS with a detached payload has exactly three segments: header..signature.
     *
     * @dataProvider segmentCountProvider
     */
    public function testJwsWithoutExactlyThreeSegmentsIsRejected(callable $jws)
    {
        $payload = 'tr_id=TR-1&id=1';
        $provider = $this->spyProvider();
        $notification = new JWSVerifiedPaymentNotification(
            $provider,
            self::SECRET,
            true,
            new RequestParserMock('application/x-www-form-urlencoded', null, $payload, $jws($this->sign($payload, 'https://secure.tpay.com/x509/notifications-jws.pem')))
        );

        try {
            $notification->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertSame('Invalid JWS header', $exception->getMessage());
        }
        self::assertSame([], $provider->calls);
    }

    public function segmentCountProvider()
    {
        return [
            'four segments' => [static function ($jws) {
                return $jws.'.extra';
            }],
            'two segments' => [static function ($jws) {
                return str_replace('..', '.', $jws);
            }],
        ];
    }

    /**
     * Values of a request are never reflected in exception messages, even after the JWS check.
     *
     * @dataProvider unsignedPayloadProvider
     */
    public function testRequestValuesAreNotReflectedInExceptions(array $data)
    {
        $payload = http_build_query($data);
        $notification = new JWSVerifiedPaymentNotification(
            $this->spyProvider(),
            self::SECRET,
            true,
            new RequestParserMock('application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, 'https://secure.tpay.com/x509/notifications-jws.pem'))
        );

        try {
            $notification->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertFalse(strpos($exception->getMessage(), '<script>'), $exception->getMessage());
            self::assertFalse(strpos($exception->getMessage(), 'alert(1)'), $exception->getMessage());
        }
    }

    /**
     * Invalid field values of a signed notification end as TpayException, which integrations catch, instead of
     * an exception of another type (HTTP 500 and retries of the notification).
     */
    public function testInvalidFieldValueOfASignedNotificationIsATpayException()
    {
        $data = ['id' => '1010', 'tr_id' => 'TR-1', 'tr_amount' => '10.00', 'tr_crc' => 'crc', 'test_mode' => '7', 'md5sum' => 'x'];
        $payload = http_build_query($data);
        $notification = new JWSVerifiedPaymentNotification(
            $this->spyProvider(),
            self::SECRET,
            true,
            new RequestParserMock('application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, 'https://secure.tpay.com/x509/notifications-jws.pem'))
        );

        try {
            $notification->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertSame('Invalid notification data', $exception->getMessage());
            self::assertInstanceOf(InvalidArgumentException::class, $exception->getPrevious());
        }
    }

    /** RequestParser does not reflect an invalid JSON body. */
    public function testInvalidJsonBodyIsNotReflected()
    {
        $previousContentType = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : null;
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $parser = new RequestParser();
        $rawBody = new ReflectionProperty(RequestParser::class, 'rawBody');
        if (PHP_VERSION_ID < 80100) {
            $rawBody->setAccessible(true); // no effect (and deprecated in 8.5) since PHP 8.1
        }
        $rawBody->setValue($parser, self::XSS."\xFF");

        try {
            $parser->getParsedContent();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'Invalid JSON body'));
            self::assertFalse(strpos($exception->getMessage(), '<script>'), $exception->getMessage());
            self::assertFalse(strpos($exception->getMessage(), "\xFF"));
        } finally {
            if (null === $previousContentType) {
                unset($_SERVER['CONTENT_TYPE']);
            } else {
                $_SERVER['CONTENT_TYPE'] = $previousContentType;
            }
        }
    }

    private function spyProvider()
    {
        $certificate = $this->certificate();

        return new class ($certificate) implements CertificateProvider {
            /** @var array<array<string>> */
            public $calls = [];

            /** @var string */
            private $certificate;

            public function __construct($certificate)
            {
                $this->certificate = $certificate;
            }

            public function provide(string $certificatePath, bool $productionMode)
            {
                $this->calls[] = [$certificatePath, $productionMode];
                $x509 = new X509();
                $x509->loadX509($this->certificate);

                return $x509;
            }
        };
    }

    /** @return string */
    private function certificate()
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
            self::$privateKey = openssl_pkey_new([
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ]);
        }

        return self::$privateKey;
    }

    /**
     * @param string $payload
     * @param mixed  $x5u
     *
     * @return string
     */
    private function sign($payload, $x5u)
    {
        $headers = self::encode((string) json_encode(['alg' => 'RS256', 'x5u' => $x5u]));
        $signature = '';
        openssl_sign($headers.'.'.self::encode($payload), $signature, self::privateKey(), OPENSSL_ALGO_SHA256);

        return $headers.'..'.self::encode($signature);
    }

    /**
     * @param string $value
     *
     * @return string
     */
    private static function encode($value)
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
