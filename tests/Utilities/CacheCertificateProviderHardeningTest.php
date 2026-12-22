<?php

namespace Tpay\Tests\OpenApi\Utilities;

use Doctrine\Common\Cache\ArrayCache;
use PHPUnit\Framework\TestCase;
use PSX\Cache\Pool;
use ReflectionProperty;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\CacheCertificateProvider;
use Tpay\OpenApi\Utilities\phpseclib\File\X509;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Tests\OpenApi\Mock\CertificateFactory;

/**
 * Certificate validation and caching, and the Tpay CA: downloaded from the fixed Tpay address by default,
 * or passed to the constructor.
 *
 * Certificates are generated on the fly by CertificateFactory: root (test root CA), valid (signed by root),
 * expired and future (signed by root, outside validity period), rogue (self-signed, same subject as root),
 * other (unrelated CA).
 *
 * @covers \Tpay\OpenApi\Utilities\CacheCertificateProvider
 */
class CacheCertificateProviderHardeningTest extends TestCase
{
    const X5U = 'https://secure.tpay.com/x509/notifications-jws.pem';

    public function testValidCertificateIsCachedAfterValidation()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid', self::fixture('root'));

        $x509 = $provider->provide(self::X5U, true);

        self::assertTrue($x509->validateSignature());
        self::assertSame(self::fixture('valid'), $cache->get('cert_'.md5(self::X5U)));

        // second call is served from cache; a root CA passed to the constructor is never downloaded
        $provider->provide(self::X5U, true);
        self::assertSame([self::X5U], $provider->fetched);
    }

    /**
     * @dataProvider rejectedCertificateProvider
     *
     * @param string $leaf
     * @param string $expectedMessage
     */
    public function testRejectedCertificateIsNotCached($leaf, $expectedMessage)
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, $leaf, self::fixture('root'));

        try {
            $provider->provide(self::X5U, true);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), $expectedMessage), $exception->getMessage());
        }

        self::assertNull($cache->get('cert_'.md5(self::X5U)));
        self::assertSame([self::X5U], $provider->fetched);
    }

    public function rejectedCertificateProvider()
    {
        return [
            'not signed by the root CA' => ['rogue', 'not signed by Tpay CA'],
            'signed by an unrelated CA' => ['other', 'not signed by Tpay CA'],
            'garbage instead of a certificate' => ['garbage', 'not signed by Tpay CA'],
            'text instead of a certificate' => ['text', 'not signed by Tpay CA'],
            'expired' => ['expired', 'expired or not yet valid'],
            'not yet valid' => ['future', 'expired or not yet valid'],
        ];
    }

    /**
     * @dataProvider invalidRootCaProvider
     *
     * @param string $rootCa
     */
    public function testInvalidRootCaIsRejectedBeforeAnyDownload($rootCa)
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid', $rootCa);

        try {
            $provider->provide(self::X5U, true);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'CA certificate is invalid'));
        }

        self::assertNull($cache->get('cert_'.md5(self::X5U)));
        self::assertNull($cache->get(self::caKey(true)));
        self::assertSame([], $provider->fetched);
    }

    public function invalidRootCaProvider()
    {
        return [
            'garbage' => [CertificateFactory::GARBAGE],
            'empty' => [''],
            'PEM armor with a text' => ["-----BEGIN CERTIFICATE-----\nFALSE\n-----END CERTIFICATE-----\n"],
            'PEM armor without a certificate' => ["-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----\n"],
        ];
    }

    /** An expired certificate of the CA bundle is not trusted; the others still are. */
    public function testExpiredCertificateOfTheRootCaIsNotTrusted()
    {
        $provider = $this->provider($this->cache(), 'valid', self::fixture('expired').self::fixture('root'));
        self::assertTrue($provider->provide(self::X5U, true)->validateSignature());

        $provider = $this->provider($this->cache(), 'valid', self::fixture('expired'));
        try {
            $provider->provide(self::X5U, true);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertSame('Tpay CA certificate is expired or not yet valid', $exception->getMessage());
        }
        self::assertSame([], $provider->fetched);
    }

    /** Signatures are validated without fetching issuers from URLs in the certificate; the global setting is restored. */
    public function testUrlFetchIsDisabledOnlyDuringValidation()
    {
        $property = new ReflectionProperty((string) get_parent_class(new X509()), 'disable_url_fetch');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true); // no effect (and deprecated in 8.5) since PHP 8.1
        }
        self::assertFalse($property->getValue());

        self::assertTrue($this->provider($this->cache(), 'valid', self::fixture('root'))->provide(self::X5U, true)->validateSignature());
        self::assertFalse($property->getValue());

        X509::disableURLFetch();
        try {
            $this->provider($this->cache(), 'valid', self::fixture('root'))->provide(self::X5U, true);
            self::assertTrue($property->getValue());
        } finally {
            X509::enableURLFetch();
        }
    }

    /** A custom root CA file may hold several certificates (e.g. the old and the new root CA during a rotation). */
    public function testEveryCertificateOfTheRootCaIsTrusted()
    {
        $provider = $this->provider($this->cache(), 'valid', self::fixture('other').self::fixture('root'));

        self::assertTrue($provider->provide(self::X5U, true)->validateSignature());
    }

    /**
     * Without a custom root CA the Tpay CA is downloaded from the fixed address of the environment, before
     * the signing certificate, and cached.
     *
     * @dataProvider environmentProvider
     *
     * @param bool   $productionMode
     * @param string $caUrl
     */
    public function testTpayCaIsDownloadedOnceAndCached($productionMode, $caUrl)
    {
        $cache = $this->cache();
        $leaf = $productionMode ? 'production-valid' : 'sandbox-valid';
        $provider = $this->provider($cache, $leaf, null, CertificateFactory::caBundle($productionMode));

        self::assertTrue($provider->provide(self::X5U, $productionMode)->validateSignature());
        self::assertSame([$caUrl, self::X5U], $provider->fetched);
        self::assertSame(CertificateFactory::caBundle($productionMode), $cache->get('trusted_'.md5($caUrl)));

        // the signing certificate is dropped (e.g. rotated): the cached CA is used again
        $provider->clearCachedCerts(self::X5U);
        self::assertTrue($provider->provide(self::X5U, $productionMode)->validateSignature());
        self::assertSame([$caUrl, self::X5U, self::X5U], $provider->fetched);
    }

    /**
     * The intermediate CA separates the environments: both CA files end with the same root CA.
     *
     * @dataProvider environmentProvider
     *
     * @param bool $productionMode
     */
    public function testSigningCertificateOfTheOtherEnvironmentIsRejected($productionMode)
    {
        $cache = $this->cache();
        $leaf = $productionMode ? 'sandbox-valid' : 'production-valid';
        $provider = $this->provider($cache, $leaf, null, CertificateFactory::caBundle($productionMode));

        try {
            $provider->provide(self::X5U, $productionMode);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'not signed by Tpay CA'), $exception->getMessage());
        }
        self::assertNull($cache->get('cert_'.md5(self::X5U)));
    }

    public function environmentProvider()
    {
        return [
            'production' => [true, CacheCertificateProvider::PRODUCTION_ROOT_CA_URL],
            'sandbox' => [false, CacheCertificateProvider::SANDBOX_ROOT_CA_URL],
        ];
    }

    public function testCustomRootCaIsNotDownloaded()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid', self::fixture('root'), CertificateFactory::caBundle(true));

        self::assertTrue($provider->provide(self::X5U, true)->validateSignature());
        self::assertSame([self::X5U], $provider->fetched);
        self::assertNull($cache->get(self::caKey(true)));

        // and the downloaded CA is not trusted next to the custom one
        $provider = $this->provider($this->cache(), 'production-valid', self::fixture('root'), CertificateFactory::caBundle(true));
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('not signed by Tpay CA');
        $provider->provide(self::X5U, true);
    }

    /**
     * @dataProvider invalidRootCaProvider
     *
     * @param string $downloadedCa
     */
    public function testInvalidDownloadedTpayCaIsNotCached($downloadedCa)
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'production-valid', null, $downloadedCa);

        foreach (['CA certificate is invalid', 'failed recently'] as $expectedMessage) {
            try {
                $provider->provide(self::X5U, true);
                self::fail('TpayException expected');
            } catch (TpayException $exception) {
                self::assertNotFalse(strpos($exception->getMessage(), $expectedMessage), $exception->getMessage());
            }
        }

        self::assertNull($cache->get(self::caKey(true)));
        self::assertNull($cache->get('cert_'.md5(self::X5U)));
        // one download of the CA, the signing certificate is not downloaded at all
        self::assertSame([CacheCertificateProvider::PRODUCTION_ROOT_CA_URL], $provider->fetched);
    }

    public function testInvalidCachedTpayCaIsEvictedAndDownloadedAgain()
    {
        $cache = $this->cache();
        $cache->set(self::caKey(true), CertificateFactory::GARBAGE, 60);
        $provider = $this->provider($cache, 'production-valid', null, CertificateFactory::caBundle(true));

        try {
            $provider->provide(self::X5U, true);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'CA certificate is invalid'));
        }
        self::assertNull($cache->get(self::caKey(true)));
        self::assertSame([], $provider->fetched);

        self::assertTrue($provider->provide(self::X5U, true)->validateSignature());
        self::assertSame([CacheCertificateProvider::PRODUCTION_ROOT_CA_URL, self::X5U], $provider->fetched);
    }

    /** A rejected signing certificate does not evict the cached CA. */
    public function testRejectedSigningCertificateKeepsTheCachedTpayCa()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'rogue', null, CertificateFactory::caBundle(true));

        try {
            $provider->provide(self::X5U, true);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'not signed by Tpay CA'));
        }

        self::assertSame(CertificateFactory::caBundle(true), $cache->get(self::caKey(true)));
    }

    public function testClearCachedCerts()
    {
        $cache = $this->cache();
        $provider = $this->provider($cache, 'valid', self::fixture('root'));
        $provider->provide(self::X5U, true);

        $provider->clearCachedCerts(self::X5U);

        self::assertNull($cache->get('cert_'.md5(self::X5U)));
    }

    public function testDownloadAcceptsHttpsOnly()
    {
        $provider = new CacheCertificateProvider($this->cache(), self::fixture('root'));

        foreach (['http://secure.tpay.com/x509/a.pem', 'file:///etc/passwd', 'ftp://secure.tpay.com/a.pem'] as $url) {
            try {
                $provider->provide($url, true);
                self::fail('TpayException expected for '.$url);
            } catch (TpayException $exception) {
                self::assertNotFalse(strpos($exception->getMessage(), 'must use https'));
            }
        }
    }

    public function testDownloadFailureIsNotCached()
    {
        $cache = $this->cache();
        $provider = new CacheCertificateProvider($cache, self::fixture('root'));
        $url = 'https://127.0.0.1:1/x509/notifications-jws.pem';

        try {
            $provider->provide($url, true);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), 'Unable to download certificate'));
        }
        self::assertNull($cache->get('cert_'.md5($url)));
    }

    /**
     * @param string $name
     *
     * @return string
     */
    public static function fixture($name)
    {
        return CertificateFactory::pem($name);
    }

    /**
     * @param bool $productionMode
     *
     * @return string cache key of the downloaded Tpay CA
     */
    private static function caKey($productionMode)
    {
        return 'trusted_'.md5(
            $productionMode ? CacheCertificateProvider::PRODUCTION_ROOT_CA_URL : CacheCertificateProvider::SANDBOX_ROOT_CA_URL
        );
    }

    /** @return Cache */
    private function cache()
    {
        return new Cache(new Pool(new ArrayCache()));
    }

    /**
     * @param string      $leaf   name of the test certificate served as the signing certificate
     * @param null|string $rootCa PEM passed to the constructor, null = the Tpay CA is downloaded
     * @param null|string $tpayCa content served at the fixed address of the Tpay CA
     *
     * @return CacheCertificateProvider
     */
    private function provider(Cache $cache, $leaf, $rootCa = null, $tpayCa = null)
    {
        return new class ($cache, $leaf, $rootCa, $tpayCa) extends CacheCertificateProvider {
            /** @var array<string> */
            public $fetched = [];

            /** @var string */
            private $leaf;

            /** @var null|string */
            private $tpayCa;

            public function __construct(Cache $cache, $leaf, $rootCa, $tpayCa)
            {
                parent::__construct($cache, $rootCa);
                $this->leaf = $leaf;
                $this->tpayCa = $tpayCa;
            }

            protected function getFile($url)
            {
                $this->fetched[] = $url;
                if (in_array($url, [self::PRODUCTION_ROOT_CA_URL, self::SANDBOX_ROOT_CA_URL], true)) {
                    return (string) $this->tpayCa;
                }

                return CacheCertificateProviderHardeningTest::fixture($this->leaf);
            }
        };
    }
}
