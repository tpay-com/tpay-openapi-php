<?php

namespace Tpay\Tests\OpenApi\Webhook;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasRegister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUnregister;
use Tpay\OpenApi\Model\Objects\NotificationBody\MarketplaceTransaction;
use Tpay\OpenApi\Model\Objects\NotificationBody\Tokenization;
use Tpay\OpenApi\Model\Objects\Objects;
use Tpay\OpenApi\Utilities\CertificateProvider;
use Tpay\OpenApi\Utilities\phpseclib\File\X509;
use Tpay\OpenApi\Utilities\RequestParser;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\OpenApi\Webhook\NotificationOwnershipVerifierInterface;

/**
 * The notification is parsed only from the signed raw body, whatever the Content-Type and $_POST.
 *
 * Uses the real RequestParser (not RequestParserMock): $_SERVER / $_POST are set like PHP does it and the raw body
 * (php://input) is set in the private RequestParser::$rawBody.
 *
 * @covers \Tpay\OpenApi\Utilities\RequestParser
 * @covers \Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification
 */
class JWSSignedBodyTest extends TestCase
{
    const SECRET = 'ShopA-Secret-0123456789';
    const MERCHANT_ID = 1010;
    const X5U = 'https://secure.tpay.com/x509/notifications-jws.pem';

    /** @var null|resource */
    private static $privateKey;

    /** @var null|string */
    private static $certificate;

    /** @var array<string, mixed> */
    private $serverBackup;

    /** @var array<string, mixed> */
    private $postBackup;

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
        $this->postBackup = $_POST;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
        $_POST = $this->postBackup;
    }

    /**
     * A signed JSON body sent as application/x-www-form-urlencoded is parsed as JSON (MarketplaceTransaction)
     * and rejected by the default ownership verifier.
     */
    public function testSignedJsonBodySentAsFormIsNotReadAsForm()
    {
        $body = $this->injectedJsonBody('&event=ALIAS_UNREGISTER&id=1010&msg_value[value]=victim_user_alias_77&msg_value[type]=UID&z=');

        try {
            $notification = $this->notification('application/x-www-form-urlencoded', $body, self::formPost($body))->getNotification();
            self::fail('TpayException expected, got '.get_class($notification));
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'MarketplaceTransaction does not contain merchant-bound data'), $exception->getMessage());
        }
    }

    /** The same request with an accepting ownership verifier: the result comes from the signed JSON, never from the form view. */
    public function testSignedJsonBodySentAsFormIsParsedAsJson()
    {
        $body = $this->injectedJsonBody('&event=ALIAS_REGISTER&id=1010&msg_value[value]=x_1&msg_value[type]=UID&z=');

        $notification = $this->notification('application/x-www-form-urlencoded', $body, self::formPost($body), $this->acceptingVerifier())
            ->getNotification();

        self::assertInstanceOf(MarketplaceTransaction::class, $notification);
        self::assertNotInstanceOf(BlikAliasRegister::class, $notification);
    }

    /** Form fields inside a signed JSON body never produce a BasicPayment. */
    public function testSignedJsonBodyCannotBecomeBasicPayment()
    {
        $md5 = md5('1010TR-FORGED-1X999.00order_555'.self::SECRET);
        $body = $this->injectedJsonBody(
            '&id=1010&tr_id=TR-FORGED-1X&tr_crc=order_555&tr_amount=999.00&tr_paid=999.00&tr_status=TRUE&tr_error=none&md5sum='.$md5.'&z='
        );

        try {
            $notification = $this->notification('application/x-www-form-urlencoded', $body, self::formPost($body))->getNotification();
            self::fail('TpayException expected, got '.get_class($notification));
        } catch (TpayException $exception) {
            self::assertFalse(strpos($exception->getMessage(), 'BasicPayment'), $exception->getMessage());
        }
    }

    /**
     * multipart/form-data: PHP does not expose the body in php://input (empty string) and fills $_POST from the parts.
     */
    public function testMultipartFormDataIsRejected()
    {
        $post = ['id' => '1010', 'event' => 'ALIAS_UNREGISTER', 'msg_value' => ['value' => 'anything', 'type' => 'UID']];

        $this->expectException(TpayException::class);

        $this->notification('multipart/form-data; boundary=----x', '', $post)->getNotification();
    }

    /** A signature over an empty body is never accepted, whatever the Content-Type and $_POST. */
    public function testSignedEmptyBodyIsRejected()
    {
        $post = ['id' => '1010', 'event' => 'ALIAS_REGISTER', 'msg_value' => ['value' => 'anything', 'type' => 'UID', 'expirationDate' => '2030-01-01 00:00:00']];

        try {
            $this->notification('application/x-www-form-urlencoded', '', $post)->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'Empty notification body'), $exception->getMessage());
        }
    }

    /** RequestParser::getParsedContent() returns the parsed signed body, independently of $_POST. */
    public function testParsedContentIgnoresPost()
    {
        $body = 'id=1010&tr_id=TR-1&tr_amount=10.00';

        $original = $this->parser('application/x-www-form-urlencoded', $body, self::formPost($body))->getParsedContent();
        $withEmptyPost = $this->parser('application/x-www-form-urlencoded', $body, [])->getParsedContent();
        $withForgedPost = $this->parser('application/x-www-form-urlencoded', $body, ['id' => '1', 'tr_id' => 'TR-FORGED', 'tr_paid' => '999.00'])->getParsedContent();

        self::assertSame(['id' => '1010', 'tr_id' => 'TR-1', 'tr_amount' => '10.00'], $original);
        self::assertSame($original, $withEmptyPost);
        self::assertSame($original, $withForgedPost);
    }

    /**
     * @dataProvider invalidBodyProvider
     *
     * @param string $contentType
     * @param string $body
     */
    public function testParserRejectsInvalidBodies($contentType, $body)
    {
        $this->expectException(TpayException::class);

        $this->parser($contentType, $body, ['tr_id' => 'TR-1'])->getParsedContent();
    }

    public function invalidBodyProvider()
    {
        return [
            'empty form' => ['application/x-www-form-urlencoded', ''],
            'empty json' => ['application/json', ''],
            'multipart' => ['multipart/form-data; boundary=x', "--x\r\nContent-Disposition: form-data; name=\"tr_id\"\r\n\r\nTR-1\r\n--x--"],
            'json list' => ['application/json', '[{"tr_id":"TR-1"}]'],
            'json list declared as form' => ['application/x-www-form-urlencoded', '[{"tr_id":"TR-1"}]'],
            'broken json declared as form' => ['application/x-www-form-urlencoded', '{"tr_id":"TR-1"&a=b'],
            'form declared as json' => ['application/json', 'tr_id=TR-1'],
        ];
    }

    /**
     * Backward compatibility with real Tpay notifications: BasicPayment / BLIK as a form, JSON types as JSON
     * (also with a missing or generic Content-Type, the format comes from the signed body).
     *
     * @dataProvider validNotificationProvider
     *
     * @param string $contentType
     * @param string $body
     * @param string $expectedClass
     */
    public function testValidNotificationsAreAccepted($contentType, $body, $expectedClass)
    {
        // $_POST as PHP fills it (only for form requests); it must not matter for the result
        $post = 0 === strpos($contentType, 'application/x-www-form-urlencoded') ? self::formPost($body) : [];

        $notification = $this->notification($contentType, $body, $post, $this->acceptingVerifier())->getNotification();

        self::assertInstanceOf($expectedClass, $notification);
    }

    public function validNotificationProvider()
    {
        $basicPayment = http_build_query([
            'id' => '1010',
            'tr_id' => 'TR-1234-89012345678901234567890',
            'tr_date' => '2024-12-10 09:27:59',
            'tr_crc' => 'order_555',
            'tr_amount' => '144.69',
            'tr_paid' => '144.69',
            'tr_desc' => 'Order #123456',
            'tr_status' => 'TRUE',
            'tr_error' => 'none',
            'tr_email' => 'test@example.com',
            'md5sum' => md5('1010TR-1234-89012345678901234567890144.69order_555'.self::SECRET),
            'test_mode' => '0',
        ]);
        $blik = ['id' => '1010', 'event' => 'ALIAS_UNREGISTER', 'msg_value' => ['value' => 'user_unique_alias_123', 'type' => 'UID']];
        $tokenization = json_encode([
            'type' => 'tokenization',
            'data' => [
                'tokenizationId' => 'TO-1234-890123456789012345678901234567890123456789012345678901234',
                'token' => '1234567890123456789012345678901234567890123456789012345678901234',
                'cardBrand' => 'Mastercard',
                'cardTail' => '1111',
                'tokenExpiryDate' => '0625',
            ],
        ]);

        return [
            'BasicPayment form' => ['application/x-www-form-urlencoded', $basicPayment, BasicPayment::class],
            'BasicPayment form with charset' => ['application/x-www-form-urlencoded; charset=UTF-8', $basicPayment, BasicPayment::class],
            'BLIK alias form' => ['application/x-www-form-urlencoded', http_build_query($blik), BlikAliasUnregister::class],
            'BLIK alias json' => ['application/json', (string) json_encode($blik), BlikAliasUnregister::class],
            'tokenization json' => ['application/json; charset=utf-8', (string) $tokenization, Tokenization::class],
            'tokenization json without content type' => ['', (string) $tokenization, Tokenization::class],
            'tokenization pretty-printed json' => ['application/json', "\n  ".json_encode(json_decode((string) $tokenization), JSON_PRETTY_PRINT), Tokenization::class],
        ];
    }

    /**
     * Signed JSON body (marketplace_transaction) with the given text in the description.
     *
     * @param string $injection
     *
     * @return string
     */
    private function injectedJsonBody($injection)
    {
        return (string) json_encode([
            'type' => 'marketplace_transaction',
            'data' => [
                'transactionId' => 'TR-B',
                'transactionTitle' => 'TR-B',
                'transactionAmount' => '10.00',
                'transactionPaidAmount' => '10.00',
                'transactionStatus' => 'correct',
                'transactionHiddenDescription' => 'SUB-500',
                'payerEmail' => 'payer@example.com',
                'transactionDate' => '2026-12-15 10:00:00',
                'transactionDescription' => 'x'.$injection,
            ],
        ], JSON_UNESCAPED_SLASHES);
    }

    /**
     * $_POST as PHP builds it for an application/x-www-form-urlencoded request with this raw body.
     *
     * @param string $body
     *
     * @return array<string, mixed>
     */
    private static function formPost($body)
    {
        $post = [];
        parse_str($body, $post);

        return $post;
    }

    /**
     * @param string               $contentType
     * @param string               $rawBody     bytes of php://input (signed)
     * @param array<string, mixed> $post        $_POST as PHP fills it
     *
     * @return RequestParser
     */
    private function parser($contentType, $rawBody, array $post)
    {
        $_SERVER['CONTENT_TYPE'] = $contentType;
        $_SERVER['HTTP_X_JWS_SIGNATURE'] = $this->sign($rawBody);
        $_POST = $post;

        $parser = new RequestParser();
        $property = new ReflectionProperty(RequestParser::class, 'rawBody');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true); // no effect (and deprecated in 8.5) since PHP 8.1
        }
        $property->setValue($parser, $rawBody);

        return $parser;
    }

    /**
     * @param string               $contentType
     * @param string               $rawBody
     * @param array<string, mixed> $post
     *
     * @return JWSVerifiedPaymentNotification
     */
    private function notification($contentType, $rawBody, array $post, ?NotificationOwnershipVerifierInterface $verifier = null)
    {
        return new JWSVerifiedPaymentNotification(
            $this->certificateProvider(),
            self::SECRET,
            true,
            $this->parser($contentType, $rawBody, $post),
            self::MERCHANT_ID,
            $verifier
        );
    }

    /** @return NotificationOwnershipVerifierInterface */
    private function acceptingVerifier()
    {
        return new class () implements NotificationOwnershipVerifierInterface {
            public function verify(Objects $notification, ?int $merchantId)
            {
                return true;
            }
        };
    }

    /** @return CertificateProvider */
    private function certificateProvider()
    {
        $certificate = $this->certificate();

        return new class ($certificate) implements CertificateProvider {
            /** @var string */
            private $certificate;

            public function __construct($certificate)
            {
                $this->certificate = $certificate;
            }

            public function provide(string $certificatePath, bool $productionMode)
            {
                $x509 = new X509();
                $x509->loadX509($this->certificate);

                return $x509;
            }
        };
    }

    /**
     * Detached-payload JWS (header..signature) over $payload, like the Tpay X-JWS-Signature header.
     *
     * @param string $payload
     *
     * @return string
     */
    private function sign($payload)
    {
        $header = self::encode((string) json_encode(['alg' => 'RS256', 'x5u' => self::X5U]));
        $signature = '';
        openssl_sign($header.'.'.self::encode($payload), $signature, self::privateKey(), OPENSSL_ALGO_SHA256);

        return $header.'..'.self::encode($signature);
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
}
