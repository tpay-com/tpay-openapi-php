<?php

namespace Tpay\OpenApi\Api\Refunds;

use Tpay\OpenApi\Api\ApiAction;

/** @psalm-api */
class RefundsApi extends ApiAction
{
    public function getRefunds()
    {
        return $this->run(static::GET, '/refunds');
    }

    /** @param string $refundId */
    public function getRefundById($refundId)
    {
        return $this->run(static::GET, $this->buildPath('/refunds/%s', $refundId));
    }
}
