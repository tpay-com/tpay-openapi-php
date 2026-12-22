<?php

namespace Tpay\OpenApi\Http\Psr7;

use InvalidArgumentException;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

/**
 * @internal not covered by the backward compatibility promise; it may be replaced by another PSR-7 implementation
 */
final class Stream implements StreamInterface
{
    /** @var null|resource */
    private $resource;

    /** @param resource $resource */
    public function __construct($resource)
    {
        if (!is_resource($resource)) {
            throw new InvalidArgumentException('Stream must be a resource');
        }
        $this->resource = $resource;
    }

    public function __toString(): string
    {
        try {
            if ($this->isSeekable()) {
                $this->rewind();
            }

            return $this->getContents();
        } catch (Throwable $exception) {
            return '';
        }
    }

    public function close(): void
    {
        $resource = $this->detach();
        if (null !== $resource) {
            fclose($resource);
        }
    }

    public function detach()
    {
        $resource = $this->resource;
        $this->resource = null;

        return $resource;
    }

    public function getSize(): ?int
    {
        if (null === $this->resource) {
            return null;
        }
        $stats = fstat($this->resource);

        return isset($stats['size']) ? (int) $stats['size'] : null;
    }

    public function tell(): int
    {
        $position = ftell($this->resource());
        if (false === $position) {
            throw new RuntimeException('Unable to determine the stream position');
        }

        return $position;
    }

    public function eof(): bool
    {
        return null === $this->resource || feof($this->resource);
    }

    public function isSeekable(): bool
    {
        return (bool) $this->getMetadata('seekable');
    }

    public function seek($offset, $whence = SEEK_SET): void
    {
        if (!$this->isSeekable() || -1 === fseek($this->resource(), (int) $offset, (int) $whence)) {
            throw new RuntimeException('Unable to seek in the stream');
        }
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        return 1 === preg_match('/[waxc+]/', (string) $this->getMetadata('mode'));
    }

    public function write($string): int
    {
        $written = $this->isWritable() ? fwrite($this->resource(), (string) $string) : false;
        if (false === $written) {
            throw new RuntimeException('Unable to write to the stream');
        }

        return $written;
    }

    public function isReadable(): bool
    {
        return 1 === preg_match('/[r+]/', (string) $this->getMetadata('mode'));
    }

    public function read($length): string
    {
        $data = $this->isReadable() ? fread($this->resource(), max(1, (int) $length)) : false;
        if (false === $data) {
            throw new RuntimeException('Unable to read from the stream');
        }

        return $data;
    }

    public function getContents(): string
    {
        $contents = $this->isReadable() ? stream_get_contents($this->resource()) : false;
        if (false === $contents) {
            throw new RuntimeException('Unable to read from the stream');
        }

        return $contents;
    }

    public function getMetadata($key = null)
    {
        if (null === $this->resource) {
            return null === $key ? [] : null;
        }
        $metadata = stream_get_meta_data($this->resource);
        if (null === $key) {
            return $metadata;
        }

        return isset($metadata[$key]) ? $metadata[$key] : null;
    }

    /** @return resource */
    private function resource()
    {
        if (null === $this->resource) {
            throw new RuntimeException('Stream is detached');
        }

        return $this->resource;
    }
}
