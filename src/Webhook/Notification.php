<?php

namespace Tpay\OpenApi\Webhook;

use Tpay\OpenApi\Manager\Manager;

/**
 * @deprecated Use JWSVerifiedPaymentNotification instead. Base class kept only for backward compatibility and performs no cryptographic verification.
 */
class Notification
{
    /** @var Manager */
    protected $Manager;

    public function __construct()
    {
        $this->Manager = new Manager();
    }
}
