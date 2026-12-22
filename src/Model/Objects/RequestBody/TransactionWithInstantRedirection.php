<?php

namespace Tpay\OpenApi\Model\Objects\RequestBody;

use Tpay\OpenApi\Model\Fields\Transaction\Amount;
use Tpay\OpenApi\Model\Fields\Transaction\Currency;
use Tpay\OpenApi\Model\Fields\Transaction\Description;
use Tpay\OpenApi\Model\Fields\Transaction\HiddenDescription;
use Tpay\OpenApi\Model\Fields\Transaction\Lang;
use Tpay\OpenApi\Model\Objects\Objects;
use Tpay\OpenApi\Model\Objects\Transactions\Callbacks;
use Tpay\OpenApi\Model\Objects\Transactions\Payer;

/** @psalm-api */
class TransactionWithInstantRedirection extends Objects
{
    const OBJECT_FIELDS = [
        'amount' => Amount::class,
        'currency' => Currency::class,
        'description' => Description::class,
        'hiddenDescription' => HiddenDescription::class,
        'lang' => Lang::class,
        'pay' => PayWithInstantRedirection::class,
        'payer' => Payer::class,
        'callbacks' => Callbacks::class,
    ];

    /** @var Amount */
    public $amount;

    /** @var Currency */
    public $currency;

    /** @var Description */
    public $description;

    /** @var HiddenDescription */
    public $hiddenDescription;

    /** @var Lang */
    public $lang;

    /** @var PayWithInstantRedirection */
    public $pay;

    /** @var Payer */
    public $payer;

    /** @var Callbacks */
    public $callbacks;

    public function getRequiredFields()
    {
        return [
            $this->amount,
            $this->description,
            $this->payer,
        ];
    }
}
