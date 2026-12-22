<?php

namespace Tpay\OpenApi\Model\Objects\NotificationBody;

use Tpay\OpenApi\Model\Fields\Notification\BlikAlias\ExpirationDate;
use Tpay\OpenApi\Model\Fields\Notification\BlikAlias\Id;
use Tpay\OpenApi\Model\Fields\Notification\BlikAlias\Type;
use Tpay\OpenApi\Model\Fields\Notification\BlikAlias\Value;
use Tpay\OpenApi\Model\Objects\Objects;

/** @psalm-api */
class AbstractBlikAlias extends Objects implements MerchantIdAware
{
    const OBJECT_FIELDS = [
        'id' => Id::class,
        'value' => Value::class,
        'type' => Type::class,
        'expirationDate' => ExpirationDate::class,
    ];

    /**
     * Merchant (seller) id taken from the top level of the signed notification payload.
     *
     * @var null|Id
     */
    public $id;

    /** @var Value */
    public $value;

    /** @var Type */
    public $type;

    /** @var null|ExpirationDate */
    public $expirationDate;

    static protected $requiresExpirationDate = false;

    public function getRequiredFields()
    {
        $fields = [
            $this->value,
            $this->type,
        ];
        if (static::$requiresExpirationDate) {
            $fields[] = $this->expirationDate;
        }

        return $fields;
    }

    public function getMerchantId()
    {
        return null === $this->id ? null : $this->id->getValue();
    }

    public function toArray()
    {
        $data = [
            'value' => $this->value->getValue(),
            'type' => $this->type->getValue(),
        ];
        if (static::$requiresExpirationDate) {
            $data['expirationDate'] = $this->expirationDate->getValue();
        }

        return $data;
    }
}
