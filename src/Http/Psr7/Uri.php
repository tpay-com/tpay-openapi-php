<?php

namespace Tpay\OpenApi\Http\Psr7;

use InvalidArgumentException;
use Psr\Http\Message\UriInterface;

/**
 * Minimal URI value object: components are kept as given (the SDK validates and encodes API paths itself).
 *
 * @internal not covered by the backward compatibility promise; it may be replaced by another PSR-7 implementation
 */
final class Uri implements UriInterface
{
    const DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    /** @var string */
    private $scheme = '';

    /** @var string */
    private $userInfo = '';

    /** @var string */
    private $host = '';

    /** @var null|int */
    private $port;

    /** @var string */
    private $path = '';

    /** @var string */
    private $query = '';

    /** @var string */
    private $fragment = '';

    /** @param string $uri */
    public function __construct($uri = '')
    {
        if ('' === $uri) {
            return;
        }
        $parts = 1 === preg_match('/[\x00-\x20\x7F]/', $uri) ? false : parse_url($uri);
        if (false === $parts) {
            throw new InvalidArgumentException('Invalid URI');
        }
        $this->scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        $this->host = isset($parts['host']) ? strtolower($parts['host']) : '';
        $this->userInfo = isset($parts['user']) ? $parts['user'].(isset($parts['pass']) ? ':'.$parts['pass'] : '') : '';
        $this->port = isset($parts['port']) ? $this->filterPort($parts['port']) : null;
        $this->path = isset($parts['path']) ? $parts['path'] : '';
        $this->query = isset($parts['query']) ? $parts['query'] : '';
        $this->fragment = isset($parts['fragment']) ? $parts['fragment'] : '';
    }

    public function __toString(): string
    {
        $uri = '' === $this->scheme ? '' : $this->scheme.':';
        $authority = $this->getAuthority();
        if ('' !== $authority) {
            $uri .= '//'.$authority;
        }
        $path = $this->path;
        if ('' !== $authority && '' !== $path && '/' !== $path[0]) {
            $path = '/'.$path;
        }
        $uri .= $path;
        if ('' !== $this->query) {
            $uri .= '?'.$this->query;
        }
        if ('' !== $this->fragment) {
            $uri .= '#'.$this->fragment;
        }

        return $uri;
    }

    public function getScheme(): string
    {
        return $this->scheme;
    }

    public function getAuthority(): string
    {
        if ('' === $this->host) {
            return '';
        }
        $authority = '' === $this->userInfo ? $this->host : $this->userInfo.'@'.$this->host;

        return null === $this->getPort() ? $authority : $authority.':'.$this->port;
    }

    public function getUserInfo(): string
    {
        return $this->userInfo;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): ?int
    {
        $isDefault = isset(self::DEFAULT_PORTS[$this->scheme]) && self::DEFAULT_PORTS[$this->scheme] === $this->port;

        return $isDefault ? null : $this->port;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getQuery(): string
    {
        return $this->query;
    }

    public function getFragment(): string
    {
        return $this->fragment;
    }

    /** @return static */
    public function withScheme($scheme): UriInterface
    {
        return $this->with('scheme', strtolower((string) $scheme));
    }

    /** @return static */
    public function withUserInfo($user, $password = null): UriInterface
    {
        return $this->with('userInfo', null === $password || '' === $password ? (string) $user : $user.':'.$password);
    }

    /** @return static */
    public function withHost($host): UriInterface
    {
        return $this->with('host', strtolower((string) $host));
    }

    /** @return static */
    public function withPort($port): UriInterface
    {
        return $this->with('port', null === $port ? null : $this->filterPort($port));
    }

    /** @return static */
    public function withPath($path): UriInterface
    {
        return $this->with('path', (string) $path);
    }

    /** @return static */
    public function withQuery($query): UriInterface
    {
        return $this->with('query', ltrim((string) $query, '?'));
    }

    /** @return static */
    public function withFragment($fragment): UriInterface
    {
        return $this->with('fragment', ltrim((string) $fragment, '#'));
    }

    /**
     * @param string $component
     * @param mixed  $value
     *
     * @return static
     */
    private function with($component, $value)
    {
        if (is_string($value) && 1 === preg_match('/[\x00-\x20\x7F]/', $value)) {
            throw new InvalidArgumentException('Invalid URI component');
        }
        $new = clone $this;
        $new->{$component} = $value;

        return $new;
    }

    /**
     * @param mixed $port
     *
     * @return int
     */
    private function filterPort($port)
    {
        $port = (int) $port;
        if ($port < 0 || $port > 65535) {
            throw new InvalidArgumentException('Invalid URI port');
        }

        return $port;
    }
}
