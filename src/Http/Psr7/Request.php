<?php

namespace Tpay\OpenApi\Http\Psr7;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * @internal not covered by the backward compatibility promise; it may be replaced by another PSR-7 implementation
 */
final class Request implements RequestInterface
{
    use MessageTrait;

    /** @var string */
    private $method;

    /** @var UriInterface */
    private $uri;

    /** @var null|string */
    private $requestTarget;

    /**
     * @param string              $method
     * @param string|UriInterface $uri
     */
    public function __construct($method, $uri)
    {
        $this->method = (string) $method;
        $this->uri = $uri instanceof UriInterface ? $uri : new Uri((string) $uri);
        $this->setHostHeader();
    }

    public function getRequestTarget(): string
    {
        if (null !== $this->requestTarget) {
            return $this->requestTarget;
        }
        $target = '' === $this->uri->getPath() ? '/' : $this->uri->getPath();

        return '' === $this->uri->getQuery() ? $target : $target.'?'.$this->uri->getQuery();
    }

    /** @return static */
    public function withRequestTarget($requestTarget): RequestInterface
    {
        $new = clone $this;
        $new->requestTarget = (string) $requestTarget;

        return $new;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    /** @return static */
    public function withMethod($method): RequestInterface
    {
        $new = clone $this;
        $new->method = (string) $method;

        return $new;
    }

    public function getUri(): UriInterface
    {
        return $this->uri;
    }

    /** @return static */
    public function withUri(UriInterface $uri, $preserveHost = false): RequestInterface
    {
        $new = clone $this;
        $new->uri = $uri;
        if (!$preserveHost || !$new->hasHeader('Host')) {
            $new->setHostHeader();
        }

        return $new;
    }

    private function setHostHeader()
    {
        $host = $this->uri->getHost();
        if ('' === $host) {
            return;
        }
        if (null !== $this->uri->getPort()) {
            $host .= ':'.$this->uri->getPort();
        }
        $name = isset($this->headerNames['host']) ? $this->headerNames['host'] : 'Host';
        $this->headerNames['host'] = $name;
        // the Host header goes first (RFC 7230 5.4)
        $this->headers = [$name => [$host]] + $this->headers;
    }
}
