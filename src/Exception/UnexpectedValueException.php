<?php

namespace Tpay\OpenApi\Exception;

/**
 * A request model is incomplete or inconsistent (e.g. a required field is missing).
 */
class UnexpectedValueException extends \UnexpectedValueException implements TpayThrowable {}
