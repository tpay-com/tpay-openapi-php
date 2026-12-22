<?php

namespace Tpay\OpenApi\Http\Psr7;

use InvalidArgumentException;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Method signatures have no parameter types on purpose: this way the classes are compatible with
 * psr/http-message 1.x (PHP 7.1) and 2.x.
 *
 * @internal not covered by the backward compatibility promise; it may be replaced by another PSR-7 implementation
 */
trait MessageTrait
{
    /** @var string */
    private $protocolVersion = '1.1';

    /** @var array<string, array<string>> values by header name as given */
    private $headers = [];

    /** @var array<string, string> header name as given by its lower-case form */
    private $headerNames = [];

    /** @var null|StreamInterface */
    private $body;

    public function getProtocolVersion(): string
    {
        return $this->protocolVersion;
    }

    /** @return static */
    public function withProtocolVersion($version): MessageInterface
    {
        $new = clone $this;
        $new->protocolVersion = (string) $version;

        return $new;
    }

    /** @return array<string, array<string>> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function hasHeader($name): bool
    {
        return isset($this->headerNames[strtolower((string) $name)]);
    }

    /** @return array<string> */
    public function getHeader($name): array
    {
        $name = strtolower((string) $name);

        return isset($this->headerNames[$name]) ? $this->headers[$this->headerNames[$name]] : [];
    }

    public function getHeaderLine($name): string
    {
        return implode(', ', $this->getHeader($name));
    }

    /** @return static */
    public function withHeader($name, $value): MessageInterface
    {
        $values = self::headerValues($name, $value);
        $new = $this->withoutHeader($name);
        $new->headerNames[strtolower($name)] = $name;
        $new->headers[$name] = $values;

        return $new;
    }

    /** @return static */
    public function withAddedHeader($name, $value): MessageInterface
    {
        if (!$this->hasHeader($name)) {
            return $this->withHeader($name, $value);
        }
        $values = self::headerValues($name, $value);
        $new = clone $this;
        $name = $new->headerNames[strtolower($name)];
        $new->headers[$name] = array_merge($new->headers[$name], $values);

        return $new;
    }

    /** @return static */
    public function withoutHeader($name): MessageInterface
    {
        $new = clone $this;
        $lowerName = strtolower((string) $name);
        if (isset($new->headerNames[$lowerName])) {
            unset($new->headers[$new->headerNames[$lowerName]], $new->headerNames[$lowerName]);
        }

        return $new;
    }

    public function getBody(): StreamInterface
    {
        if (null === $this->body) {
            $this->body = new Stream(fopen('php://temp', 'w+b'));
        }

        return $this->body;
    }

    /** @return static */
    public function withBody(StreamInterface $body): MessageInterface
    {
        $new = clone $this;
        $new->body = $body;

        return $new;
    }

    /**
     * Validates header names and values (RFC 7230 token, values without control characters).
     *
     * @param mixed $name
     * @param mixed $value
     *
     * @return array<string>
     */
    private static function headerValues($name, $value)
    {
        if (!is_string($name) || 1 !== preg_match('/^[A-Za-z0-9\'!#$%&*+.^_`|~-]+$/D', $name)) {
            throw new InvalidArgumentException('Invalid HTTP header name');
        }
        $values = [];
        foreach (is_array($value) ? $value : [$value] as $item) {
            if ((!is_string($item) && !is_numeric($item)) || 1 === preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', (string) $item)) {
                throw new InvalidArgumentException('Invalid HTTP header value');
            }
            $values[] = trim((string) $item, " \t");
        }
        if ([] === $values) {
            throw new InvalidArgumentException('Invalid HTTP header value');
        }

        return $values;
    }
}
