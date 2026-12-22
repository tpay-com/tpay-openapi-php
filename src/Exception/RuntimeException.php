<?php

namespace Tpay\OpenApi\Exception;

/**
 * Invalid SDK configuration (e.g. the API URL).
 */
class RuntimeException extends \RuntimeException implements TpayThrowable {}
