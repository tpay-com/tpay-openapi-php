<?php

namespace Tpay\OpenApi\Webhook;

use Tpay\OpenApi\Model\Objects\Objects;

/**
 * Ownership check for notification types without a merchant id or checksum:
 * Tokenization, TokenUpdate, MarketplaceTransaction and Recurring.
 *
 * Implementations must confirm that the notification belongs to your merchant account, e.g. by fetching
 * the resource with your own credentials (GET /recurring/{recurringId}, GET /transactions/{transactionId})
 * and comparing it with your records.
 */
interface NotificationOwnershipVerifierInterface
{
    /**
     * @param Objects  $notification notification object with a verified JWS signature
     * @param null|int $merchantId   merchant id configured in JWSVerifiedPaymentNotification
     *
     * @return bool true (strictly) only when the notification was confirmed to belong to this merchant; there is no
     *              return type on purpose: a ": bool" would turn a returned 1 or 'false' into true
     */
    public function verify(Objects $notification, ?int $merchantId);
}
