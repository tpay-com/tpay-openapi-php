<?php

namespace Tpay\OpenApi\Http\Psr7;

use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * @internal not covered by the backward compatibility promise; it may be replaced by another PSR-7 implementation
 */
final class Response implements ResponseInterface
{
    use MessageTrait;

    /** @var int */
    private $statusCode;

    /** @var string */
    private $reasonPhrase;

    /**
     * @param int                          $statusCode
     * @param array<array{string, string}> $headers      list of [name, value] pairs; invalid ones are skipped
     * @param null|StreamInterface         $body
     * @param string                       $reasonPhrase
     */
    public function __construct($statusCode = 200, array $headers = [], $body = null, $reasonPhrase = '')
    {
        $this->statusCode = (int) $statusCode;
        $this->reasonPhrase = (string) $reasonPhrase;
        $this->body = $body;
        foreach ($headers as $header) {
            try {
                $values = self::headerValues($header[0], $header[1]);
            } catch (InvalidArgumentException $exception) {
                continue;
            }
            $lowerName = strtolower($header[0]);
            if (!isset($this->headerNames[$lowerName])) {
                $this->headerNames[$lowerName] = $header[0];
                $this->headers[$header[0]] = [];
            }
            $name = $this->headerNames[$lowerName];
            $this->headers[$name] = array_merge($this->headers[$name], $values);
        }
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /** @return static */
    public function withStatus($code, $reasonPhrase = ''): ResponseInterface
    {
        if (!is_int($code) || $code < 100 || $code > 599) {
            throw new InvalidArgumentException('Invalid HTTP status code');
        }
        $new = clone $this;
        $new->statusCode = $code;
        $new->reasonPhrase = (string) $reasonPhrase;

        return $new;
    }

    public function getReasonPhrase(): string
    {
        return $this->reasonPhrase;
    }
}
