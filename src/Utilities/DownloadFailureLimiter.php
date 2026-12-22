<?php

namespace Tpay\OpenApi\Utilities;

/**
 * Limits failed certificate downloads:
 *  - a URL that failed is not requested again for $window seconds (negative cache),
 *  - at most $limit downloads of any URL checked with $globalLimit may fail within $window seconds,
 *  - a URL that served a valid certificate is exempt from the global limit.
 * CacheCertificateProvider does not apply the global limit to Tpay signing certificate URLs: anonymous requests
 * with made-up names must not block the download of the real certificate (CL-26-010).
 * The counter is best-effort: PSR caches have no atomic increment.
 *
 * @internal
 */
final class DownloadFailureLimiter
{
    const FAILURES_KEY = 'cert_download_failures';

    /** A URL that served a valid certificate is exempt from the global limit for this many seconds. */
    const KNOWN_URL_TTL = 2592000;

    /** Only this value counts: cache adapters that return false, '' or 0 for a miss (e.g. WordPress transients) must not block anything. */
    const MARKER = 'tpay';

    /** @var Cache */
    private $cache;

    /** @var int */
    private $limit;

    /** @var int */
    private $window;

    /** @var callable(): int */
    private $clock;

    /** @param null|callable(): int $clock current Unix time, time() by default */
    public function __construct(Cache $cache, int $limit, int $window, ?callable $clock = null)
    {
        $this->cache = $cache;
        $this->limit = $limit;
        $this->window = $window;
        $this->clock = null === $clock ? 'time' : $clock;
    }

    /**
     * @param bool $globalLimit false for the Tpay CA and Tpay signing certificate URLs: only the negative cache applies to them
     *
     * @throws TpayException
     */
    public function assertAllowed(string $url, bool $globalLimit = true): void
    {
        if (self::MARKER === $this->cache->get('cert_fail_'.md5($url))) {
            throw new TpayException('Certificate download failed recently, retry later');
        }
        if ($globalLimit && $this->window()[1] >= $this->limit && self::MARKER !== $this->cache->get('cert_known_'.md5($url))) {
            throw new TpayException('Too many failed certificate downloads, retry later');
        }
    }

    public function registerFailure(string $url): void
    {
        [$start, $failures] = $this->window();
        $this->cache->set('cert_fail_'.md5($url), self::MARKER, $this->window);
        $this->cache->set(self::FAILURES_KEY, $start.':'.($failures + 1), $this->window);
    }

    public function registerSuccess(string $url): void
    {
        $this->cache->set('cert_known_'.md5($url), self::MARKER, self::KNOWN_URL_TTL);
    }

    /** @return array{int, int} start of the current window and the failures in it, stored as "<start>:<failures>" */
    private function window(): array
    {
        $now = (int) ($this->clock)();
        $value = $this->cache->get(self::FAILURES_KEY);
        if (is_string($value) && 1 === preg_match('/^(\d{1,12}):(\d{1,9})$/D', $value, $matches) && $now - (int) $matches[1] < $this->window) {
            return [(int) $matches[1], (int) $matches[2]];
        }

        return [$now, 0];
    }
}
