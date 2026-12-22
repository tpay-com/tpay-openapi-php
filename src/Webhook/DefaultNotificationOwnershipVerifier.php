<?php

namespace Tpay\OpenApi\Webhook;

use Tpay\OpenApi\Model\Objects\Objects;
use Tpay\OpenApi\Utilities\TpayException;

/**
 * Default ownership verifier used by JWSVerifiedPaymentNotification when no
 * NotificationOwnershipVerifierInterface is passed to its constructor.
 *
 * Rejects every notification without a merchant id (Tokenization, TokenUpdate, MarketplaceTransaction, Recurring).
 * TODO: agree the default behaviour with Tpay.
 */
final class DefaultNotificationOwnershipVerifier implements NotificationOwnershipVerifierInterface
{
    /** @throws TpayException always */
    public function verify(Objects $notification, ?int $merchantId)
    {
        throw new TpayException(sprintf(
            'Notification %s does not contain merchant-bound data and cannot be verified to belong to this merchant. '
            .'Pass your own %s implementation to %s to accept this notification type.',
            get_class($notification),
            NotificationOwnershipVerifierInterface::class,
            JWSVerifiedPaymentNotification::class
        ));
    }
}
