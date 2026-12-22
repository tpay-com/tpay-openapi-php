<?php

namespace Tpay\Tests\OpenApi\Webhook;

use Doctrine\Common\Cache\ArrayCache;
use PHPUnit\Framework\TestCase;
use PSX\Cache\Pool;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\CacheCertificateProvider;
use Tpay\OpenApi\Utilities\DownloadFailureLimiter;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\Tests\OpenApi\Mock\CertificateFactory;
use Tpay\Tests\OpenApi\Mock\RequestParserMock;

/**
 * Certificate downloads are limited per URL (negative cache); URLs that are not Tpay signing certificate URLs
 * also globally (FAILURE_LIMIT failed downloads per FAILURE_TTL). An invalid signature does not evict the cached
 * certificate; it downloads the certificate again at most once per REFRESH_INTERVAL.
 *
 * @covers \Tpay\OpenApi\Utilities\CacheCertificateProvider
 * @covers \Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification
 */
class CertificateDownloadLimitTest extends TestCase
{
    const X5U = 'https://secure.tpay.com/x509/notifications-jws.pem';

    /** Not a Tpay signing certificate URL (e.g. passed to provide() by an integration): the global limit applies. */
    const OTHER_URL = 'https://certificates.example.com/jws/notifications-jws.pem';

    /**
     * @dataProvider certificateNameProvider
     *
     * @param string $x5u
     */
    public function testAnyCertificateNameOnTheTpayHostReachesTheCertificateProvider($x5u)
    {
        $provider = $this->provider($this->cache(), 'valid');

        $this->assertInvalidSignature($provider, 'tr_id=TR-1&id=1', $x5u);

        // downloaded, then downloaded again once after the invalid signature (see refresh())
        self::assertSame([$x5u, $x5u], $provider->fetched);
    }

    public function certificateNameProvider()
    {
        return [
            'current name' => [self::X5U],
            'name after a rotation' => ['https://secure.tpay.com/x509/notifications-jws-2027.pem'],
            'other name' => ['https://secure.tpay.com/x509/a1.pem'],
        ];
    }

    /**
     * Cache adapters that return false for a missing key (e.g. WordPress transients) must not be read as
     * "download failed recently": otherwise every notification would be rejected.
     */
    public function testCacheReturningFalseForMissIsNotTreatedAsRecentFailure()
    {
        $cache = new class () extends Cache {
            public function __construct()
            {
                parent::__construct(new Pool(new ArrayCache()));
            }

            public function get($key)
            {
                $value = parent::get($key);

                return null === $value ? false : $value;
            }
        };
        $provider = $this->provider($cache, 'valid');

        $this->assertInvalidSignature($provider, 'tr_id=TR-1&id=1', self::X5U);

        self::assertSame([self::X5U, self::X5U], $provider->fetched);
    }

    /**
     * Requests with the real x5u and an invalid signature download the certificate once and once more within
     * REFRESH_INTERVAL; the cached certificate is kept.
     */
    public function testInvalidSignaturesDoNotEvictTheCachedCertificate()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid');

        for ($i = 0; $i < 10; $i++) {
            $this->assertInvalidSignature($provider, 'tr_id=TR-'.$i.'&id=1', self::X5U);
        }

        self::assertSame([self::X5U, self::X5U], $provider->fetched);
        self::assertSame(CertificateFactory::pem('valid'), $cache->get('cert_'.md5(self::X5U)));
        self::assertSame(60, CacheCertificateProvider::REFRESH_INTERVAL);
    }

    /** P-8: a certificate rotated under the same name is picked up by the first notification signed with it. */
    public function testCertificateRotatedUnderTheSameNameIsDownloadedAgain()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'rotated');
        self::assertTrue($provider->provide(self::X5U, true)->validateSignature());

        // Tpay replaces the file and signs with the new key
        $provider->serve('valid');
        $payload = 'tr_id=TR-1&id=1';
        $notification = $this->notification($provider, $payload, self::X5U, CertificateFactory::signingKey());
        try {
            $notification->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            // the signature is valid: the request passes the JWS check and fails later on the incomplete test payload
            self::assertSame('Invalid notification data', $exception->getMessage());
        }

        self::assertSame([self::X5U, self::X5U], $provider->fetched);
        self::assertSame(CertificateFactory::pem('valid'), $cache->get('cert_'.md5(self::X5U)));
    }

    /** A refresh that fails keeps the cached certificate and is not repeated within REFRESH_INTERVAL. */
    public function testFailedRefreshKeepsTheCachedCertificate()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid');
        $provider->provide(self::X5U, true);
        $provider->serve(null);

        $this->assertInvalidSignature($provider, 'tr_id=TR-1&id=1', self::X5U);
        $this->assertInvalidSignature($provider, 'tr_id=TR-2&id=1', self::X5U);

        self::assertSame([self::X5U, self::X5U], $provider->fetched);
        self::assertSame(CertificateFactory::pem('valid'), $cache->get('cert_'.md5(self::X5U)));
        self::assertNull($provider->refresh(self::X5U, true));
    }

    /**
     * CL-26-011: forms of the same URL share one cache entry and one download (provide() is public, so it does not
     * rely on the x5u check of JWSVerifiedPaymentNotification).
     */
    public function testDotSegmentsAndEmptySegmentsShareTheCacheEntry()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid');

        foreach ([
            'https://secure.tpay.com/x509/a1/../notifications-jws.pem',
            'https://secure.tpay.com/x509/./notifications-jws.pem',
            'https://secure.tpay.com//x509//notifications-jws.pem',
            self::X5U,
        ] as $url) {
            self::assertTrue($provider->provide($url, true)->validateSignature());
        }

        self::assertSame([self::X5U], $provider->fetched);
        self::assertSame(CertificateFactory::pem('valid'), $cache->get('cert_'.md5(self::X5U)));
    }

    public function testFailedDownloadIsNotRepeatedWithinFailureTtl()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, null);

        for ($i = 0; $i < 3; $i++) {
            $this->assertRejected($provider, self::X5U, 0 === $i ? 'Unable to download certificate' : 'failed recently');
        }

        self::assertSame([self::X5U], $provider->fetched);
        self::assertNull($cache->get('cert_'.md5(self::X5U)));
        self::assertSame([['cert_fail_'.md5(self::X5U), CacheCertificateProvider::FAILURE_TTL]], $cache->ttls);
        self::assertSame(60, CacheCertificateProvider::FAILURE_TTL);
    }

    public function testFreshCertificateThatFailsValidationIsNotDownloadedAgainWithinFailureTtl()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'rogue');

        for ($i = 0; $i < 3; $i++) {
            $this->assertRejected($provider, self::X5U, 0 === $i ? 'not signed by Tpay CA' : 'failed recently');
        }

        self::assertSame([self::X5U], $provider->fetched);
        self::assertNull($cache->get('cert_'.md5(self::X5U)));
    }

    public function testFailureOfOneUrlDoesNotBlockAnother()
    {
        $cache = $this->cache();
        $cache->set('cert_fail_'.md5('https://secure.tpay.com/x509/other.pem'), DownloadFailureLimiter::MARKER, 60);
        $provider = $this->provider($cache, 'valid');

        $x509 = $provider->provide(self::X5U, true);

        self::assertTrue($x509->validateSignature());
        self::assertSame([self::X5U], $provider->fetched);
    }

    /**
     * URLs that are not Tpay signing certificate URLs: requests, each with a different URL, cause at most
     * FAILURE_LIMIT downloads.
     *
     * @dataProvider failingCertificateProvider
     *
     * @param null|string $leaf
     */
    public function testFailedDownloadsAreLimitedGlobally($leaf)
    {
        $provider = $this->provider($this->cache(), $leaf);

        for ($i = 0; $i < 20; $i++) {
            try {
                $provider->provide(sprintf('https://certificates.example.com/forged-%d.pem', $i), true);
                self::fail('TpayException expected');
            } catch (TpayException $exception) {
                self::assertSame(
                    $i >= CacheCertificateProvider::FAILURE_LIMIT,
                    false !== strpos($exception->getMessage(), 'Too many failed certificate downloads'),
                    $exception->getMessage()
                );
            }
        }

        self::assertSame(5, CacheCertificateProvider::FAILURE_LIMIT);
        self::assertCount(CacheCertificateProvider::FAILURE_LIMIT, $provider->fetched);
    }

    public function failingCertificateProvider()
    {
        return [
            'download fails' => [null],
            'certificate is not signed by the root CA' => ['rogue'],
            'not a certificate' => ['garbage'],
            'text that is not a certificate' => ['text'],
        ];
    }

    /**
     * CL-26-010: failed downloads of made-up names on the Tpay host (anonymous requests) do not block the download
     * of a Tpay certificate that was never downloaded before (e.g. after a rotation or a cleared cache).
     *
     * @dataProvider failingCertificateProvider
     *
     * @param null|string $leaf
     */
    public function testForgedTpayCertificateNamesDoNotBlockTheRealCertificate($leaf)
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, $leaf);

        for ($i = 0; $i < 20; $i++) {
            $x5u = sprintf('https://secure.tpay.com/x509/forged-%d.pem', $i);
            try {
                $this->notification($provider, 'tr_id=TR-1&id=1', $x5u)->getNotification();
                self::fail('TpayException expected');
            } catch (TpayException $exception) {
                self::assertFalse(strpos($exception->getMessage(), 'Too many failed certificate downloads'), $exception->getMessage());
            }
        }
        self::assertCount(20, $provider->fetched);

        $provider->serve('valid');
        $rotated = 'https://secure.tpay.com/x509/notifications-jws-2027.pem';
        self::assertTrue($provider->provide($rotated, true)->validateSignature());
        self::assertTrue($provider->provide('https://secure.sandbox.tpay.com/x509/notifications-jws.pem', true)->validateSignature());
    }

    public function testGlobalLimitEndsWithTheFailureWindow()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid');

        $cache->set(DownloadFailureLimiter::FAILURES_KEY, sprintf('%d:%d', time(), 5), 60);
        $this->assertRejected($provider, self::OTHER_URL, 'Too many failed certificate downloads');
        // a Tpay certificate URL is limited only per URL
        self::assertTrue($provider->provide(self::X5U, true)->validateSignature());

        $cache->set(DownloadFailureLimiter::FAILURES_KEY, sprintf('%d:%d', time() - 61, 5), 60);
        self::assertTrue($provider->provide(self::OTHER_URL, true)->validateSignature());
    }

    /** Many unknown URLs do not block a URL that served a valid certificate. */
    public function testUrlThatServedAValidCertificateIsExemptFromTheGlobalLimit()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid');
        $provider->provide(self::OTHER_URL, true);
        $provider->clearCachedCerts(self::OTHER_URL);

        $cache->set(DownloadFailureLimiter::FAILURES_KEY, sprintf('%d:%d', time(), 100), 60);

        self::assertTrue($provider->provide(self::OTHER_URL, true)->validateSignature());
        self::assertSame([self::OTHER_URL, self::OTHER_URL], $provider->fetched);
        $this->assertRejected($provider, 'https://certificates.example.com/other.pem', 'Too many failed certificate downloads');
    }

    /**
     * Only the counter written by the SDK counts, whatever a cache adapter returns for a missing or foreign entry.
     *
     * @dataProvider foreignCounterProvider
     *
     * @param mixed $value
     */
    public function testForeignCacheValueIsNotReadAsFailureCounter($value)
    {
        $cache = $this->cache();
        $cache->set(DownloadFailureLimiter::FAILURES_KEY, $value, 60);
        $provider = $this->provider($cache, 'valid');

        self::assertTrue($provider->provide(self::X5U, true)->validateSignature());
    }

    public function foreignCounterProvider()
    {
        return [
            'false' => [false],
            'true' => [true],
            'empty string' => [''],
            'integer' => [99],
            'numeric string' => ['99'],
            'array' => [[time(), 99]],
            'text' => ['99 failures'],
        ];
    }

    /** Tpay CA unavailable: one download per FAILURE_TTL and no download of a signing certificate. */
    public function testFailedTpayCaDownloadIsNotRepeatedWithinFailureTtl()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'production-valid', null);

        for ($i = 0; $i < 20; $i++) {
            try {
                $this->notification($provider, 'tr_id=TR-1&id=1', sprintf('https://secure.tpay.com/x509/forged-%d.pem', $i))->getNotification();
                self::fail('TpayException expected');
            } catch (TpayException $exception) {
                self::assertNotFalse(
                    strpos($exception->getMessage(), 0 === $i ? 'Unable to download certificate' : 'failed recently'),
                    $exception->getMessage()
                );
            }
        }

        self::assertSame([CacheCertificateProvider::PRODUCTION_ROOT_CA_URL], $provider->fetched);
        self::assertSame(
            [['cert_fail_'.md5(CacheCertificateProvider::PRODUCTION_ROOT_CA_URL), CacheCertificateProvider::FAILURE_TTL]],
            $cache->ttls
        );
        self::assertNull($cache->get('trusted_'.md5(CacheCertificateProvider::PRODUCTION_ROOT_CA_URL)));
    }

    /**
     * @dataProvider failingTpayCaProvider
     *
     * @param null|string $tpayCa
     */
    public function testFailedTpayCaDownloadCountsToTheGlobalLimit($tpayCa)
    {
        $cache = $this->cache();
        $windowStart = time();
        $cache->set(DownloadFailureLimiter::FAILURES_KEY, sprintf('%d:%d', $windowStart, CacheCertificateProvider::FAILURE_LIMIT - 1), 60);
        $provider = $this->provider($cache, 'production-valid', $tpayCa);

        $this->assertRejected($provider, self::X5U, null === $tpayCa ? 'Unable to download certificate' : 'CA certificate is invalid');

        self::assertSame(sprintf('%d:%d', $windowStart, CacheCertificateProvider::FAILURE_LIMIT), $cache->get(DownloadFailureLimiter::FAILURES_KEY));
        self::assertSame([CacheCertificateProvider::PRODUCTION_ROOT_CA_URL], $provider->fetched);
        // the limit is reached: a provider with its own root CA does not download an unknown URL either
        $this->assertRejected($this->provider($cache, 'valid'), self::OTHER_URL, 'Too many failed certificate downloads');
    }

    public function failingTpayCaProvider()
    {
        return [
            'download fails' => [null],
            'not a certificate' => ['garbage'],
        ];
    }

    /** Tpay CA available: unknown certificate names download the CA once and each name once per FAILURE_TTL. */
    public function testForgedCertificateNamesDownloadTheTpayCaOnce()
    {
        $provider = $this->provider($this->cache(), 'rogue', 'production-ca');
        $expected = [CacheCertificateProvider::PRODUCTION_ROOT_CA_URL];

        for ($i = 0; $i < 20; $i++) {
            $x5u = sprintf('https://secure.tpay.com/x509/forged-%d.pem', $i % 10);
            if ($i < 10) {
                $expected[] = $x5u;
            }
            $this->assertRejected($provider, $x5u, $i < 10 ? 'not signed by Tpay CA' : 'failed recently');
        }

        self::assertSame($expected, $provider->fetched);
    }

    /** A request that may not download its signing certificate does not download the Tpay CA either. */
    public function testTpayCaIsNotDownloadedForABlockedCertificate()
    {
        $cache = $this->cache();
        $cache->set(DownloadFailureLimiter::FAILURES_KEY, sprintf('%d:%d', time(), 100), 60);
        $cache->set('cert_fail_'.md5(self::X5U), DownloadFailureLimiter::MARKER, 60);
        $provider = $this->provider($cache, 'production-valid', 'production-ca');

        $this->assertRejected($provider, self::X5U, 'failed recently');
        $this->assertRejected($provider, self::OTHER_URL, 'Too many failed certificate downloads');

        self::assertSame([], $provider->fetched);
    }

    /**
     * The address of the Tpay CA is fixed, so many unknown certificate names (global limit reached) must not
     * stop the CA from being downloaded for the certificate that Tpay really uses.
     */
    public function testGlobalLimitDoesNotBlockTheTpayCaDownload()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'production-valid', 'production-ca');
        $provider->provide(self::X5U, true);
        // both entries expire (CACHE_TTL) while other requests keep the global limit reached
        $provider->clearCachedCerts(self::X5U);
        $cache->delete('trusted_'.md5(CacheCertificateProvider::PRODUCTION_ROOT_CA_URL));
        $cache->set(DownloadFailureLimiter::FAILURES_KEY, sprintf('%d:%d', time(), 100), 60);

        self::assertTrue($provider->provide(self::X5U, true)->validateSignature());
        self::assertSame(
            [CacheCertificateProvider::PRODUCTION_ROOT_CA_URL, self::X5U, CacheCertificateProvider::PRODUCTION_ROOT_CA_URL, self::X5U],
            $provider->fetched
        );
    }

    /**
     * @param string $payload
     * @param string $x5u
     */
    private function assertInvalidSignature(CacheCertificateProvider $provider, $payload, $x5u)
    {
        try {
            $this->notification($provider, $payload, $x5u)->getNotification();
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'Invalid JWS signature'), $exception->getMessage());
        }
    }

    /**
     * @param string $x5u
     * @param string $expectedMessage
     */
    private function assertRejected(CacheCertificateProvider $provider, $x5u, $expectedMessage)
    {
        try {
            $provider->provide($x5u, true);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), $expectedMessage), $exception->getMessage());
        }
    }

    /**
     * @param string $payload
     * @param string $x5u
     * @param mixed  $signingKey private key, null for an invalid signature
     *
     * @return JWSVerifiedPaymentNotification
     */
    private function notification(CacheCertificateProvider $provider, $payload, $x5u, $signingKey = null)
    {
        $header = self::encode((string) json_encode(['alg' => 'RS256', 'x5u' => $x5u]));
        // without a key: well-formed but invalid RS256 signature (2048-bit length)
        $signature = str_repeat("\x5A", 256);
        if (null !== $signingKey) {
            openssl_sign($header.'.'.self::encode($payload), $signature, $signingKey, OPENSSL_ALGO_SHA256);
        }
        $signature = self::encode($signature);

        return new JWSVerifiedPaymentNotification(
            $provider,
            '1234567890',
            true,
            new RequestParserMock('application/x-www-form-urlencoded', null, $payload, $header.'..'.$signature),
            1
        );
    }

    /**
     * @param string $value
     *
     * @return string
     */
    private static function encode($value)
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /** @return Cache */
    private function cache()
    {
        return new class () extends Cache {
            /** @var array<array{string, int}> */
            public $ttls = [];

            public function __construct()
            {
                parent::__construct(new Pool(new ArrayCache()));
            }

            public function set($key, $value, $ttl)
            {
                if (0 === strpos($key, 'cert_fail_')) {
                    $this->ttls[] = [$key, $ttl];
                }
                parent::set($key, $value, $ttl);
            }
        };
    }

    /**
     * @param null|string $leaf   name of the test signing certificate, null = download fails
     * @param null|string $tpayCa "root": the test root CA is passed to the constructor and no CA is downloaded;
     *                            otherwise the CA is downloaded: "production-ca" serves the test CA bundle,
     *                            another name serves that test certificate, null = download fails
     *
     * @return CacheCertificateProvider
     */
    private function provider(Cache $cache, $leaf, $tpayCa = 'root')
    {
        return new class ($cache, $leaf, $tpayCa) extends CacheCertificateProvider {
            /** @var array<string> */
            public $fetched = [];

            /** @var null|string */
            private $leaf;

            /** @var null|string */
            private $tpayCa;

            public function __construct(Cache $cache, $leaf, $tpayCa)
            {
                parent::__construct($cache, 'root' === $tpayCa ? CertificateFactory::pem('root') : null);
                $this->leaf = $leaf;
                $this->tpayCa = $tpayCa;
            }

            /** @param null|string $leaf served from now on for every URL other than the Tpay CA */
            public function serve($leaf)
            {
                $this->leaf = $leaf;
            }

            protected function getFile($url)
            {
                $this->fetched[] = $url;
                $name = self::PRODUCTION_ROOT_CA_URL === $url ? $this->tpayCa : $this->leaf;
                if (null === $name) {
                    throw new TpayException('Unable to download certificate');
                }

                return 'production-ca' === $name ? CertificateFactory::caBundle(true) : CertificateFactory::pem($name);
            }
        };
    }
}
