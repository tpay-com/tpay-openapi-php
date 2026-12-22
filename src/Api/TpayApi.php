<?php

namespace Tpay\OpenApi\Api;

use Psr\Log\LogLevel;
use SensitiveParameter;
use Throwable;
use Tpay\OpenApi\Api\Accounts\AccountsApi;
use Tpay\OpenApi\Api\Authorization\AuthorizationApi;
use Tpay\OpenApi\Api\Blik\BlikApi;
use Tpay\OpenApi\Api\Collect\CollectApi;
use Tpay\OpenApi\Api\Recurring\RecurringApi;
use Tpay\OpenApi\Api\Refunds\RefundsApi;
use Tpay\OpenApi\Api\Reports\ReportsApi;
use Tpay\OpenApi\Api\Transactions\TransactionsApi;
use Tpay\OpenApi\Exception\TpayThrowable;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Model\Fields\ApiCredentials\Scope;
use Tpay\OpenApi\Model\Objects\Authorization\Token;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\Logger;
use Tpay\OpenApi\Utilities\SensitiveDataMasker;
use Tpay\OpenApi\Utilities\TpayException;

/** @psalm-api */
class TpayApi
{
    /** A token is renewed this many seconds before it expires (when it is valid for more than twice as long). */
    private const TOKEN_EXPIRY_BUFFER_SECONDS = 60;

    /** @var array<class-string<ApiAction>, ApiAction> */
    private $apis = [];

    /** @var null|Token */
    private $token;

    /** @var bool */
    private $usingCustomToken = false;

    /** @var string */
    private $clientId;

    /** @var string */
    private $clientSecret;

    /** @var bool */
    private $productionMode;

    /** @var string */
    private $scope;

    /** @var string */
    private $apiUrl;

    /** @var null|string */
    private $clientName;

    /** @var Cache */
    private $cache;

    /** @var Transport */
    private $transport;

    /** @var bool */
    private $allowInsecureApiUrl;

    /**
     * @param bool           $productionMode      true for production (api.tpay.com), false for sandbox (default)
     * @param null|Transport $transport           PSR-18 client and PSR-17 factories; default: Guzzle when installed, otherwise the built-in cURL client
     * @param bool           $allowInsecureApiUrl accept an http:// $apiUrlOverride; only for test environments
     * @param string         $scope               OAuth2 scope of the token: 'read', 'write' or 'read write'
     */
    public function __construct(
        Cache $cache,
        string $clientId,
        #[SensitiveParameter]
        string $clientSecret,
        bool $productionMode = false,
        ?string $apiUrlOverride = null,
        ?string $clientName = null,
        ?Transport $transport = null,
        bool $allowInsecureApiUrl = false,
        string $scope = 'read'
    ) {
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->productionMode = $productionMode;
        $this->setScope($scope);
        $this->apiUrl = true === $this->productionMode
            ? ApiAction::TPAY_API_URL_PRODUCTION
            : ApiAction::TPAY_API_URL_SANDBOX;
        $this->clientName = $clientName;
        if (null !== $apiUrlOverride) {
            ApiAction::assertApiUrl($apiUrlOverride, $allowInsecureApiUrl);
            $this->apiUrl = rtrim($apiUrlOverride, '/');
        }
        $this->allowInsecureApiUrl = $allowInsecureApiUrl;
        $this->cache = $cache;
        $this->transport = null === $transport ? new Transport() : $transport;
    }

    /**
     * Sets the OAuth2 scope of the tokens requested from now on ('read', 'write' or 'read write').
     *
     * @return $this
     */
    public function setScope(string $scope): self
    {
        (new Scope())->setValue($scope);
        if ($this->scope !== $scope) {
            $this->scope = $scope;
            if (!$this->usingCustomToken) {
                $this->token = null;
            }
        }

        return $this;
    }

    public function getScope(): string
    {
        return $this->scope;
    }

    /**
     * Uses the given token instead of requesting one, for as long as it is valid (issued_at + expires_in).
     *
     * @param Token $token
     */
    public function setCustomToken($token)
    {
        $this->token = $token;
        $this->usingCustomToken = $token instanceof Token;
    }

    public function getToken()
    {
        return $this->token;
    }

    /** @return BlikApi */
    public function blik()
    {
        return $this->api(BlikApi::class);
    }

    /** @return AccountsApi */
    public function accounts()
    {
        return $this->api(AccountsApi::class);
    }

    /** @return AuthorizationApi */
    public function authorization()
    {
        return $this->api(AuthorizationApi::class);
    }

    /** @return RecurringApi */
    public function recurring()
    {
        return $this->api(RecurringApi::class);
    }

    /** @return RefundsApi */
    public function refunds()
    {
        return $this->api(RefundsApi::class);
    }

    /** @return ReportsApi */
    public function reports()
    {
        return $this->api(ReportsApi::class);
    }

    /** @return TransactionsApi */
    public function transactions()
    {
        return $this->api(TransactionsApi::class);
    }

    /** @return CollectApi */
    public function collect()
    {
        return $this->api(CollectApi::class);
    }

    /**
     * @template T of ApiAction
     *
     * @param class-string<T> $class
     *
     * @return T the same object on every call, always with the current token
     */
    private function api($class)
    {
        $this->authorize();
        if (!isset($this->apis[$class])) {
            $this->apis[$class] = $this->create($class, $this->token);
        }
        /** @var T $api the map holds the object created by create($class) */
        $api = $this->apis[$class];
        $api->setToken($this->token);

        return $api;
    }

    /**
     * @template T of ApiAction
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function create($class, Token $token)
    {
        $api = new $class($token, $this->productionMode, $this->transport);
        $api->overrideApiUrl($this->apiUrl, $this->allowInsecureApiUrl);
        $api->setClientId($this->clientId);
        if ($this->clientName) {
            $api->setClientName($this->clientName);
        }
        if (AuthorizationApi::class !== $class) {
            $api->setTokenRefresher(function () {
                return $this->refreshTokenAfterUnauthorized();
            });
        }

        return $api;
    }

    /** @return array<string, string> */
    private function getAuthFields(): array
    {
        return [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'scope' => $this->scope,
        ];
    }

    private function getTokenCacheKey(array $fields): string
    {
        return sha1(json_encode($fields).$this->apiUrl);
    }

    private function authorize(bool $forceRefresh = false)
    {
        $fields = $this->getAuthFields();
        $cacheKey = $this->getTokenCacheKey($fields);

        if (!$forceRefresh && $this->isValid($this->token)) {
            return;
        }
        $this->usingCustomToken = false;
        if (!$forceRefresh) {
            $this->token = self::tokenFromCache($this->cache->get($cacheKey));
            if ($this->isValid($this->token)) {
                return;
            }
        }

        $authApi = $this->create(AuthorizationApi::class, new Token());
        $authApi->getNewToken($fields);

        if (200 !== $authApi->getHttpResponseCode()) {
            $exception = new TpayException(sprintf(
                'Authorization error. HTTP code: %d, response: %s',
                $authApi->getHttpResponseCode(),
                json_encode(SensitiveDataMasker::maskData($authApi->getRequestResult()))
            ));
            Logger::log(LogLevel::ERROR, 'Tpay authorization failed', ['exception' => $exception]);

            throw $exception;
        }

        $this->token = new Token();
        $this->token->fill($authApi->getRequestResult());
        $this->cacheToken($cacheKey, $this->token);
    }

    /**
     * Drops the cached token rejected with HTTP 401 and requests a new one, once.
     *
     * @return null|Token
     */
    private function refreshTokenAfterUnauthorized()
    {
        if ($this->usingCustomToken) {
            return null;
        }
        try {
            $this->cache->delete($this->getTokenCacheKey($this->getAuthFields()));
        } catch (Throwable $exception) {
            Logger::log(LogLevel::WARNING, 'Unable to delete invalid Tpay token from cache: '.get_class($exception));
        }
        $this->token = null;

        try {
            $this->authorize(true);
        } catch (TpayThrowable $exception) {
            return null;
        }

        foreach ($this->apis as $api) {
            $api->setToken($this->token);
        }

        return $this->token;
    }

    /** @param mixed $token */
    private function isValid($token)
    {
        if (!$token instanceof Token) {
            return false;
        }
        $expiresIn = (int) $token->expires_in->getValue();
        if ($expiresIn <= 0) {
            return false;
        }

        return time() < (int) $token->issued_at->getValue() + $expiresIn - self::expiryBuffer($expiresIn);
    }

    private static function expiryBuffer(int $expiresIn): int
    {
        return $expiresIn > self::TOKEN_EXPIRY_BUFFER_SECONDS * 2 ? self::TOKEN_EXPIRY_BUFFER_SECONDS : 0;
    }

    /**
     * The token goes to the cache as an array of scalars, so every cache adapter can store it,
     * also one that keeps values as JSON and cannot restore objects.
     *
     * @return array<string, int|string>
     */
    private static function tokenToCache(Token $token)
    {
        $entry = [];
        foreach (array_keys(Token::OBJECT_FIELDS) as $name) {
            $value = $token->{$name}->getValue();
            if (is_int($value) || is_string($value)) {
                $entry[$name] = $value;
            }
        }

        return $entry;
    }

    /**
     * @param mixed $entry value read from the cache
     *
     * @return null|Token null when the entry cannot be used and a new token has to be requested
     */
    private static function tokenFromCache(
        #[SensitiveParameter]
        $entry
    ): ?Token {
        if ($entry instanceof Token) {
            // written by a version before 3.0 to a cache that keeps PHP objects
            return $entry;
        }
        if (!is_array($entry)
            || !isset($entry['issued_at'], $entry['expires_in'], $entry['access_token'])
            || !is_int($entry['issued_at'])
            || !is_int($entry['expires_in'])
            || !is_string($entry['access_token'])
            || '' === $entry['access_token']
        ) {
            return null;
        }

        $values = [];
        foreach (array_keys(Token::OBJECT_FIELDS) as $name) {
            if (isset($entry[$name]) && (is_int($entry[$name]) || is_string($entry[$name]))) {
                $values[$name] = $entry[$name];
            }
        }

        try {
            return (new Token())->fill($values);
        } catch (Throwable $exception) {
            return null;
        }
    }

    /**
     * Cache failures must not crash the request: an uncaught exception from the cache backend
     * (e.g. a database error containing the query with the token) would end up in the PHP error log.
     *
     * @param string $cacheKey
     */
    private function cacheToken(
        $cacheKey,
        #[SensitiveParameter]
        Token $token
    ) {
        $expiresIn = (int) $token->expires_in->getValue();
        $ttl = max(1, (int) $token->issued_at->getValue() + $expiresIn - time() - self::expiryBuffer($expiresIn));

        try {
            $this->cache->set($cacheKey, self::tokenToCache($token), $ttl);
        } catch (Throwable $exception) {
            Logger::log(LogLevel::WARNING, 'Unable to store the Tpay token in cache: '.get_class($exception));
        }
    }
}
