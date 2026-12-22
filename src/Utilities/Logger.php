<?php

namespace Tpay\OpenApi\Utilities;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/** @psalm-api */
class Logger
{
    /** @var null|LoggerInterface */
    private static $logger;

    public static function disableLogging()
    {
        self::$logger = null;
    }

    public static function setLogger(LoggerInterface $logger)
    {
        self::$logger = $logger;
    }

    /** @return LoggerInterface the logger set with setLogger(), NullLogger (nothing is logged) by default */
    public static function getLogger()
    {
        return null === self::$logger ? new NullLogger() : self::$logger;
    }

    /**
     * Passes an entry to the PSR-3 logger with the sensitive values of the context masked
     * (see SensitiveDataMasker::maskData(); an exception under the "exception" key is passed as it is).
     *
     * @param string $level PSR-3 log level
     *
     * @return bool false when no logger is set (nothing is masked then)
     */
    public static function log(string $level, string $message, array $context = []): bool
    {
        if (null === self::$logger || self::$logger instanceof NullLogger) {
            return false;
        }
        self::$logger->log($level, $message, SensitiveDataMasker::maskData($context));

        return true;
    }
}
