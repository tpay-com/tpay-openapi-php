<?php

namespace Tpay\OpenApi\Http;

use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Tpay\OpenApi\Http\Psr7\Request;
use Tpay\OpenApi\Http\Psr7\Stream;

/**
 * PSR-17 factories of the minimal PSR-7 implementation shipped with the SDK.
 *
 * @internal not covered by the backward compatibility promise; it may be replaced by another PSR-7 implementation
 */
final class Psr7Factory implements RequestFactoryInterface, StreamFactoryInterface
{
    public function createRequest(string $method, $uri): RequestInterface
    {
        return new Request($method, $uri);
    }

    public function createStream(string $content = ''): StreamInterface
    {
        $stream = $this->createStreamFromFile('php://temp', 'w+b');
        $stream->write($content);
        $stream->rewind();

        return $stream;
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        $resource = @fopen($filename, $mode);
        if (false === $resource) {
            throw new RuntimeException('Unable to open the stream');
        }

        return new Stream($resource);
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        return new Stream($resource);
    }
}
