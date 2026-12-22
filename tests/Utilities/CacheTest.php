<?php

namespace Tpay\Tests\OpenApi\Utilities;

use Doctrine\Common\Cache\ArrayCache;
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;
use PSX\Cache\Pool;
use PSX\Cache\SimpleCache;
use RuntimeException;
use Tpay\OpenApi\Api\TpayApi;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Tests\OpenApi\Mock\HttpClientStub;

/**
 * @covers \Tpay\OpenApi\Utilities\Logger
 */
class CacheTest extends TestCase
{
    /** @var HttpClientStub */
    private $http;

    protected function setUp(): void
    {
        $this->http = HttpClientStub::queue();
    }

    public function testPsr6TokenCache()
    {
        $this->http->respondWith();

        $pool = new Pool(new ArrayCache());
        $tpayApi = new TpayApi(new Cache($pool), '12345-132123', '456', false, null, null, $this->http->transport());

        $this->http->respondWith(
            json_encode(
                [
                    'issued_at' => time(),
                    'scope' => 'read',
                    'token_type' => 'Bearer',
                    'expires_in' => 7200,
                    'client_id' => '12345-132123',
                    'access_token' => '01G6WAPZFNNX4CXBPKQH5MYD4H1857b07a64af14',
                ]
            )
        );

        $result = $tpayApi->authorization();
        $fields = [
            'client_id' => '12345-132123',
            'client_secret' => '456',
            'scope' => 'read',
        ];
        $cacheKey = sha1(json_encode($fields).'https://openapi.sandbox.tpay.com');

        self::assertTrue($pool->getItem($cacheKey)->isHit());
        $entry = $pool->getItem($cacheKey)->get();
        self::assertIsInt($entry['issued_at']);
        self::assertSame([
            'issued_at' => $entry['issued_at'],
            'scope' => 'read',
            'expires_in' => 7200,
            'token_type' => 'Bearer',
            'client_id' => '12345-132123',
            'access_token' => '01G6WAPZFNNX4CXBPKQH5MYD4H1857b07a64af14',
        ], $entry);
        $pool->deleteItem($cacheKey);
    }

    public function testPsr16TokenCache()
    {
        $this->http->respondWith();

        $cache = new SimpleCache(new ArrayCache());
        $tpayApi = new TpayApi(new Cache(null, $cache), '12345-132123', '456', false, null, null, $this->http->transport());

        $this->http->respondWith(
            json_encode(
                [
                    'issued_at' => time(),
                    'scope' => 'read',
                    'token_type' => 'Bearer',
                    'expires_in' => 7200,
                    'client_id' => '12345-132123',
                    'access_token' => '01G6WAPZFNNX4CXBPKQH5MYD4H1857b07a64af14',
                ]
            )
        );

        $result = $tpayApi->authorization();
        $fields = [
            'client_id' => '12345-132123',
            'client_secret' => '456',
            'scope' => 'read',
        ];
        $cacheKey = sha1(json_encode($fields).'https://openapi.sandbox.tpay.com');

        $entry = $cache->get($cacheKey);
        self::assertIsInt($entry['issued_at']);
        self::assertSame([
            'issued_at' => $entry['issued_at'],
            'scope' => 'read',
            'expires_in' => 7200,
            'token_type' => 'Bearer',
            'client_id' => '12345-132123',
            'access_token' => '01G6WAPZFNNX4CXBPKQH5MYD4H1857b07a64af14',
        ], $entry);
    }

    public function testCacheFailureDoesNotBreakAuthorization()
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('set')->willThrowException(new RuntimeException('INSERT ... 01G6WAPZFNNX4CXBPKQH5MYD4H1857b07a64af14'));
        $tpayApi = new TpayApi(new Cache(null, $cache), '12345-132123', '456', false, null, null, $this->http->transport());

        $this->http->respondWith(
            json_encode(
                [
                    'issued_at' => time(),
                    'scope' => 'read',
                    'token_type' => 'Bearer',
                    'expires_in' => 7200,
                    'client_id' => '12345-132123',
                    'access_token' => '01G6WAPZFNNX4CXBPKQH5MYD4H1857b07a64af14',
                ]
            )
        );

        $tpayApi->authorization();

        self::assertSame('01G6WAPZFNNX4CXBPKQH5MYD4H1857b07a64af14', $tpayApi->getToken()->access_token->getValue());
    }

    public function testExceptionWhenNoCacheGiven()
    {
        $this->expectException(TpayException::class);
        new Cache();
    }

    public function testNamedConstructors()
    {
        $psr6 = Cache::fromPsr6(new Pool(new ArrayCache()));
        $psr16 = Cache::fromPsr16(new SimpleCache(new ArrayCache()));

        foreach ([$psr6, $psr16] as $cache) {
            $cache->set('key', 'value', 60);
            self::assertSame('value', $cache->get('key'));
            $cache->delete('key');
            self::assertNull($cache->get('key'));
        }
    }
}
