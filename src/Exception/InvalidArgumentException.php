<?php

namespace Tpay\OpenApi\Exception;

/**
 * A field or an argument has an invalid value.
 */
class InvalidArgumentException extends \InvalidArgumentException implements TpayThrowable {}
