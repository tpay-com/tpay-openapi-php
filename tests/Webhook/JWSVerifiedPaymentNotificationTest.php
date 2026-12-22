<?php

namespace Tpay\Tests\OpenApi\Webhook;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasExpired;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasRegister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUnregister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUpdated;
use Tpay\OpenApi\Model\Objects\NotificationBody\MarketplaceTransaction;
use Tpay\OpenApi\Model\Objects\NotificationBody\Recurring;
use Tpay\OpenApi\Model\Objects\NotificationBody\Tokenization;
use Tpay\OpenApi\Model\Objects\NotificationBody\TokenUpdate;
use Tpay\OpenApi\Model\Objects\Objects;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\DefaultNotificationOwnershipVerifier;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\OpenApi\Webhook\NotificationOwnershipVerifierInterface;
use Tpay\Tests\OpenApi\Mock\CertificateProviderMock;
use Tpay\Tests\OpenApi\Mock\RequestParserMock;

class JWSVerifiedPaymentNotificationTest extends TestCase
{
    const CORRECT_CODE = '1234567890';
    const INVALID_CODE = '0987654321';
    const MERCHANT_ID = 12345;
    const OTHER_MERCHANT_ID = 99999;

    static private $x509 = null;
    static private $privateKey = null;

    /**
     * @dataProvider positiveValidationProvider
     *
     * @param mixed $contentType
     * @param mixed $data
     * @param mixed $payload
     * @param mixed $signature
     * @param mixed $secret
     * @param mixed $productionMode
     * @param mixed $expectedClass
     * @param mixed $fieldName
     * @param mixed $fieldValue
     * @param mixed $merchantId
     * @param mixed $verifierResult
     */
    public function testPositiveValidationCases($contentType, $data, $payload, $signature, $secret, $productionMode, $expectedClass, $fieldName, $fieldValue, $merchantId = null, $verifierResult = null)
    {
        $requestMock = new RequestParserMock($contentType, $data, $payload, $signature);
        $certificateMock = $this->getCertificateMock();

        $notification = new JWSVerifiedPaymentNotification(
            $certificateMock,
            $secret,
            $productionMode,
            $requestMock,
            $merchantId,
            null === $verifierResult ? null : $this->verifier($verifierResult)
        );

        $notificationObject = $notification->getNotification();

        $this->assertInstanceOf($expectedClass, $notificationObject);

        $field = $notificationObject->{$fieldName};
        $this->assertEquals($field->getValue(), $fieldValue);
    }

    /**
     * @dataProvider negativeValidationProvider
     *
     * @param mixed $contentType
     * @param mixed $data
     * @param mixed $payload
     * @param mixed $signature
     * @param mixed $secret
     * @param mixed $productionMode
     */
    public function testNegativeValidationCases($contentType, $data, $payload, $signature, $secret, $productionMode)
    {
        $this->expectException(TpayException::class);

        $requestMock = new RequestParserMock($contentType, $data, $payload, $signature);
        $certificateMock = $this->getCertificateMock();

        // Merchant binding is configured to accept, so these cases can only fail on parsing / JWS verification.
        $notification = new JWSVerifiedPaymentNotification($certificateMock, $secret, $productionMode, $requestMock, self::MERCHANT_ID, $this->verifier(true));

        $notification->getNotification();
    }

    // ---------------------------------------------------------------------------------------------
    // Merchant binding of JWS notifications
    // ---------------------------------------------------------------------------------------------

    /**
     * @dataProvider allNotificationTypesProvider
     *
     * @param string $expectedClass
     * @param string $contentType
     * @param array  $data
     * @param string $payload
     */
    public function testCorrectNotificationOfEveryTypePassesStrictVerification($expectedClass, $contentType, $data, $payload)
    {
        $verifier = $this->verifier(true);
        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID,
            $verifier
        );

        $result = $notification->getNotification();

        $this->assertInstanceOf($expectedClass, $result);
        if ($result instanceof BlikAliasRegister || $result instanceof BlikAliasUnregister || $result instanceof BlikAliasUpdated || $result instanceof BlikAliasExpired) {
            $this->assertSame(self::MERCHANT_ID, $result->id->getValue());
            $this->assertSame(0, $verifier->calls, 'BLIK alias notifications are bound by merchant id, not by the verifier');
        } elseif ($result instanceof BasicPayment) {
            $this->assertSame(0, $verifier->calls, 'BasicPayment is bound by md5sum, not by the verifier');
        } else {
            $this->assertSame(1, $verifier->calls);
            $this->assertSame($result, $verifier->lastNotification);
            $this->assertSame(self::MERCHANT_ID, $verifier->lastMerchantId);
        }
    }

    /**
     * Notification issued for another merchant (other secret and/or other seller id).
     *
     * @dataProvider allNotificationTypesProvider
     *
     * @param string $expectedClass
     * @param string $contentType
     * @param array  $data
     * @param string $payload
     */
    public function testNotificationOfEveryTypeFromOtherMerchantIsRejected($expectedClass, $contentType, $data, $payload)
    {
        [$data, $payload] = $this->asOtherMerchant($expectedClass, $contentType, $data, $payload);

        // the ownership verifier stands for a check with this shop's credentials, e.g. GET /recurring/{id}
        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID,
            $this->verifier(false)
        );

        try {
            $notification->getNotification();
            $this->fail('Notification of another merchant was accepted: '.$expectedClass);
        } catch (TpayException $exception) {
            // must be rejected by the merchant binding, not by an unrelated parsing / signature error
            $this->assertSame(
                1,
                preg_match('/MD5 checksum is invalid|merchant id does not match|rejected by the ownership verifier/', $exception->getMessage()),
                $exception->getMessage()
            );
        }
    }

    /**
     * Notification types without merchant-bound data are rejected unless ownership is verified out-of-band.
     *
     * @dataProvider allNotificationTypesProvider
     *
     * @param string $expectedClass
     * @param string $contentType
     * @param array  $data
     * @param string $payload
     */
    public function testNotificationWithoutMerchantBindingIsRejectedWithoutOwnershipVerifier($expectedClass, $contentType, $data, $payload)
    {
        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID
        );

        if (in_array($expectedClass, [BasicPayment::class, BlikAliasRegister::class, BlikAliasUnregister::class, BlikAliasUpdated::class, BlikAliasExpired::class], true)) {
            // bound by md5sum / merchant id - no verifier needed
            $this->assertInstanceOf($expectedClass, $notification->getNotification());

            return;
        }

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('does not contain merchant-bound data');

        $notification->getNotification();
    }

    /**
     * @dataProvider allNotificationTypesProvider
     *
     * @param string $expectedClass
     * @param string $contentType
     * @param array  $data
     * @param string $payload
     */
    public function testNotificationIsRejectedWithWrongMerchantSecret($expectedClass, $contentType, $data, $payload)
    {
        if (BasicPayment::class !== $expectedClass) {
            // Only BasicPayment carries a secret-based checksum; other types are covered by merchant id / verifier tests.
            $this->assertTrue(true);

            return;
        }

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('MD5 checksum is invalid');

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::INVALID_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID
        );

        $notification->getNotification();
    }

    public function testDefaultOwnershipVerifierIsInstantiatedWhenNoneIsPassed()
    {
        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock('application/json', [], '', ''),
            self::MERCHANT_ID
        );
        $property = new ReflectionProperty(JWSVerifiedPaymentNotification::class, 'ownershipVerifier');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true); // no effect (and deprecated in 8.5) since PHP 8.1
        }

        $this->assertInstanceOf(DefaultNotificationOwnershipVerifier::class, $property->getValue($notification));
    }

    /**
     * Default verifier (used when null is passed) rejects the 4 types without merchant-bound data
     * and tells the integrator to pass its own verifier.
     *
     * @dataProvider allNotificationTypesProvider
     *
     * @param string $expectedClass
     * @param string $contentType
     * @param array  $data
     * @param string $payload
     */
    public function testDefaultOwnershipVerifierRejectsTypesWithoutMerchantBinding($expectedClass, $contentType, $data, $payload)
    {
        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID,
            null
        );

        if (in_array($expectedClass, [Tokenization::class, TokenUpdate::class, MarketplaceTransaction::class, Recurring::class], true)) {
            try {
                $notification->getNotification();
                $this->fail('Default ownership verifier accepted '.$expectedClass);
            } catch (TpayException $exception) {
                $this->assertNotFalse(strpos($exception->getMessage(), 'does not contain merchant-bound data'), $exception->getMessage());
                $this->assertNotFalse(strpos($exception->getMessage(), 'NotificationOwnershipVerifierInterface'), $exception->getMessage());
            }

            return;
        }

        // BasicPayment / BlikAlias* are bound by md5sum / merchant id - the default verifier is not involved
        $this->assertInstanceOf($expectedClass, $notification->getNotification());
    }

    public function testDefaultOwnershipVerifierAlwaysThrows()
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('does not contain merchant-bound data');

        (new DefaultNotificationOwnershipVerifier())->verify(new Recurring(), self::MERCHANT_ID);
    }

    public function testOwnVerifierReplacesDefaultAndAcceptsTypeWithoutMerchantBinding()
    {
        $cases = $this->allNotificationTypesProvider();
        [$class, $contentType, $data, $payload] = $cases['MarketplaceTransaction json'];

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID,
            $this->verifier(true)
        );

        $this->assertInstanceOf($class, $notification->getNotification());
    }

    public function testOwnershipVerifierMustReturnStrictTrue()
    {
        $cases = $this->allNotificationTypesProvider();
        [$class, $contentType, $data, $payload] = $cases['Recurring json'];

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('rejected by the ownership verifier');

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID,
            $this->verifier(1)
        );

        $notification->getNotification();
    }

    /**
     * @dataProvider blikAliasTypesProvider
     *
     * @param string $class
     * @param string $contentType
     * @param array  $data
     * @param string $payload
     */
    public function testBlikAliasNotificationRequiresConfiguredMerchantId($class, $contentType, $data, $payload)
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Merchant id must be configured');

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true))
        );

        $notification->getNotification();
    }

    /**
     * @dataProvider blikAliasTypesProvider
     *
     * @param string $class
     * @param string $contentType
     * @param array  $data
     * @param string $payload
     */
    public function testBlikAliasNotificationWithoutMerchantIdIsRejected($class, $contentType, $data, $payload)
    {
        unset($data['id']);
        // a merchant id inside msg_value is ignored
        $data['msg_value']['id'] = (string) self::MERCHANT_ID;
        $payload = 'application/json' === $contentType ? json_encode($data) : http_build_query($data);

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('does not contain merchant id');

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID
        );

        $notification->getNotification();
    }

    public function testBlikAliasMerchantIdInMsgValueIsOverriddenByTopLevelId()
    {
        $cases = $this->blikAliasTypesProvider();
        [$class, $contentType, $data, $payload] = $cases['BlikAliasRegister json'];
        $data['id'] = (string) self::OTHER_MERCHANT_ID;
        $data['msg_value']['id'] = (string) self::MERCHANT_ID;
        $payload = json_encode($data);

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('does not match');

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID
        );

        $notification->getNotification();
    }

    public function testBasicPaymentWithOtherMerchantIdIsRejectedEvenWithValidMd5()
    {
        // md5sum computed by the other merchant with the SAME secret value - only the seller id differs
        $data = $this->basicPaymentData((string) self::OTHER_MERCHANT_ID, self::CORRECT_CODE);
        $payload = http_build_query($data);

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('merchant id does not match');

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock('application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID
        );

        $notification->getNotification();
    }

    public function testBasicPaymentWithoutConfiguredMerchantIdIsStillBoundByMd5()
    {
        $data = $this->basicPaymentData((string) self::MERCHANT_ID, self::CORRECT_CODE);
        $payload = http_build_query($data);

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock('application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true))
        );

        $this->assertInstanceOf(BasicPayment::class, $notification->getNotification());
    }

    public function testBasicPaymentWithForgedMd5sumIsRejected()
    {
        $data = $this->basicPaymentData((string) self::MERCHANT_ID, self::CORRECT_CODE);
        $data['md5sum'] = str_repeat('0', 32);
        $payload = http_build_query($data);

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('MD5 checksum is invalid');

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock('application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true)),
            self::MERCHANT_ID
        );

        $notification->getNotification();
    }

    /**
     * @dataProvider emptySecretProvider
     *
     * @param string $secret
     */
    public function testEmptyMerchantSecretIsRejected($secret)
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Merchant secret');

        new JWSVerifiedPaymentNotification($this->getCertificateMock(), $secret, true, new RequestParserMock('application/json', [], '', ''), self::MERCHANT_ID);
    }

    public function emptySecretProvider()
    {
        return [[''], [' '], ["\n\t"]];
    }

    /**
     * @dataProvider invalidMerchantIdProvider
     *
     * @param mixed $merchantId
     */
    public function testInvalidMerchantIdIsRejected($merchantId)
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Merchant id must be a positive integer');

        new JWSVerifiedPaymentNotification($this->getCertificateMock(), self::CORRECT_CODE, true, new RequestParserMock('application/json', [], '', ''), $merchantId);
    }

    public function invalidMerchantIdProvider()
    {
        return [[0], [-1], [''], ['abc'], ['12a'], ['0123'], [1.5], [true], [[]]];
    }

    public function testMerchantIdGivenAsNumericStringIsAccepted()
    {
        $cases = $this->blikAliasTypesProvider();
        [$class, $contentType, $data, $payload] = $cases['BlikAliasRegister json'];

        $notification = new JWSVerifiedPaymentNotification(
            $this->getCertificateMock(),
            self::CORRECT_CODE,
            true,
            new RequestParserMock($contentType, $data, $payload, $this->sign($payload, true)),
            ' '.self::MERCHANT_ID.' '
        );

        $this->assertInstanceOf($class, $notification->getNotification());
    }

    /**
     * All 9 notification types (BasicPayment + 8 JSON/BLIK types), each as JSON and form-urlencoded when supported,
     * all addressed to merchant self::MERCHANT_ID with secret self::CORRECT_CODE.
     *
     * @return array<string, array{string, string, array, string}>
     */
    public function allNotificationTypesProvider()
    {
        $result = [];

        $data = $this->basicPaymentData((string) self::MERCHANT_ID, self::CORRECT_CODE);
        $result['BasicPayment form'] = [BasicPayment::class, 'application/x-www-form-urlencoded', $data, http_build_query($data)];

        $jsonTypes = [
            Tokenization::class => [
                'type' => 'tokenization',
                'data' => [
                    'tokenizationId' => 'TO-1234-890123456789012345678901234567890123456789012345678901234',
                    'token' => '1234567890123456789012345678901234567890123456789012345678901234',
                    'cardBrand' => 'Mastercard',
                    'cardTail' => '1111',
                    'tokenExpiryDate' => '0625',
                ],
            ],
            TokenUpdate::class => [
                'type' => 'token_update',
                'data' => ['token' => '1234567890123456789012345678901234567890123456789012345678901234'],
            ],
            MarketplaceTransaction::class => [
                'type' => 'marketplace_transaction',
                'data' => [
                    'transactionId' => 'TO-1234-890123456789012345678901234567890123456789012345678901234',
                    'transactionTitle' => 'Test Transaction 32',
                    'transactionAmount' => '1234.56',
                    'transactionPaidAmount' => '1234.56',
                    'transactionStatus' => 'correct',
                    'transactionHiddenDescription' => 'SUB-500',
                    'payerEmail' => 'test@example.com',
                    'transactionDate' => '2024-12-10 23:23:12',
                    'transactionDescription' => 'Test Transaction',
                ],
            ],
            Recurring::class => [
                'recurringId' => '01KHXNTSWXP42CYFTF5TM3FJJX',
                'transactionId' => 'TR-1234-12012345678901234567822',
                'hiddenDescription' => 'SUB-500',
                'iterationCount' => '1',
                'iterationAttemptCount' => '1',
                'status' => 'active',
            ],
        ];
        foreach ($jsonTypes as $class => $data) {
            $short = substr($class, strrpos($class, '\\') + 1);
            $result[$short.' json'] = [$class, 'application/json', $data, json_encode($data)];
            if (Recurring::class !== $class) {
                $result[$short.' form'] = [$class, 'application/x-www-form-urlencoded', $data, http_build_query($data)];
            }
        }

        return array_merge($result, $this->blikAliasTypesProvider());
    }

    /** @return array<string, array{string, string, array, string}> */
    public function blikAliasTypesProvider()
    {
        $result = [];
        $events = [
            BlikAliasRegister::class => ['ALIAS_REGISTER', true],
            BlikAliasUnregister::class => ['ALIAS_UNREGISTER', false],
            BlikAliasUpdated::class => ['ALIAS_UPDATE', true],
            BlikAliasExpired::class => ['ALIAS_EXPIRED', false],
        ];
        foreach ($events as $class => $event) {
            $data = [
                'id' => (string) self::MERCHANT_ID,
                'event' => $event[0],
                'msg_value' => ['value' => 'user_unique_alias_123', 'type' => 'UID'],
            ];
            if ($event[1]) {
                $data['msg_value']['expirationDate'] = '2030-12-10 09:27:59';
            }
            $short = substr($class, strrpos($class, '\\') + 1);
            $result[$short.' json'] = [$class, 'application/json', $data, json_encode($data)];
            $result[$short.' form'] = [$class, 'application/x-www-form-urlencoded', $data, http_build_query($data)];
        }

        return $result;
    }

    public function positiveValidationProvider()
    {
        $result = [];

        $payload = <<<'JSON'
{
  "type": "tokenization",
  "data": {
    "tokenizationId": "TO-1234-890123456789012345678901234567890123456789012345678901234",
    "token": "1234567890123456789012345678901234567890123456789012345678901234",
    "cardBrand": "Mastercard",
    "cardTail": "1111",
    "tokenExpiryDate": "0625"
  }
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234', null, true];

        $payload = http_build_query($data);
        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234', null, true];

        $payload = <<<'JSON'
{
  "type": "token_update",
  "data": {
    "token": "1234567890123456789012345678901234567890123456789012345678901234"
  }
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, TokenUpdate::class, 'token', '1234567890123456789012345678901234567890123456789012345678901234', null, true];

        $payload = http_build_query($data);
        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, TokenUpdate::class, 'token', '1234567890123456789012345678901234567890123456789012345678901234', null, true];

        $payload = <<<'JSON'
{
  "type": "marketplace_transaction",
  "data": {
    "transactionId": "TO-1234-890123456789012345678901234567890123456789012345678901234",
    "transactionTitle": "Test Transaction 32",
    "transactionAmount": "1234.56",
    "transactionPaidAmount": "1234.56",
    "transactionStatus": "correct",
    "transactionHiddenDescription": "31234",
    "payerEmail": "test@example.com",
    "transactionDate": "2024-12-10 23:23:12",
    "transactionDescription": "Test Transaction",
    "cardToken": "1234567890123456789012345678901234567890"
  }
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, MarketplaceTransaction::class, 'transactionId', 'TO-1234-890123456789012345678901234567890123456789012345678901234', null, true];

        $payload = http_build_query($data);
        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, MarketplaceTransaction::class, 'transactionId', 'TO-1234-890123456789012345678901234567890123456789012345678901234', null, true];

        $id = '12345';
        $tr_id = 'TR-1234-89012345678901234567890';
        $tr_amount = '144.69';
        $tr_crc = uniqid();
        $md5sum = md5($id.$tr_id.$tr_amount.$tr_crc.self::CORRECT_CODE);

        $data = [
            'id' => $id,
            'tr_id' => $tr_id,
            'tr_date' => '2024-12-10 09:27:59',
            'tr_crc' => $tr_crc,
            'tr_amount' => $tr_amount,
            'tr_paid' => $tr_amount,
            'tr_desc' => 'Order #123456',
            'tr_status' => 'PAID',
            'tr_error' => 'none',
            'tr_email' => 'test@example.com',
            'md5sum' => $md5sum,
            'test_mode' => 0,
            'card_token' => '123456789012345678901234567890',
            'token_expiry_date' => '1226',
            'card_tail' => '1111',
            'card_brand' => 'Visa',
        ];
        $payload = http_build_query($data);
        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, BasicPayment::class, 'tr_id', $tr_id];

        $id = '123456';
        $tr_id = 'TR-1234-12012345678901234567890';
        $tr_amount = '543.34';
        $tr_crc = uniqid();
        $md5sum = md5($id.$tr_id.$tr_amount.$tr_crc.self::CORRECT_CODE);

        $data = [
            'id' => $id,
            'tr_id' => $tr_id,
            'tr_date' => '2024-12-10 09:27:59',
            'tr_crc' => $tr_crc,
            'tr_amount' => $tr_amount,
            'tr_paid' => $tr_amount,
            'tr_desc' => 'Test Transaction #123456',
            'tr_status' => 'PAID',
            'tr_error' => 'none',
            'tr_email' => 'test@example.com',
            'md5sum' => $md5sum,
            'test_mode' => '0',
            'card_token' => '1234567890123456',
            'token_expiry_date' => '1026',
            'card_tail' => '1111',
            'card_brand' => 'Visa',
            'tokenPaymentData_tokenValue' => '1234567890123456',
            'tokenPaymentData_initialTransactionId	' => $tr_id,
            'tokenPaymentData_cardExpiryDate' => '12/28',
            'tokenPaymentData_cardBrand' => 'Visa',
            'tokenPaymentData_cardTail' => '1111',
        ];
        $payload = http_build_query($data);
        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, BasicPayment::class, 'tokenPaymentData_tokenValue', '1234567890123456'];

        $payload = <<<'JSON'
{
  "id": "1010",
  "event": "ALIAS_REGISTER",
  "msg_value": {
    "value": "user_unique_alias_123",
    "type": "UID",
    "expirationDate": "2024-12-10 09:27:59"
  }
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, BlikAliasRegister::class, 'value', 'user_unique_alias_123', 1010, null];

        $payload = http_build_query($data);
        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, BlikAliasRegister::class, 'value', 'user_unique_alias_123', 1010, null];

        $payload = <<<'JSON'
{
  "id": "1010",
  "event": "ALIAS_UNREGISTER",
  "msg_value":   {
      "value": "user_unique_alias_456",
      "type": "UID"
  }
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, BlikAliasUnregister::class, 'value', 'user_unique_alias_456', 1010, null];

        $payload = http_build_query($data);
        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, BlikAliasUnregister::class, 'value', 'user_unique_alias_456', 1010, null];

        $payload = <<<'JSON'
{
  "recurringId": "01KHXNTSWXP42CYFTF5TM3FJJX",
  "transactionId": "TR-1234-12012345678901234567822",
  "hiddenDescription": "ORDER-123",
  "iterationCount": "1",
  "iterationAttemptCount": "1",
  "status": "active",
  "nextChargeDate": null,
  "reason": null
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, Recurring::class, 'recurringId', '01KHXNTSWXP42CYFTF5TM3FJJX', null, true];

        $payload = <<<'JSON'
{
  "recurringId": "01KHXNTSWXP42CYFTF5TM3FJJY",
  "transactionId": "TR-1234-12012345678901234567822",
  "hiddenDescription": "ORDER-123",
  "iterationCount": "1",
  "iterationAttemptCount": "1",
  "status": "active"
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, Recurring::class, 'recurringId', '01KHXNTSWXP42CYFTF5TM3FJJY', null, true];

        $payload = <<<'JSON'
{
  "recurringId": "01KHXNTSWXP42CYFTF5TM3FJJZ",
  "transactionId": "TR-1234-12012345678901234567822",
  "hiddenDescription": "ORDER-123",
  "iterationCount": "1",
  "iterationAttemptCount": "1",
  "status": "active",
  "nextChargeDate": "2024-12-10 09:27:59"
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, Recurring::class, 'recurringId', '01KHXNTSWXP42CYFTF5TM3FJJZ', null, true];

        $payload = <<<'JSON'
{
  "recurringId": "01KHXNTSWXP42CYFTF5TM3FJJA",
  "transactionId": "",
  "hiddenDescription": "ORDER-123",
  "iterationCount": "1",
  "iterationAttemptCount": "1",
  "status": "failed",
  "reason": "insufficient funds"
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, Recurring::class, 'recurringId', '01KHXNTSWXP42CYFTF5TM3FJJA', null, true];

        return $result;
    }

    public function negativeValidationProvider()
    {
        $result = [];

        // gibberish input
        $result[] = ['wrong', [], 'something', 'x', '1234567890', true];

        // missing signature
        $payload = <<<'JSON'
{
  "type": "tokenization",
  "data": {
    "tokenizationId": "TO-1234-890123456789012345678901234567890123456789012345678901234",
    "token": "1234567890123456789012345678901234567890123456789012345678901234",
    "cardBrand": "Mastercard",
    "cardTail": "1111",
    "tokenExpiryDate": "0625"
  }
}
JSON;
        $data = json_decode($payload, true);
        $result[] = ['application/json', $data, $payload, 'x', self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        $result[] = ['application/x-www-form-urlencoded', $data, $payload, 'x', self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        // invalid signature (malformed token)
        $result[] = ['application/json', $data, $payload, 'fdsafsdfafdasfadsf', self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        $result[] = ['application/x-www-form-urlencoded', $data, $payload, 'fdsafsdfafdasfadsf', self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        // invalid signature (payload difference)
        $result[] = ['application/json', $data, $payload, $this->sign($payload.'4324324324234', true), self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload.'4324324324234', true), self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        // invalid signature (invalid algorithm)
        $result[] = ['application/json', $data, $payload, $this->encode(json_encode(['alg' => 'none'])).'..fadsfdasfdsf', self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->encode(json_encode(['alg' => 'none'])).'..fadsfdasfdsf', self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        // invalid signature (not trusted signature URL)
        $result[] = ['application/json', $data, $payload, $this->encode(json_encode(['alg' => 'RS256', 'x5u' => 'https://example.com/hostile.pem'])).'..fadsfdasfdsf', self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->encode(json_encode(['alg' => 'RS256', 'x5u' => 'https://example.com/hostile.pem'])).'..fadsfdasfdsf', self::CORRECT_CODE, true, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        // invalid signature (prod certificate in sandbox environment)
        $result[] = ['application/json', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, false, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, false, Tokenization::class, 'tokenizationId', 'TO-1234-890123456789012345678901234567890123456789012345678901234'];

        // invalid md5sum
        $id = '12345';
        $tr_id = 'TR-1234-89012345678901234567890';
        $tr_amount = '144.69';
        $tr_crc = uniqid();
        $md5sum = md5($id.$tr_id.$tr_amount.$tr_crc.self::INVALID_CODE);

        $data = [
            'id' => $id,
            'tr_id' => $tr_id,
            'tr_date' => '2024-12-10 09:27:59',
            'tr_crc' => $tr_crc,
            'tr_amount' => $tr_amount,
            'tr_paid' => $tr_amount,
            'tr_desc' => 'Order #123456',
            'tr_status' => 'PAID',
            'tr_error' => 'none',
            'tr_email' => 'test@example.com',
            'md5sum' => $md5sum,
            'test_mode' => 0,
            'card_token' => '123456789012345678901234567890',
            'token_expiry_date' => '1226',
            'card_tail' => '1111',
            'card_brand' => 'Visa',
        ];
        $payload = http_build_query($data);
        $result[] = ['application/x-www-form-urlencoded', $data, $payload, $this->sign($payload, true), self::CORRECT_CODE, true, BasicPayment::class, 'tr_id', $tr_id];

        return $result;
    }

    /**
     * Rewrites a notification so that it looks exactly like one Tpay signed for ANOTHER merchant.
     *
     * @param mixed $class
     * @param mixed $contentType
     * @param mixed $payload
     *
     * @return array{array, string}
     */
    private function asOtherMerchant($class, $contentType, array $data, $payload)
    {
        if (BasicPayment::class === $class) {
            // other merchant: other seller id and md5sum computed with the other merchant's secret
            $data = $this->basicPaymentData((string) self::OTHER_MERCHANT_ID, self::INVALID_CODE);
        } elseif (isset($data['event'])) {
            $data['id'] = (string) self::OTHER_MERCHANT_ID;
        }
        // JSON types carry no merchant data: the payload stays unchanged

        $payload = 'application/json' === $contentType ? json_encode($data) : http_build_query($data);

        return [$data, $payload];
    }

    private function basicPaymentData($merchantId, $secret)
    {
        $tr_id = 'TR-1234-89012345678901234567890';
        $tr_amount = '144.69';
        $tr_crc = 'SUB-500';

        return [
            'id' => $merchantId,
            'tr_id' => $tr_id,
            'tr_date' => '2024-12-10 09:27:59',
            'tr_crc' => $tr_crc,
            'tr_amount' => $tr_amount,
            'tr_paid' => $tr_amount,
            'tr_desc' => 'Order #123456',
            'tr_status' => 'TRUE',
            'tr_error' => 'none',
            'tr_email' => 'test@example.com',
            'md5sum' => md5($merchantId.$tr_id.$tr_amount.$tr_crc.$secret),
        ];
    }

    /**
     * @param mixed $result value returned by NotificationOwnershipVerifierInterface::verify()
     *
     * @return NotificationOwnershipVerifierInterface
     */
    private function verifier($result)
    {
        return new class ($result) implements NotificationOwnershipVerifierInterface {
            public $calls = 0;
            public $lastNotification;
            public $lastMerchantId;
            private $result;

            public function __construct($result)
            {
                $this->result = $result;
            }

            public function verify(Objects $notification, ?int $merchantId)
            {
                $this->calls++;
                $this->lastNotification = $notification;
                $this->lastMerchantId = $merchantId;

                return $this->result;
            }
        };
    }

    private function getCertificateMock()
    {
        if (null === self::$x509) {
            $privateKey = $this->getPrivateKey();

            $csr = openssl_csr_new([], $privateKey);
            $cert = openssl_csr_sign($csr, null, $privateKey, 365);

            openssl_x509_export($cert, $publicKey);

            self::$x509 = new CertificateProviderMock($publicKey);
        }

        return self::$x509;
    }

    private function getPrivateKey()
    {
        if (null === self::$privateKey) {
            self::$privateKey = openssl_pkey_new([
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ]);
        }

        return self::$privateKey;
    }

    private function sign($payload, $production = false)
    {
        $signature = '';
        $privateKey = $this->getPrivateKey();

        $headers = [
            'alg' => 'RS256',
            'x5u' => $production ? 'https://secure.tpay.com/x509/notifications-jws.pem' : 'https://secure.sandbox.tpay.com/x509/notifications-jws.pem',
        ];
        $data = $this->encode(json_encode($headers)).'.'.$this->encode($payload);
        $key = openssl_pkey_get_private($privateKey, null);
        openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256);

        return $this->encode(json_encode($headers)).'..'.$this->encode($signature);
    }

    private function encode($payload)
    {
        $result = base64_encode($payload);
        $result = strtr($result, '+/', '-_');

        return rtrim($result, '=');
    }
}
