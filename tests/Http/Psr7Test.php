<?php

namespace Tpay\Tests\OpenApi\Http;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Tpay\OpenApi\Http\Psr7\Request;
use Tpay\OpenApi\Http\Psr7\Response;
use Tpay\OpenApi\Http\Psr7\Uri;
use Tpay\OpenApi\Http\Psr7Factory;

/**
 * The minimal PSR-7 implementation shipped with the SDK.
 *
 * @covers \Tpay\OpenApi\Http\Psr7\Request
 * @covers \Tpay\OpenApi\Http\Psr7\Response
 * @covers \Tpay\OpenApi\Http\Psr7\Stream
 * @covers \Tpay\OpenApi\Http\Psr7\Uri
 * @covers \Tpay\OpenApi\Http\Psr7Factory
 */
class Psr7Test extends TestCase
{
    public function testRequest()
    {
        $request = (new Psr7Factory())->createRequest('POST', 'https://API.tpay.com:8443/transactions?page=2');

        self::assertInstanceOf(RequestInterface::class, $request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/transactions?page=2', $request->getRequestTarget());
        self::assertSame('api.tpay.com:8443', $request->getHeaderLine('host'));
        self::assertSame('1.1', $request->getProtocolVersion());
        self::assertSame('', (string) $request->getBody());

        $changed = $request
            ->withMethod('GET')
            ->withRequestTarget('*')
            ->withProtocolVersion('2')
            ->withUri(new Uri('https://secure.tpay.com/x509/a.pem'));

        self::assertSame(['GET', '*', '2', 'secure.tpay.com'], [$changed->getMethod(), $changed->getRequestTarget(), $changed->getProtocolVersion(), $changed->getHeaderLine('Host')]);
        self::assertSame('api.tpay.com:8443', $changed->withUri(new Uri('https://other.example/'), true)->withHeader('Host', 'api.tpay.com:8443')->getHeaderLine('Host'));
        self::assertSame('secure.tpay.com', $changed->withUri(new Uri('https://other.example/'), true)->getHeaderLine('Host'));
        // immutability
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.tpay.com:8443/transactions?page=2', (string) $request->getUri());
    }

    public function testHeadersAreCaseInsensitiveAndImmutable()
    {
        $request = new Request('GET', 'https://api.tpay.com/');
        $changed = $request
            ->withHeader('X-Test', 'a')
            ->withAddedHeader('x-test', ['b', 'c'])
            ->withAddedHeader('X-Other', 1);

        self::assertFalse($request->hasHeader('X-Test'));
        self::assertTrue($changed->hasHeader('x-TEST'));
        self::assertSame(['a', 'b', 'c'], $changed->getHeader('X-TEST'));
        self::assertSame('a, b, c', $changed->getHeaderLine('x-test'));
        self::assertSame(['Host' => ['api.tpay.com'], 'X-Test' => ['a', 'b', 'c'], 'X-Other' => ['1']], $changed->getHeaders());
        self::assertSame(['Host' => ['api.tpay.com'], 'X-Other' => ['1']], $changed->withoutHeader('x-test')->getHeaders());
        self::assertSame(['d'], $changed->withHeader('x-test', 'd')->getHeader('X-Test'));
        self::assertSame([], $changed->getHeader('Missing'));
        self::assertSame('', $changed->getHeaderLine('Missing'));
    }

    /**
     * @dataProvider invalidHeaderProvider
     *
     * @param mixed $name
     * @param mixed $value
     */
    public function testInvalidHeaderIsRejected($name, $value)
    {
        $request = new Request('GET', 'https://api.tpay.com/');

        foreach (['withHeader', 'withAddedHeader'] as $method) {
            try {
                $request->{$method}($name, $value);
                self::fail('InvalidArgumentException expected');
            } catch (InvalidArgumentException $exception) {
                self::assertFalse(strpos($exception->getMessage(), 'secret'));
            }
        }
    }

    public function invalidHeaderProvider()
    {
        return [
            'CRLF in value' => ['X-Test', "secret\r\nX-Injected: 1"],
            'LF in value' => ['X-Test', "secret\nX-Injected: 1"],
            'CR in value' => ['X-Test', "secret\rX-Injected: 1"],
            'NUL in value' => ['X-Test', "secret\0"],
            'CRLF in one of values' => ['X-Test', ['ok', "secret\r\n"]],
            'no values' => ['X-Test', []],
            'array value' => ['X-Test', [['secret']]],
            'space in name' => ['X Test', 'secret'],
            'colon in name' => ['X-Test:', 'secret'],
            'CRLF in name' => ["X-Test\r\nX-Injected", 'secret'],
            'empty name' => ['', 'secret'],
            'name is not a string' => [1, 'secret'],
        ];
    }

    public function testResponse()
    {
        $response = new Response(
            404,
            [['Content-Type', 'application/json'], ['Set-Cookie', 'a=1'], ['set-cookie', 'b=2'], ["Bro\0ken", 'x'], ['X-Broken', "a\nb"]],
            (new Psr7Factory())->createStream('{"result":"failed"}'),
            'Not Found'
        );

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('Not Found', $response->getReasonPhrase());
        self::assertSame(['Content-Type' => ['application/json'], 'Set-Cookie' => ['a=1', 'b=2']], $response->getHeaders());
        self::assertSame('{"result":"failed"}', (string) $response->getBody());

        $changed = $response->withStatus(200, 'OK')->withBody((new Psr7Factory())->createStream('ok'));
        self::assertSame([200, 'OK', 'ok'], [$changed->getStatusCode(), $changed->getReasonPhrase(), (string) $changed->getBody()]);
        self::assertSame(404, $response->getStatusCode());

        $this->expectException(InvalidArgumentException::class);
        $response->withStatus(99);
    }

    public function testStream()
    {
        $factory = new Psr7Factory();
        $stream = $factory->createStream('0123456789');

        self::assertSame(10, $stream->getSize());
        self::assertTrue($stream->isReadable() && $stream->isWritable() && $stream->isSeekable());
        self::assertSame('0123', $stream->read(4));
        self::assertSame(4, $stream->tell());
        self::assertSame('456789', $stream->getContents());
        self::assertSame('', $stream->read(1));
        self::assertTrue($stream->eof());
        $stream->seek(8);
        self::assertSame(2, $stream->write('ab'));
        self::assertSame('01234567ab', (string) $stream);
        $stream->rewind();
        self::assertSame(0, $stream->tell());
        self::assertSame('w+b', $stream->getMetadata('mode'));
        self::assertArrayHasKey('seekable', $stream->getMetadata());

        $resource = $stream->detach();
        self::assertTrue(is_resource($resource));
        self::assertNull($stream->detach());
        self::assertNull($stream->getSize());
        self::assertTrue($stream->eof());
        self::assertSame('', (string) $stream);
        self::assertSame([], $stream->getMetadata());
        self::assertFalse($stream->isReadable() || $stream->isWritable() || $stream->isSeekable());

        $fromResource = $factory->createStreamFromResource($resource);
        self::assertSame('01234567ab', (string) $fromResource);
        $fromResource->close();
        self::assertFalse(is_resource($resource));

        $readOnly = $factory->createStreamFromFile(__FILE__);
        self::assertTrue($readOnly->isReadable());
        self::assertFalse($readOnly->isWritable());
        self::assertSame(0, strpos((string) $readOnly, '<?php'));

        try {
            $readOnly->write('x');
            self::fail('RuntimeException expected');
        } catch (RuntimeException $exception) {
            self::assertSame('Unable to write to the stream', $exception->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $factory->createStreamFromFile(__DIR__.'/missing-file');
    }

    /**
     * @dataProvider uriProvider
     *
     * @param string   $uri
     * @param string   $expected
     * @param null|int $port
     */
    public function testUri($uri, $expected, $port)
    {
        $parsed = new Uri($uri);

        self::assertSame($expected, (string) $parsed);
        self::assertSame($port, $parsed->getPort());
    }

    public function uriProvider()
    {
        return [
            ['https://api.tpay.com', 'https://api.tpay.com', null],
            ['HTTPS://API.TPAY.COM:443/Transactions/TR-1?a=b%20c&d[]=1#frag', 'https://api.tpay.com/Transactions/TR-1?a=b%20c&d[]=1#frag', null],
            ['http://127.0.0.1:8080/x', 'http://127.0.0.1:8080/x', 8080],
            ['https://user:pass@example.com:444/', 'https://user:pass@example.com:444/', 444],
            ['/blik/alias/user%20alias%40shop.pl?aliasType=UID', '/blik/alias/user%20alias%40shop.pl?aliasType=UID', null],
            ['', '', null],
        ];
    }

    public function testUriComponents()
    {
        $uri = (new Uri('http://example.com'))
            ->withScheme('HTTPS')
            ->withHost('API.tpay.com')
            ->withPort(8443)
            ->withUserInfo('user', 'pass')
            ->withPath('transactions')
            ->withQuery('?page=1')
            ->withFragment('#top');

        self::assertSame('https://user:pass@api.tpay.com:8443/transactions?page=1#top', (string) $uri);
        self::assertSame(
            ['https', 'user:pass@api.tpay.com:8443', 'user:pass', 'api.tpay.com', 8443, 'transactions', 'page=1', 'top'],
            [$uri->getScheme(), $uri->getAuthority(), $uri->getUserInfo(), $uri->getHost(), $uri->getPort(), $uri->getPath(), $uri->getQuery(), $uri->getFragment()]
        );
        self::assertSame('https://api.tpay.com/transactions?page=1#top', (string) $uri->withPort(null)->withUserInfo(''));
        self::assertSame('http://example.com', (string) new Uri('http://example.com'));
    }

    /**
     * @dataProvider invalidUriProvider
     *
     * @param string $uri
     */
    public function testInvalidUriIsRejected($uri)
    {
        $this->expectException(InvalidArgumentException::class);

        new Uri($uri);
    }

    public function invalidUriProvider()
    {
        return [
            'CRLF' => ["https://api.tpay.com/x\r\nHost: evil.example"],
            'space' => ['https://api.tpay.com/a b'],
            'NUL' => ["https://api.tpay.com/\0"],
            'malformed' => ['https://:80'],
            'invalid port' => ['https://api.tpay.com:99999/'],
        ];
    }

    public function testInvalidUriComponentIsRejected()
    {
        $uri = new Uri('https://api.tpay.com/');

        foreach ([['withPath', "/x\r\ny"], ['withHost', 'evil example'], ['withQuery', "a=\n"], ['withPort', 70000]] as $call) {
            try {
                $uri->{$call[0]}($call[1]);
                self::fail('InvalidArgumentException expected for '.$call[0]);
            } catch (InvalidArgumentException $exception) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
