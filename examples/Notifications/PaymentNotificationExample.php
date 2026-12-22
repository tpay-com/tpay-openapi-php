<?php

namespace Tpay\Example\Notifications;

use Doctrine\Common\Cache\FilesystemCache;
use PSX\Cache\SimpleCache;
use Tpay\Example\ExamplesConfig;
use Tpay\OpenApi\Exception\TpayThrowable;
use Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\CacheCertificateProvider;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;

final class PaymentNotificationExample extends ExamplesConfig
{
    /**
     * Returns validated object with set parameters
     *
     * @return BasicPayment
     */
    public function getVerifiedNotification()
    {
        // if isProd == false -> use sandbox credentials.
        $isProd = true;
        $cache = Cache::fromPsr16(new SimpleCache(new FilesystemCache(__DIR__.'/cache/')));
        $provider = new CacheCertificateProvider($cache);
        // Merchant id is optional for BasicPayment (md5sum is always verified with the confirmation code),
        // but when given the `id` field of the notification must match it as well.
        $NotificationWebhook = new JWSVerifiedPaymentNotification(
            $provider,
            self::MERCHANT_CONFIRMATION_CODE,
            $isProd,
            null,
            self::MERCHANT_ID
        );

        return $NotificationWebhook->getNotification();
    }
}

try {
    // if there is no exception - notification is checked and ready to use.
    $notification = (new PaymentNotificationExample())->getVerifiedNotification();
    if ($notification instanceof BasicPayment) {
        var_dump($notification->tr_id->getValue());
        // The above example will check the notification and print the value of received tr_id field
        // You can access any notification field by $notification->fieldName

        $notificationArray = $notification->getNotificationAssociative();
        var_dump($notificationArray);
        // The above method will get the notification as an associative array and print its contents.
        // You can access notification field value by $notificationArray['fieldName']
        exit('TRUE');
    }

    // Ignore and silence other notification types if not expected
    http_response_code(404);
    exit('FALSE');
} catch (TpayThrowable $exception) {
    // handle your exception here (every exception of the library implements TpayThrowable)
    exit('FALSE');
}
