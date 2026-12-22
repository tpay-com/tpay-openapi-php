<?php

namespace Tpay\OpenApi\Model\Objects\NotificationBody;

use Tpay\OpenApi\Model\Fields\Notification\CardBrand;
use Tpay\OpenApi\Model\Fields\Notification\CardExpiryDate;
use Tpay\OpenApi\Model\Fields\Notification\CardToken;
use Tpay\OpenApi\Model\Fields\Notification\Crc;
use Tpay\OpenApi\Model\Fields\Notification\Currency;
use Tpay\OpenApi\Model\Fields\Notification\Description;
use Tpay\OpenApi\Model\Fields\Notification\Email;
use Tpay\OpenApi\Model\Fields\Notification\Error;
use Tpay\OpenApi\Model\Fields\Notification\InitialTransactionId;
use Tpay\OpenApi\Model\Fields\Notification\Masterpass;
use Tpay\OpenApi\Model\Fields\Notification\Md5sum;
use Tpay\OpenApi\Model\Fields\Notification\MerchantId;
use Tpay\OpenApi\Model\Fields\Notification\Paid;
use Tpay\OpenApi\Model\Fields\Notification\TestMode;
use Tpay\OpenApi\Model\Fields\Notification\Tokenization\CardTail;
use Tpay\OpenApi\Model\Fields\Notification\TokenValue;
use Tpay\OpenApi\Model\Fields\Notification\TransactionAmount;
use Tpay\OpenApi\Model\Fields\Notification\TransactionChannel;
use Tpay\OpenApi\Model\Fields\Notification\TransactionDate;
use Tpay\OpenApi\Model\Fields\Notification\TransactionId;
use Tpay\OpenApi\Model\Fields\Notification\TransactionStatus;
use Tpay\OpenApi\Model\Fields\Notification\Wallet;
use Tpay\OpenApi\Model\Objects\Objects;

/** @psalm-api */
class BasicPayment extends Objects implements MerchantIdAware
{
    const OBJECT_FIELDS = [
        'id' => MerchantId::class,
        'tr_id' => TransactionId::class,
        'tr_date' => TransactionDate::class,
        'tr_crc' => Crc::class,
        'tr_amount' => TransactionAmount::class,
        'tr_paid' => Paid::class,
        'tr_desc' => Description::class,
        'tr_status' => TransactionStatus::class,
        'tr_error' => Error::class,
        'tr_email' => Email::class,
        'tr_currency' => Currency::class,
        'md5sum' => Md5sum::class,
        'test_mode' => TestMode::class,
        'wallet' => Wallet::class,
        'masterpass' => Masterpass::class,
        'tr_channel' => TransactionChannel::class,
        'card_token' => CardToken::class,
        'tokenPaymentData_tokenValue' => TokenValue::class,
        'tokenPaymentData_initialTransactionId' => InitialTransactionId::class,
        'tokenPaymentData_cardExpiryDate' => CardExpiryDate::class,
        'tokenPaymentData_cardBrand' => CardBrand::class,
        'tokenPaymentData_cardTail' => CardTail::class,
    ];

    /** @var MerchantId */
    public $id;

    /** @var TransactionId */
    public $tr_id;

    /** @var TransactionDate */
    public $tr_date;

    /** @var Crc */
    public $tr_crc;

    /** @var TransactionAmount */
    public $tr_amount;

    /** @var Paid */
    public $tr_paid;

    /** @var Description */
    public $tr_desc;

    /** @var TransactionStatus */
    public $tr_status;

    /** @var Error */
    public $tr_error;

    /** @var Email */
    public $tr_email;

    /** @var null|Currency */
    public $tr_currency;

    /** @var Md5sum */
    public $md5sum;

    /** @var null|TestMode */
    public $test_mode;

    /** @var null|Wallet */
    public $wallet;

    /** @var null|Masterpass */
    public $masterpass;

    /** @var null|TransactionChannel */
    public $tr_channel;

    /** @var null|CardToken */
    public $card_token;

    /** @var null|TokenValue */
    public $tokenPaymentData_tokenValue;

    /** @var null|InitialTransactionId */
    public $tokenPaymentData_initialTransactionId;

    /** @var null|CardExpiryDate */
    public $tokenPaymentData_cardExpiryDate;

    /** @var null|CardBrand */
    public $tokenPaymentData_cardBrand;

    /** @var null|CardTail */
    public $tokenPaymentData_cardTail;

    public function getRequiredFields()
    {
        return [
            $this->id,
            $this->tr_id,
            $this->tr_date,
            $this->tr_crc,
            $this->tr_amount,
            $this->tr_paid,
            $this->tr_desc,
            $this->tr_status,
            $this->tr_error,
            $this->tr_email,
            $this->md5sum,
        ];
    }

    public function getMerchantId()
    {
        return $this->id->getValue();
    }

    /**
     * Returns associative array containing all notification fields
     *
     * @return array
     */
    public function getNotificationAssociative()
    {
        $notification = [];
        /** @var string $fieldName */
        foreach (array_keys(static::OBJECT_FIELDS) as $fieldName) {
            if (isset($this->{$fieldName}) && !is_null($this->{$fieldName}->getValue())) {
                $notification[$fieldName] = $this->{$fieldName}->getValue();
            }
        }

        return $notification;
    }

    /** @return bool */
    public function isTestNotification()
    {
        return 1 === preg_match('/^TR-[A-Z0-9]+-TST[0-9]+X$/', (string) $this->tr_id->getValue());
    }
}
