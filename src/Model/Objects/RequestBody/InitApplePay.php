<?php

namespace Tpay\OpenApi\Model\Objects\RequestBody;

use Tpay\OpenApi\Model\Fields\ApplePay\DisplayName;
use Tpay\OpenApi\Model\Fields\ApplePay\Domain;
use Tpay\OpenApi\Model\Fields\ApplePay\ValidationUrl;
use Tpay\OpenApi\Model\Objects\Objects;

/** @psalm-api */
class InitApplePay extends Objects
{
    const OBJECT_FIELDS = [
        'domainName' => Domain::class,
        'displayName' => DisplayName::class,
        'validationUrl' => ValidationUrl::class,
    ];

    /** @var Domain */
    public $domainName;

    /** @var DisplayName */
    public $displayName;

    /** @var ValidationUrl */
    public $validationUrl;

    public function getRequiredFields()
    {
        return [
            $this->domainName,
            $this->displayName,
            $this->validationUrl,
        ];
    }
}
