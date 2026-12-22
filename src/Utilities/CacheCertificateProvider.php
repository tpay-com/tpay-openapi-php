<?php

namespace Tpay\OpenApi\Utilities;

use Exception;
use ReflectionProperty;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Utilities\phpseclib\File\X509;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;

/** @psalm-api */
class CacheCertificateProvider implements RefreshableCertificateProvider
{
    /** The Tpay CA bundle (intermediate and root CA) of the production environment. */
    const PRODUCTION_ROOT_CA_URL = JWSVerifiedPaymentNotification::PRODUCTION_PREFIX.'/x509/tpay-jws-root.pem';

    /** The Tpay CA bundle (intermediate and root CA) of the sandbox environment. */
    const SANDBOX_ROOT_CA_URL = JWSVerifiedPaymentNotification::SANDBOX_PREFIX.'/x509/tpay-jws-root.pem';

    const CACHE_TTL = 7200;
    const MAX_CERTIFICATE_SIZE = 65536;

    /** Negative cache: a certificate URL that failed (download or validation) is not requested again for this many seconds. */
    const FAILURE_TTL = 60;

    /**
     * At most this many failed downloads, of any URL that is not a Tpay signing certificate URL, are made within
     * FAILURE_TTL seconds (see DownloadFailureLimiter). Tpay certificate URLs accepted in x5u
     * (JWSVerifiedPaymentNotification::isCertificateUrl()) are limited only per URL, so failures caused by
     * made-up names cannot block the download of the real certificate.
     */
    const FAILURE_LIMIT = 5;

    /** A cached signing certificate is downloaded again by refresh() at most once per this many seconds. */
    const REFRESH_INTERVAL = 60;

    /** @var Cache */
    private $cache;

    /** @var null|string */
    private $rootCa;

    /** @var Transport */
    private $transport;

    /** @var DownloadFailureLimiter */
    private $limiter;

    /**
     * @param null|string    $rootCa    PEM with one or more trusted CA certificates, used instead of the Tpay CA
     *                                  downloaded from PRODUCTION_ROOT_CA_URL / SANDBOX_ROOT_CA_URL (nothing is
     *                                  downloaded for the CA then)
     * @param null|Transport $transport PSR-18 client and PSR-17 factories used to download the certificates;
     *                                  default: Guzzle when installed, otherwise the built-in cURL client
     */
    public function __construct(Cache $cache, ?string $rootCa = null, ?Transport $transport = null)
    {
        $this->cache = $cache;
        $this->rootCa = $rootCa;
        $this->transport = null === $transport ? new Transport() : $transport;
        $this->limiter = new DownloadFailureLimiter($cache, self::FAILURE_LIMIT, self::FAILURE_TTL);
    }

    /**
     * Returns the signing certificate only if it is signed by a trusted Tpay CA and is currently valid.
     * The Tpay CA is downloaded from a fixed Tpay address (never from an address taken from the request) and cached
     * for CACHE_TTL. The signing certificate is cached only after a successful validation.
     * Failed downloads and validations are limited by DownloadFailureLimiter.
     *
     * @throws TpayException
     *
     * @return X509
     */
    public function provide(string $certificatePath, bool $productionMode = true)
    {
        // one cache entry (and one download) per certificate, whatever form of the URL was given
        $certificatePath = self::canonicalUrl($certificatePath);
        $globalLimit = !JWSVerifiedPaymentNotification::isCertificateUrl($certificatePath);
        $cacheKey = 'cert_'.md5($certificatePath);

        $certificate = $this->cache->get($cacheKey);
        $fromCache = is_string($certificate) && '' !== $certificate;
        if (!$fromCache) {
            // checked before the Tpay CA is downloaded: a request that may not download its certificate downloads nothing
            $this->limiter->assertAllowed($certificatePath, $globalLimit);
        }
        $x509 = $this->trustedStore($productionMode);
        if (!$fromCache) {
            $certificate = $this->download($certificatePath, $globalLimit);
        }

        try {
            $signed = false !== $x509->loadX509($certificate) && self::validateSignatureOffline($x509);
        } catch (Exception $exception) {
            // phpseclib 3 with ext-sodium throws for a text that is not valid base64 instead of returning false
            $signed = false;
        }
        if (!$signed) {
            $this->rejectCertificate($fromCache, $cacheKey, $certificatePath);

            throw new TpayException('Signing certificate is not signed by Tpay CA certificate');
        }
        if (!$x509->validateDate()) {
            $this->rejectCertificate($fromCache, $cacheKey, $certificatePath);

            throw new TpayException('Signing certificate is expired or not yet valid');
        }

        if (!$fromCache) {
            $this->cache->set($cacheKey, $certificate, self::CACHE_TTL);
            $this->limiter->registerSuccess($certificatePath);
        }

        return $x509;
    }

    /**
     * Downloads the signing certificate again, bypassing the cache, at most once per REFRESH_INTERVAL per URL.
     * Called by JWSVerifiedPaymentNotification when a signature does not verify with the cached certificate
     * (a certificate rotated under the same name). When the download or validation fails, the cached
     * certificate is kept.
     *
     * @throws TpayException
     *
     * @return null|X509 null when the certificate was refreshed recently or has not changed
     */
    public function refresh(string $certificatePath, bool $productionMode = true): ?X509
    {
        $certificatePath = self::canonicalUrl($certificatePath);
        $cacheKey = 'cert_'.md5($certificatePath);
        $refreshKey = 'cert_refresh_'.md5($certificatePath);
        if (DownloadFailureLimiter::MARKER === $this->cache->get($refreshKey)) {
            return null;
        }
        $this->cache->set($refreshKey, DownloadFailureLimiter::MARKER, self::REFRESH_INTERVAL);

        $cached = $this->cache->get($cacheKey);
        $this->cache->delete($cacheKey);

        try {
            $x509 = $this->provide($certificatePath, $productionMode);
        } catch (TpayException $exception) {
            if (is_string($cached) && '' !== $cached) {
                $this->cache->set($cacheKey, $cached, self::CACHE_TTL);
            }

            throw $exception;
        }

        return $cached === $this->cache->get($cacheKey) ? null : $x509;
    }

    /**
     * Drops the cached signing certificate. The Tpay CA stays cached.
     * Not called by the SDK itself: see refresh().
     */
    public function clearCachedCerts(string $certificatePath)
    {
        $this->cache->delete('cert_'.md5(self::canonicalUrl($certificatePath)));
    }

    /**
     * Downloads a certificate over HTTPS only. Timeouts, TLS verification and not following redirects are the job
     * of the HTTP client (see Transport): only a direct 200 response is accepted. The body is read in chunks and
     * reading stops as soon as it exceeds MAX_CERTIFICATE_SIZE.
     *
     * @param string $url
     *
     * @throws TpayException
     *
     * @return string
     */
    protected function getFile($url)
    {
        if (!is_string($url) || 0 !== strpos($url, 'https://')) {
            throw new TpayException('Certificate URL must use https');
        }

        try {
            $response = $this->transport->send('GET', $url);
        } catch (TpayException $exception) {
            throw new TpayException('Unable to download certificate');
        }
        if (200 !== $response->getStatusCode()) {
            throw new TpayException('Unable to download certificate');
        }
        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $size = $body->getSize();
        if (null !== $size && $size > self::MAX_CERTIFICATE_SIZE) {
            throw new TpayException('Certificate is too large');
        }
        $content = '';
        while (!$body->eof()) {
            $chunk = $body->read(8192);
            if ('' === $chunk) {
                break;
            }
            $content .= $chunk;
            if (strlen($content) > self::MAX_CERTIFICATE_SIZE) {
                throw new TpayException('Certificate is too large');
            }
        }
        if ('' === $content) {
            throw new TpayException('Unable to download certificate');
        }

        return $content;
    }

    /**
     * The trusted CA certificates: the PEM passed to the constructor, otherwise the Tpay CA of the environment,
     * from cache or downloaded. Every currently valid certificate of the PEM (intermediate and root CA) is trusted;
     * the intermediate CA is what separates production from sandbox.
     *
     * @param bool $productionMode
     *
     * @throws TpayException
     *
     * @return X509
     */
    private function trustedStore($productionMode)
    {
        if (null !== $this->rootCa) {
            return self::loadTrusted($this->rootCa);
        }

        $url = $productionMode ? self::PRODUCTION_ROOT_CA_URL : self::SANDBOX_ROOT_CA_URL;
        $cacheKey = 'trusted_'.md5($url);
        $trusted = $this->cache->get($cacheKey);
        $fromCache = is_string($trusted) && '' !== $trusted;
        if (!$fromCache) {
            // The address is fixed, so the global limit of made-up certificate names does not apply to it:
            // the per-URL negative cache already allows one failed download per FAILURE_TTL.
            $trusted = $this->download($url, false);
        }

        try {
            $x509 = self::loadTrusted($trusted);
        } catch (TpayException $exception) {
            $this->rejectCertificate($fromCache, $cacheKey, $url);

            throw $exception;
        }
        if (!$fromCache) {
            $this->cache->set($cacheKey, $trusted, self::CACHE_TTL);
        }

        return $x509;
    }

    /**
     * @param mixed $pem
     *
     * @throws TpayException
     *
     * @return X509 with every currently valid certificate of the PEM loaded as a trusted CA
     */
    private static function loadTrusted($pem)
    {
        $x509 = new X509();
        $pattern = '/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s';
        if (!is_string($pem) || 0 === (int) preg_match_all($pattern, $pem, $certificates)) {
            throw new TpayException('Tpay CA certificate is invalid');
        }
        $trusted = 0;
        foreach ($certificates[0] as $certificate) {
            try {
                $ca = new X509();
                $loaded = false !== $ca->loadX509($certificate);
                $current = $loaded && $ca->validateDate();
                $loaded = $loaded && (!$current || false !== $x509->loadCA($certificate));
            } catch (Exception $exception) {
                $loaded = false;
                $current = false;
            }
            if (!$loaded) {
                throw new TpayException('Tpay CA certificate is invalid');
            }
            if ($current) {
                $trusted++;
            }
        }
        if (0 === $trusted) {
            throw new TpayException('Tpay CA certificate is expired or not yet valid');
        }

        return $x509;
    }

    /**
     * Validates the signature of the loaded certificate without fetching missing issuers from URLs in the
     * certificate (phpseclib "URL fetch"); the previous global setting of phpseclib is restored.
     */
    private static function validateSignatureOffline(X509 $x509): bool
    {
        $wasDisabled = self::isUrlFetchDisabled($x509);
        $x509::disableURLFetch();

        try {
            return true === $x509->validateSignature();
        } finally {
            if (!$wasDisabled) {
                $x509::enableURLFetch();
            }
        }
    }

    /** @psalm-suppress UnusedMethodCall setAccessible() is needed before PHP 8.1 only */
    private static function isUrlFetchDisabled(X509 $x509): bool
    {
        $class = (string) get_parent_class($x509);
        if (!property_exists($class, 'disable_url_fetch')) {
            return false;
        }
        $property = new ReflectionProperty($class, 'disable_url_fetch');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }

        return true === $property->getValue();
    }

    /**
     * Path without dot-segments and empty segments; scheme, host, query and fragment unchanged.
     * Not a full RFC 3986 normalization: it only makes the forms of one URL share a cache key.
     */
    private static function canonicalUrl(string $url): string
    {
        if (1 !== preg_match('#^([a-z][a-z0-9+.\-]*://[^/?\#]*)([^?\#]*)(.*)$#Dis', $url, $matches)) {
            return $url;
        }
        $segments = [];
        foreach (explode('/', $matches[2]) as $segment) {
            if ('..' === $segment) {
                array_pop($segments);
            } elseif ('' !== $segment && '.' !== $segment) {
                $segments[] = $segment;
            }
        }
        $path = '/'.implode('/', $segments);
        if ([] !== $segments && '/' === substr($matches[2], -1)) {
            $path .= '/';
        }

        return $matches[1].$path.$matches[3];
    }

    /**
     * @param string $url
     * @param bool   $globalLimit false for the fixed address of the Tpay CA
     *
     * @throws TpayException
     *
     * @return string
     */
    private function download($url, $globalLimit = true)
    {
        $this->limiter->assertAllowed($url, $globalLimit);

        try {
            return $this->getFile($url);
        } catch (TpayException $exception) {
            $this->limiter->registerFailure($url);

            throw $exception;
        }
    }

    /**
     * A certificate from cache that fails validation is evicted (and downloaded again next time);
     * a freshly downloaded one is counted as a failed download.
     *
     * @param bool   $fromCache
     * @param string $cacheKey
     * @param string $url
     */
    private function rejectCertificate($fromCache, $cacheKey, $url)
    {
        if ($fromCache) {
            $this->cache->delete($cacheKey);

            return;
        }
        $this->limiter->registerFailure($url);
    }
}
