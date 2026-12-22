<?php

namespace Tpay\Tests\OpenApi\Utilities;

use ArrayObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tpay\OpenApi\Utilities\Logger;
use Tpay\OpenApi\Utilities\SensitiveDataMasker;
use Tpay\OpenApi\Utilities\TpayException;

/**
 * @covers \Tpay\OpenApi\Utilities\Logger
 */
class LoggerTest extends TestCase
{
    protected function setUp(): void
    {
        Logger::disableLogging();
    }

    protected function tearDown(): void
    {
        Logger::disableLogging();
    }

    /** Nothing is logged (and no file is written) until a PSR-3 logger is set. */
    public function testNothingIsLoggedByDefault()
    {
        self::assertFalse(Logger::log('info', 'message'));
        self::assertInstanceOf(NullLogger::class, Logger::getLogger());
    }

    /**
     * The built-in file logger was removed in 3.0.0: the SDK only passes entries to a PSR-3 logger.
     *
     * @dataProvider removedApiProvider
     *
     * @param string $name
     */
    public function testFileLoggingApiIsRemoved($name)
    {
        self::assertFalse(method_exists(Logger::class, $name));
        self::assertFalse(property_exists(Logger::class, $name));
        self::assertFalse(class_exists('Tpay\OpenApi\Utilities\FileLogger'));
        self::assertFalse(file_exists(__DIR__.'/../../src/Logs'));
    }

    public function removedApiProvider()
    {
        return [['enableFileLogging'], ['setLogPath'], ['loggingEnabled'], ['customLogPatch'], ['customLogPath'], ['withSerializePrecision']];
    }

    /** The entry is a PSR-3 message with a context, not a JSON document built by the SDK. */
    public function testLevelMessageAndContextArePassedToPsrLogger()
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('log')
            ->with('error', 'Tpay API response', ['status' => 500, 'amount' => 10.5]);
        Logger::setLogger($logger);

        self::assertSame($logger, Logger::getLogger());
        self::assertTrue(Logger::log('error', 'Tpay API response', ['status' => 500, 'amount' => 10.5]));
    }

    /** Sensitive data is masked before the entry reaches the PSR-3 logger. */
    public function testSensitiveContextValuesAreMasked()
    {
        $entries = $this->collectEntries();

        Logger::log('info', 'Tpay API request', [
            'headers' => ['Authorization' => 'Bearer secret-access-token'],
            'fields' => ['client_secret' => 'secret-client-secret', 'pay' => ['blikToken' => '777123'], 'amount' => 10.5],
        ]);

        self::assertCount(1, $entries);
        $encoded = (string) json_encode($entries[0]);
        self::assertFalse(strpos($encoded, 'secret-access-token'), $encoded);
        self::assertFalse(strpos($encoded, 'secret-client-secret'), $encoded);
        self::assertFalse(strpos($encoded, '777123'), $encoded);
        self::assertSame(10.5, $entries[0]['context']['fields']['amount']);
        self::assertSame(SensitiveDataMasker::MASK, $entries[0]['context']['headers']['Authorization']);
    }

    public function testExceptionIsPassedAsObject()
    {
        $entries = $this->collectEntries();
        $exception = new TpayException('failure');

        Logger::log('error', 'failure', ['exception' => $exception]);

        self::assertSame($exception, $entries[0]['context']['exception']);
    }

    /**
     * A non UTF-8 byte must not blank the log entry. The SDK no longer encodes the entry,
     * so the text reaches the logger unchanged.
     */
    public function testInvalidUtf8IsPassedUnchanged()
    {
        $entries = $this->collectEntries();

        Logger::log('info', 'event', ['body' => "event \xFF visible-marker"]);

        self::assertCount(1, $entries);
        self::assertSame("event \xFF visible-marker", $entries[0]['context']['body']);
    }

    public function testDisablingLogging()
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('log');
        Logger::setLogger($logger);

        Logger::disableLogging();

        self::assertFalse(Logger::log('info', 'message'));
        self::assertInstanceOf(NullLogger::class, Logger::getLogger());
    }

    /** @return ArrayObject<int, array{level: string, message: string, context: array}> entries passed to the PSR-3 logger */
    private function collectEntries()
    {
        $entries = new ArrayObject();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(function ($level, $message, array $context = []) use ($entries) {
            $entries[] = ['level' => $level, 'message' => $message, 'context' => $context];
        });
        Logger::setLogger($logger);

        return $entries;
    }
}
