<?php

namespace Tpay\Tests\OpenApi\Webhook;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasExpired;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasRegister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUnregister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUpdated;
use Tpay\OpenApi\Model\Objects\NotificationBody\MarketplaceTransaction;
use Tpay\OpenApi\Model\Objects\NotificationBody\MerchantIdAware;
use Tpay\OpenApi\Model\Objects\NotificationBody\Recurring;
use Tpay\OpenApi\Model\Objects\NotificationBody\Tokenization;
use Tpay\OpenApi\Model\Objects\NotificationBody\TokenUpdate;
use Tpay\OpenApi\Model\Objects\Objects;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\OpenApi\Webhook\NotificationOwnershipVerifierInterface;
use Tpay\Tests\OpenApi\Mock\CertificateProviderMock;
use Tpay\Tests\OpenApi\Mock\RequestParserMock;

/**
 * Binding of a JWS-verified notification to the merchant: notifications that carry a merchant id
 * (MerchantIdAware) are compared with the configured id, every other one needs the ownership verifier.
 *
 * @covers \Tpay\OpenApi\Model\Objects\NotificationBody\AbstractBlikAlias
 * @covers \Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment
 * @covers \Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification
 */
class MerchantBindingTest extends TestCase
{
    const MERCHANT_ID = 12345;

    /**
     * @dataProvider notificationTypeProvider
     *
     * @param string $class
     * @param bool   $carriesMerchantId
     */
    public function testNotificationTypesCarryingMerchantId($class, $carriesMerchantId)
    {
        self::assertSame($carriesMerchantId, new $class() instanceof MerchantIdAware);
    }

    public function notificationTypeProvider()
    {
        return [
            [BasicPayment::class, true],
            [BlikAliasRegister::class, true],
            [BlikAliasUnregister::class, true],
            [BlikAliasUpdated::class, true],
            [BlikAliasExpired::class, true],
            [Tokenization::class, false],
            [TokenUpdate::class, false],
            [MarketplaceTransaction::class, false],
            [Recurring::class, false],
        ];
    }

    public function testGetMerchantId()
    {
        $payment = new BasicPayment();
        $payment->id->setValue(self::MERCHANT_ID);
        self::assertSame(self::MERCHANT_ID, $payment->getMerchantId());

        $alias = new BlikAliasRegister();
        $alias->id->setValue(self::MERCHANT_ID);
        self::assertSame(self::MERCHANT_ID, $alias->getMerchantId());

        $alias->id = null;
        self::assertNull($alias->getMerchantId());
    }

    public function testNotificationCarryingMerchantIdIsComparedWithConfiguredMerchantId()
    {
        $this->bind($this->merchantIdAware(self::MERCHANT_ID), self::MERCHANT_ID);
        $this->bind($this->merchantIdAware((string) self::MERCHANT_ID), self::MERCHANT_ID);

        foreach ([99999, null, '', '12345 ', 0] as $otherMerchantId) {
            try {
                $this->bind($this->merchantIdAware($otherMerchantId), self::MERCHANT_ID);
                self::fail('TpayException expected');
            } catch (TpayException $exception) {
                self::assertNotFalse(strpos($exception->getMessage(), 'erchant id'), $exception->getMessage());
            }
        }
    }

    public function testNotificationCarryingMerchantIdRequiresConfiguredMerchantId()
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Merchant id must be configured');

        $this->bind($this->merchantIdAware(self::MERCHANT_ID), null);
    }

    /** The ownership verifier is never asked about a notification that carries a merchant id. */
    public function testOwnershipVerifierCannotAcceptNotificationOfOtherMerchant()
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('does not match');

        $this->bind($this->merchantIdAware(99999), self::MERCHANT_ID, $this->verifier(true));
    }

    /** Fail-closed: a notification type unknown to the SDK, without a merchant id, is rejected by default. */
    public function testUnknownNotificationWithoutMerchantIdIsRejectedByDefault()
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('does not contain merchant-bound data');

        $this->bind(new class () extends Objects {}, self::MERCHANT_ID);
    }

    public function testNotificationWithoutMerchantIdNeedsStrictTrueFromOwnershipVerifier()
    {
        $notification = new class () extends Objects {};

        $this->bind($notification, self::MERCHANT_ID, $this->verifier(true));

        foreach ([false, null, 1, 'true'] as $result) {
            try {
                $this->bind($notification, self::MERCHANT_ID, $this->verifier($result));
                self::fail('TpayException expected');
            } catch (TpayException $exception) {
                self::assertNotFalse(strpos($exception->getMessage(), 'rejected by the ownership verifier'), $exception->getMessage());
            }
        }
    }

    /**
     * @param mixed $merchantId
     *
     * @return Objects
     */
    private function merchantIdAware($merchantId)
    {
        return new class ($merchantId) extends Objects implements MerchantIdAware {
            private $merchantId;

            public function __construct($merchantId)
            {
                $this->merchantId = $merchantId;
            }

            public function getMerchantId()
            {
                return $this->merchantId;
            }
        };
    }

    /**
     * @param mixed $result
     *
     * @return NotificationOwnershipVerifierInterface
     */
    private function verifier($result)
    {
        return new class ($result) implements NotificationOwnershipVerifierInterface {
            private $result;

            public function __construct($result)
            {
                $this->result = $result;
            }

            public function verify(Objects $notification, ?int $merchantId)
            {
                return $this->result;
            }
        };
    }

    /** @param null|int $configuredMerchantId */
    private function bind(Objects $notification, $configuredMerchantId, ?NotificationOwnershipVerifierInterface $verifier = null)
    {
        $jws = new JWSVerifiedPaymentNotification(
            new CertificateProviderMock(''),
            'secret',
            true,
            new RequestParserMock('application/json', [], '', ''),
            $configuredMerchantId,
            $verifier
        );
        $method = new ReflectionMethod(JWSVerifiedPaymentNotification::class, 'checkMerchantBinding');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true); // no effect (and deprecated in 8.5) since PHP 8.1
        }
        $method->invoke($jws, $notification);
        $this->addToAssertionCount(1);
    }
}
