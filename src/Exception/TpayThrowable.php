<?php

namespace Tpay\OpenApi\Exception;

use Throwable;

/**
 * Implemented by every exception thrown by the SDK: catch (TpayThrowable $e) handles all of them.
 */
interface TpayThrowable extends Throwable {}
