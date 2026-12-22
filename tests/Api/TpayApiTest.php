<?php

namespace Tpay\Tests\OpenApi\Api;

use Doctrine\Common\Cache\ArrayCache;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use PSX\Cache\SimpleCache;
use RuntimeException;
use Tpay\OpenApi\Api\TpayApi;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Model\Objects\Authorization\Token;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\Tests\OpenApi\Mock\HttpClientStub;

/**
 * @covers \Tpay\OpenApi\Api\TpayApi
 */
class TpayApiTest extends TestCase
{
    /** @var HttpClientStub */
    private $http;

    protected function setUp(): void
    {
        $this->http = HttpClientStub::queue();
    }

    public function testCreatingTpayApiObjectDoesNotCallApi()
    {
        $this->http->respondWith();

        $tpayApi = new TpayApi(new Cache(null, new SimpleCache(new ArrayCache())), '123', '', false, null, null, $this->http->transport());

        $this->http->respondWith(
            '{"client_id": "123"}',
            '["transactions"]'
        );

        $result = $tpayApi->transactions()->getTransactions([]);

        self::assertSame(['transactions'], $result);
    }

    public function testRefreshedTokenIsSentByAnApiObjectCreatedEarlier()
    {
        $client = $this->client(-7201);
        $tpayApi = $this->tpayApi($client);

        $transactions = $tpayApi->transactions();
        $transactions->getTransactions();
        self::assertSame($transactions, $tpayApi->transactions());
        $transactions->getTransactions();

        self::assertSame(
            ['/oauth/auth', '/transactions', '/oauth/auth', '/transactions'],
            array_map(static function (RequestInterface $request) {
                return $request->getUri()->getPath();
            }, $client->requests)
        );
        self::assertSame('Bearer token-1', $client->requests[1]->getHeaderLine('Authorization'));
        self::assertSame('Bearer token-2', $client->requests[3]->getHeaderLine('Authorization'));
    }

    public function testEveryApiObjectSendsTheClientId()
    {
        $client = $this->client(0);
        $tpayApi = $this->tpayApi($client);

        $tpayApi->blik()->getAlias('alias', 'UID');
        $tpayApi->recurring()->getRecurring();

        self::assertStringEndsWith('/123', $client->requests[1]->getHeaderLine('User-Agent'));
        self::assertStringEndsWith('/123', $client->requests[2]->getHeaderLine('User-Agent'));
    }

    public function testValidCustomTokenIsUsedInsteadOfRequestingOne()
    {
        $client = $this->client(0);
        $tpayApi = $this->tpayApi($client);
        $tpayApi->setCustomToken($this->token('custom-token', time()));

        $tpayApi->transactions()->getTransactions();

        self::assertCount(1, $client->requests);
        self::assertSame('Bearer custom-token', $client->requests[0]->getHeaderLine('Authorization'));
    }

    public function testExpiredCustomTokenIsReplaced()
    {
        $client = $this->client(0);
        $tpayApi = $this->tpayApi($client);
        $tpayApi->setCustomToken($this->token('custom-token', time() - 7201));

        $tpayApi->transactions()->getTransactions();

        self::assertCount(2, $client->requests);
        self::assertSame('Bearer token-1', $client->requests[1]->getHeaderLine('Authorization'));
    }

    public function testRevokedTokenIsReplacedAndTheRequestRepeatedOnce()
    {
        $issued = 0;
        $client = new HttpClientStub(static function (RequestInterface $request) use (&$issued) {
            if ('/oauth/auth' === $request->getUri()->getPath()) {
                return HttpClientStub::response(200, json_encode([
                    'issued_at' => time(),
                    'expires_in' => 7200,
                    'access_token' => 'token-'.++$issued,
                ]));
            }

            return 'Bearer token-1' === $request->getHeaderLine('Authorization')
                ? HttpClientStub::response(401, '{"result":"failed"}')
                : HttpClientStub::response(200, '["ok"]');
        });

        $result = $this->tpayApi($client)->transactions()->getTransactions();

        self::assertSame(['ok'], $result);
        self::assertSame(['/oauth/auth', '/transactions', '/oauth/auth', '/transactions'], $this->paths($client));
        self::assertSame('Bearer token-2', $client->requests[3]->getHeaderLine('Authorization'));
    }

    public function testCustomTokenIsNotReplacedAfterUnauthorizedResponse()
    {
        $client = new HttpClientStub(static function () {
            return HttpClientStub::response(401, '{"result":"failed"}');
        });
        $tpayApi = $this->tpayApi($client);
        $tpayApi->setCustomToken($this->token('custom-token', time()));

        $tpayApi->transactions()->getTransactions();

        self::assertSame(['/transactions'], $this->paths($client));
    }

    public function testTokenIsRenewedBeforeItExpires()
    {
        $client = $this->client(-7170);
        $tpayApi = $this->tpayApi($client);

        $tpayApi->transactions()->getTransactions();
        $tpayApi->transactions()->getTransactions();

        self::assertSame(['/oauth/auth', '/transactions', '/oauth/auth', '/transactions'], $this->paths($client));
    }

    public function testScopeIsSentWhenRequestingAToken()
    {
        $client = $this->client(0);
        $tpayApi = new TpayApi(new Cache(null, new SimpleCache(new ArrayCache())), '123-abc', 'secret', false, null, null, new Transport($client), false, 'read write');

        $tpayApi->transactions()->getTransactions();

        self::assertSame('read write', $tpayApi->getScope());
        self::assertSame('read write', json_decode((string) $client->requests[0]->getBody(), true)['scope']);
    }

    public function testApiUrlOverrideMustUseHttps()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API URL must use https');

        new TpayApi(new Cache(null, new SimpleCache(new ArrayCache())), '123', 'secret', false, 'http://api.example');
    }

    public function testHttpApiUrlOverrideIsAcceptedWithTheOptOut()
    {
        $client = $this->client(0);
        $tpayApi = new TpayApi(new Cache(null, new SimpleCache(new ArrayCache())), '123', 'secret', false, 'http://127.0.0.1:8080', null, new Transport($client), true);

        $tpayApi->transactions()->getTransactions();

        self::assertSame('http://127.0.0.1:8080/oauth/auth', (string) $client->requests[0]->getUri());
        self::assertSame('http://127.0.0.1:8080/transactions', (string) $client->requests[1]->getUri());
    }

    public function testTokenIsReusedFromACacheThatStoresJson()
    {
        $client = $this->client(0);
        $cache = new JsonCache();

        $this->tpayApi($client, $cache)->transactions()->getTransactions();
        $this->tpayApi($client, $cache)->transactions()->getTransactions();

        self::assertSame(['/oauth/auth', '/transactions', '/transactions'], $this->paths($client));
        self::assertSame('Bearer token-1', $client->requests[2]->getHeaderLine('Authorization'));
    }

    public function testTokenIsCachedAsAnArrayOfScalars()
    {
        $cache = new JsonCache();
        $before = time();

        $this->tpayApi($this->client(0), $cache)->transactions()->getTransactions();

        self::assertCount(1, $cache->stored);
        $entry = json_decode(reset($cache->stored), true);
        self::assertSame(['issued_at', 'expires_in', 'access_token'], array_keys($entry));
        self::assertGreaterThanOrEqual($before, $entry['issued_at']);
        self::assertSame(7200, $entry['expires_in']);
        self::assertSame('token-1', $entry['access_token']);
    }

    public function testTokenObjectStoredByAnOlderVersionIsStillUsed()
    {
        $client = $this->client(0);

        $this->tpayApi($client, new FixedCache($this->token('old-token', time())))->transactions()->getTransactions();

        self::assertSame(['/transactions'], $this->paths($client));
        self::assertSame('Bearer old-token', $client->requests[0]->getHeaderLine('Authorization'));
    }

    /**
     * @dataProvider unusableCacheEntries
     *
     * @param mixed $entry
     */
    public function testUnusableCacheEntryIsReplacedByANewToken($entry)
    {
        $client = $this->client(0);

        $this->tpayApi($client, new FixedCache($entry))->transactions()->getTransactions();

        self::assertSame(['/oauth/auth', '/transactions'], $this->paths($client));
        self::assertSame('Bearer token-1', $client->requests[1]->getHeaderLine('Authorization'));
    }

    public static function unusableCacheEntries()
    {
        $now = time();

        return [
            'object flattened by json_encode' => [[
                'strictCheck' => true,
                'issued_at' => [],
                'scope' => [],
                'expires_in' => [],
                'token_type' => [],
                'client_id' => [],
                'access_token' => [],
            ]],
            'expired' => [['issued_at' => $now - 7201, 'expires_in' => 7200, 'access_token' => 'old']],
            'no access token' => [['issued_at' => $now, 'expires_in' => 7200]],
            'empty access token' => [['issued_at' => $now, 'expires_in' => 7200, 'access_token' => '']],
            'access token is not a string' => [['issued_at' => $now, 'expires_in' => 7200, 'access_token' => ['x']]],
            'times are not numbers' => [['issued_at' => 'soon', 'expires_in' => 'long', 'access_token' => 'old']],
            'text' => ['token'],
            'false' => [false],
        ];
    }

    /**
     * @param int $issuedAtOffset seconds added to the current time in issued_at of the issued tokens (valid for 7200 s)
     *
     * @return HttpClientStub client issuing token-1, token-2, ... and answering other requests with an empty list
     */
    private function client($issuedAtOffset)
    {
        $issued = 0;

        return new HttpClientStub(static function (RequestInterface $request) use (&$issued, $issuedAtOffset) {
            if ('/oauth/auth' !== $request->getUri()->getPath()) {
                return HttpClientStub::response(200, '[]');
            }

            return HttpClientStub::response(200, json_encode([
                'issued_at' => time() + $issuedAtOffset,
                'expires_in' => 7200,
                'access_token' => 'token-'.++$issued,
            ]));
        });
    }

    private function tpayApi(HttpClientStub $client, ?Cache $cache = null)
    {
        return new TpayApi($cache ?: new Cache(null, new SimpleCache(new ArrayCache())), '123-abc', 'secret', false, null, null, new Transport($client));
    }

    /** @return list<string> */
    private function paths(HttpClientStub $client)
    {
        return array_map(static function (RequestInterface $request) {
            return $request->getUri()->getPath();
        }, $client->requests);
    }

    /**
     * @param string $accessToken
     * @param int    $issuedAt
     *
     * @return Token
     */
    private function token($accessToken, $issuedAt)
    {
        $token = new Token();
        $token->setObjectValues($token, ['issued_at' => $issuedAt, 'expires_in' => 7200, 'access_token' => $accessToken]);

        return $token;
    }
}

/** Cache that keeps every value as JSON text, like the adapters of the shop modules do. */
class JsonCache extends Cache
{
    /** @var array<string, string> */
    public $stored = [];

    public function __construct()
    {
        parent::__construct(null, new SimpleCache(new ArrayCache()));
    }

    public function set($key, $value, $ttl)
    {
        $this->stored[$key] = json_encode($value);
    }

    public function get($key)
    {
        return isset($this->stored[$key]) ? json_decode($this->stored[$key], true) : null;
    }
}

/** Cache that answers every read with the same entry. */
class FixedCache extends Cache
{
    private $entry;

    /** @param mixed $entry */
    public function __construct($entry)
    {
        parent::__construct(null, new SimpleCache(new ArrayCache()));
        $this->entry = $entry;
    }

    public function set($key, $value, $ttl) {}

    public function get($key)
    {
        return $this->entry;
    }
}
