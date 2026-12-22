<?php

namespace Tpay\Example\Notifications;

use Doctrine\Common\Cache\FilesystemCache;
use PSX\Cache\SimpleCache;
use Tpay\Example\ExamplesConfig;
use Tpay\OpenApi\Exception\TpayThrowable;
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
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\CacheCertificateProvider;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\OpenApi\Webhook\NotificationOwnershipVerifierInterface;

/**
 * Tokenization, TokenUpdate, MarketplaceTransaction and Recurring notifications carry no merchant id:
 * the SDK accepts them only when a verifier confirms that they belong to your account.
 */
final class ExampleOwnershipVerifier implements NotificationOwnershipVerifierInterface
{
    public function verify(Objects $notification, $merchantId)
    {
        // Check the resource with your own credentials (e.g. getRecurringById(), getTransactionById())
        // or accept only tokens you have initiated; return true only after a successful check.
        return false;
    }
}

final class AllNotificationsExample extends ExamplesConfig
{
    /**
     * Returns validated object with set parameters
     *
     * @return Objects
     */
    public function getVerifiedNotification()
    {
        // if isProd == false -> use sandbox credentials.
        $isProd = true;
        $cache = Cache::fromPsr16(new SimpleCache(new FilesystemCache(__DIR__.'/cache/')));
        $provider = new CacheCertificateProvider($cache);
        $NotificationWebhook = new JWSVerifiedPaymentNotification(
            $provider,
            self::MERCHANT_CONFIRMATION_CODE,
            $isProd,
            null,
            self::MERCHANT_ID,
            new ExampleOwnershipVerifier()
        );

        return $NotificationWebhook->getNotification();
    }
}

try {
    // if there is no exception - notification is checked and ready to use.
    $notification = (new AllNotificationsExample())->getVerifiedNotification();
    if ($notification instanceof BasicPayment) {
        // Notification about successful payment

        $transactionId = $notification->tr_id->getValue();
        // The above example will check the notification and return the value of received tr_id field
        // You can access any notification field by $notification->fieldName

        $notificationArray = $notification->getNotificationAssociative();
        // The above method will get the notification as an associative array.
        // You can access notification field value by $notificationArray['fieldName']

        // $successfulPaymentProcessor->process($notification)
        exit('TRUE');
    }
    if ($notification instanceof Tokenization) {
        // Notification about successful card tokenization

        $transactionId = $notification->token->getValue();
        // The above example will check the notification and return the value of received token field
        // You can access any notification field by $notification->fieldName

        // $tokenizationProcessor->process($notification)
        exit('{"result":true}');
    }
    if ($notification instanceof TokenUpdate) {
        // Notification about card token update

        $transactionId = $notification->token->getValue();
        // The above example will check the notification and return the value of received token field
        // You can access any notification field by $notification->fieldName

        // $tokenUpdateProcessor->process($notification)
        exit('{"result":true}');
    }
    if ($notification instanceof MarketplaceTransaction) {
        // Notification about successful marketplace payment

        $transactionId = $notification->transactionId->getValue();
        // The above example will check the notification and return the value of received transactionId field
        // You can access any notification field by $notification->fieldName

        // $marketplaceTransactionProcessor->process($notification)
        exit('{"result":true}');
    }
    if ($notification instanceof BlikAliasRegister) {
        // Notification about successful blik alias registered

        $value = $notification->value->getValue();
        // The above example will check the notification and return the value for future transactions,
        // correlate this value with the payer/user of your system for subsequent payment handling
        // You can access any notification field by $notification->fieldName

        // $blikAliasRegisteredProcessor->process($notification)
        exit('TRUE');
    }

    if ($notification instanceof BlikAliasUnregister) {
        // Notification about successful blik alias unregistered

        $value = $notification->value->getValue();
        // The above example will check the notification and return the value of deleted token
        // You can access any notification field by $notification->fieldName

        // $blikAliasRegisteredProcessor->process($notification)
        exit('TRUE');
    }

    if ($notification instanceof BlikAliasUpdated) {
        // Notification about change in blik expiry date

        $value = $notification->value->getValue();
        // The above example will check the notification and return the value of deleted token
        // You can access any notification field by $notification->fieldName

        // $blikAliasUpdatedProcessor->process($notification)
        exit('TRUE');
    }

    if ($notification instanceof BlikAliasExpired) {
        // Notification about blik alias expiry

        $value = $notification->value->getValue();
        // The above example will check the notification and return the value of deleted token
        // You can access any notification field by $notification->fieldName

        // $blikAliasExpiredProcessor->process($notification)
        exit('TRUE');
    }

    if ($notification instanceof Recurring) {
        // Notification about successful recurring registered

        $recurringId = $notification->recurringId->getValue();
        // The above example will check the notification and return the value of recurring id

        $transactionId = $notification->transactionId->getValue();
        // The above example will check the notification and return the value of received transaction id field
        // You can access any notification field by $notification->fieldName

        // $recurringProcessor->process($notification)
        exit('{"result":true}');
    }

    // Ignore and silence other notification types if not expected
    http_response_code(404);
    exit('FALSE');
} catch (TpayThrowable $exception) {
    // handle your exception here (every exception of the library implements TpayThrowable)
    exit('FALSE');
}
