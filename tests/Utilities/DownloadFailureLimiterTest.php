<?php

namespace Tpay\Tests\OpenApi\Utilities;

use Doctrine\Common\Cache\ArrayCache;
use PHPUnit\Framework\TestCase;
use PSX\Cache\Pool;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\DownloadFailureLimiter;
use Tpay\OpenApi\Utilities\TpayException;

/**
 * @covers \Tpay\OpenApi\Utilities\DownloadFailureLimiter
 */
class DownloadFailureLimiterTest extends TestCase
{
    const URL = 'https://secure.tpay.com/x509/a.pem';

    /** @var int */
    private $now = 1000000;

    /** @var Cache */
    private $cache;

    /** @var DownloadFailureLimiter */
    private $limiter;

    protected function setUp(): void
    {
        $this->cache = new Cache(new Pool(new ArrayCache()));
        $this->limiter = new DownloadFailureLimiter($this->cache, 2, 60, function () {
            return $this->now;
        });
    }

    public function testFailedUrlIsBlockedForTheWindow()
    {
        $this->limiter->assertAllowed(self::URL);
        $this->limiter->registerFailure(self::URL);

        $this->assertBlocked(self::URL, 'failed recently');
    }

    public function testGlobalLimitEndsWithTheWindow()
    {
        $this->limiter->registerFailure('https://secure.tpay.com/x509/b.pem');
        $this->now += 59;
        $this->limiter->registerFailure('https://secure.tpay.com/x509/c.pem');

        $this->assertBlocked(self::URL, 'Too many failed certificate downloads');
        $this->limiter->assertAllowed(self::URL, false);

        $this->now++;
        $this->limiter->assertAllowed(self::URL);
    }

    public function testKnownUrlIsExemptFromTheGlobalLimit()
    {
        $this->limiter->registerSuccess(self::URL);
        $this->limiter->registerFailure('https://secure.tpay.com/x509/b.pem');
        $this->limiter->registerFailure('https://secure.tpay.com/x509/c.pem');

        $this->limiter->assertAllowed(self::URL);
        $this->assertBlocked('https://secure.tpay.com/x509/d.pem', 'Too many failed certificate downloads');
    }

    /**
     * Only the SDK's own marker counts: values a cache adapter returns for a miss or a foreign entry never block.
     *
     * @dataProvider foreignValueProvider
     *
     * @param mixed $value
     */
    public function testForeignValueIsNotAMarker($value)
    {
        $this->cache->set('cert_fail_'.md5(self::URL), $value, 60);
        $this->cache->set('cert_known_'.md5(self::URL), $value, 60);

        $this->limiter->assertAllowed(self::URL);
        self::assertSame('tpay', DownloadFailureLimiter::MARKER);
    }

    public function foreignValueProvider()
    {
        return [[false], [true], [0], [1], ['1'], [''], ['TPAY']];
    }

    /**
     * @param string $url
     * @param string $message
     */
    private function assertBlocked($url, $message)
    {
        try {
            $this->limiter->assertAllowed($url);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), $message), $exception->getMessage());
        }
    }
}
