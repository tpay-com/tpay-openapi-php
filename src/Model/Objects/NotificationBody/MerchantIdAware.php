<?php

namespace Tpay\OpenApi\Model\Objects\NotificationBody;

/**
 * Notification whose signed payload carries the id of the merchant (seller) it was issued for.
 */
interface MerchantIdAware
{
    /** @return null|int|string merchant id from the notification, null when it is missing */
    public function getMerchantId();
}
