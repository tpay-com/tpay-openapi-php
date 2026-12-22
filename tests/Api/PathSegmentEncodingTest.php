<?php

namespace Tpay\Tests\OpenApi\Api;

use PHPUnit\Framework\TestCase;
use Tpay\OpenApi\Api\Accounts\AccountsApi;
use Tpay\OpenApi\Api\ApiAction;
use Tpay\OpenApi\Api\Blik\BlikApi;
use Tpay\OpenApi\Api\Recurring\RecurringApi;
use Tpay\OpenApi\Api\Refunds\RefundsApi;
use Tpay\OpenApi\Api\Reports\ReportsApi;
use Tpay\OpenApi\Api\Transactions\TransactionsApi;
use Tpay\OpenApi\Model\Fields\Token\AccessToken;
use Tpay\OpenApi\Model\Objects\Authorization\Token;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\Tests\OpenApi\Mock\HttpClientStub;

/**
 * Validation and encoding of identifiers used as API path segments.
 *
 * @covers \Tpay\OpenApi\Api\ApiAction
 */
class PathSegmentEncodingTest extends TestCase
{
    /** @var HttpClientStub */
    private $http;

    protected function setUp(): void
    {
        $this->http = HttpClientStub::queue();
    }

    /**
     * @dataProvider maliciousSegmentProvider
     *
     * @param mixed $segment
     */
    public function testEncodePathSegmentRejectsMaliciousValues($segment)
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Invalid path segment parameter');

        ApiAction::encodePathSegment($segment);
    }

    public function maliciousSegmentProvider()
    {
        return [
            'traversal to refunds with fragment' => ['../transactions/tr_1/refunds#'],
            'traversal to transactions list' => ['../../transactions#'],
            'dot-dot' => ['..'],
            'dot' => ['.'],
            'empty' => [''],
            'slash' => ['tr_1/cancel'],
            'backslash' => ['..\\transactions'],
            'query injection' => ['id?limit=100'],
            'query and fragment' => ['id?limit=100#frag'],
            'fragment' => ['id#frag'],
            'CRLF' => ["id\r\nX-Injected: 1"],
            'NUL byte' => ["id\0"],
            'null' => [null],
            'bool' => [true],
            'float' => [1.5],
            'array' => [['id']],
        ];
    }

    /**
     * @dataProvider safeSegmentProvider
     *
     * @param mixed  $segment
     * @param string $expected
     */
    public function testEncodePathSegmentEncodesSafeValues($segment, $expected)
    {
        $this->assertSame($expected, ApiAction::encodePathSegment($segment));
    }

    public function safeSegmentProvider()
    {
        return [
            'transaction id' => ['TR-1A2B-3C4D5E', 'TR-1A2B-3C4D5E'],
            'recurring id' => ['01KHXNTSWXP42CYFTF5TM3FJJX', '01KHXNTSWXP42CYFTF5TM3FJJX'],
            'integer' => [12345, '12345'],
            'alias with space and at' => ['user alias@shop.pl', 'user%20alias%40shop.pl'],
            'percent-encoded dots are double encoded' => ['%2e%2e', '%252e%252e'],
            'dots inside value' => ['a..b', 'a..b'],
        ];
    }

    /**
     * Every SDK method taking an identifier rejects an invalid one before any HTTP request is sent.
     *
     * @dataProvider apiMethodProvider
     *
     * @param string $apiClass
     * @param string $method
     * @param array  $args     argument list, '%ID%' is replaced with the malicious value
     */
    public function testApiMethodsRejectMaliciousIdentifiers($apiClass, $method, array $args)
    {
        foreach (['../transactions/tr_1/refunds#', '../../transactions#', 'tr_1/cancel', 'id?limit=100#frag', 'id#frag', '..'] as $malicious) {
            $this->http->respondWith();
            $api = new $apiClass($this->createToken(), false, $this->http->transport());
            $callArgs = array_map(function ($arg) use ($malicious) {
                return '%ID%' === $arg ? $malicious : $arg;
            }, $args);

            try {
                call_user_func_array([$api, $method], $callArgs);
                $this->fail(sprintf('%s::%s accepted "%s"', $apiClass, $method, $malicious));
            } catch (TpayException $exception) {
                $this->assertNotFalse(strpos($exception->getMessage(), 'Invalid path segment parameter'), $exception->getMessage());
            }
        }
    }

    public function apiMethodProvider()
    {
        $instrument = ['paymentInstrument' => ['paymentType' => 'card_token', 'value' => 'card-token-value']];

        return [
            'RecurringApi::getRecurringById' => [RecurringApi::class, 'getRecurringById', ['%ID%']],
            'RecurringApi::getTransactionsByRecurringId' => [RecurringApi::class, 'getTransactionsByRecurringId', ['%ID%', ['page' => 1]]],
            'RecurringApi::cancelRecurring' => [RecurringApi::class, 'cancelRecurring', ['%ID%']],
            'RecurringApi::retryRecurring' => [RecurringApi::class, 'retryRecurring', ['%ID%']],
            'RecurringApi::updatePaymentInstrument' => [RecurringApi::class, 'updatePaymentInstrument', [$instrument, '%ID%']],
            'BlikApi::getAlias' => [BlikApi::class, 'getAlias', ['%ID%', 'UID']],
            'BlikApi::deleteAlias' => [BlikApi::class, 'deleteAlias', ['%ID%', ['aliasType' => 'UID']]],
            'TransactionsApi::getTransactionById' => [TransactionsApi::class, 'getTransactionById', ['%ID%']],
            'TransactionsApi::getTransactionQR' => [TransactionsApi::class, 'getTransactionQR', ['%ID%']],
            'TransactionsApi::getRefundsByTransactionId' => [TransactionsApi::class, 'getRefundsByTransactionId', ['%ID%']],
            'TransactionsApi::createPaymentByTransactionId' => [TransactionsApi::class, 'createPaymentByTransactionId', [[], '%ID%']],
            'TransactionsApi::createInstantPaymentByTransactionId' => [TransactionsApi::class, 'createInstantPaymentByTransactionId', [[], '%ID%']],
            'TransactionsApi::createRefundByTransactionId' => [TransactionsApi::class, 'createRefundByTransactionId', [[], '%ID%']],
            'TransactionsApi::cancelTransaction' => [TransactionsApi::class, 'cancelTransaction', ['%ID%']],
            'RefundsApi::getRefundById' => [RefundsApi::class, 'getRefundById', ['%ID%']],
            'ReportsApi::getReportFile (report)' => [ReportsApi::class, 'getReportFile', ['%ID%', 'file-1']],
            'ReportsApi::getReportFile (file)' => [ReportsApi::class, 'getReportFile', ['report-1', '%ID%']],
            'AccountsApi::getAccountById' => [AccountsApi::class, 'getAccountById', ['%ID%']],
            'AccountsApi::getCategoryById' => [AccountsApi::class, 'getCategoryById', ['%ID%']],
            'AccountsApi::getLegalFormById' => [AccountsApi::class, 'getLegalFormById', ['%ID%']],
            'AccountsApi::getDocumentById' => [AccountsApi::class, 'getDocumentById', ['%ID%']],
            'AccountsApi::getBalanceByAccountId' => [AccountsApi::class, 'getBalanceByAccountId', ['%ID%']],
        ];
    }

    public function testSafeIdentifiersAreEncodedIntoRequestPath()
    {
        $this->http->respondWith('"ok"', '"ok"', '"ok"', '"ok"');

        $recurring = new RecordingRecurringApi($this->createToken(), false, $this->http->transport());
        $this->assertSame('ok', $recurring->cancelRecurring('01KHXNTSWXP42CYFTF5TM3FJJX'));
        $this->assertSame('ok', $recurring->getTransactionsByRecurringId('01KHXNTSWXP42CYFTF5TM3FJJX', ['page' => 2]));
        $this->assertSame(
            ['/recurring/01KHXNTSWXP42CYFTF5TM3FJJX/cancel', '/recurring/01KHXNTSWXP42CYFTF5TM3FJJX/transactions?page=2'],
            $recurring->paths
        );

        $blik = new RecordingBlikApi($this->createToken(), false, $this->http->transport());
        $this->assertSame('ok', $blik->getAlias('user alias@shop.pl', 'UID'));
        $this->assertSame(['/blik/alias/user%20alias%40shop.pl?aliasType=UID'], $blik->paths);

        $transactions = new RecordingTransactionsApi($this->createToken(), false, $this->http->transport());
        $this->assertSame('ok', $transactions->getTransactionById('TR-1A2B-3C4D5E'));
        $this->assertSame(['/transactions/TR-1A2B-3C4D5E'], $transactions->paths);
    }

    /**
     * Path check in ApiAction::sendRequest()/download(), also for subclasses that build paths by hand.
     *
     * @dataProvider unsafeApiPathProvider
     *
     * @param string $path
     */
    public function testUnsafeRawApiPathIsRejectedBeforeRequest($path)
    {
        $this->http->respondWith();

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Invalid API path');

        (new RawPathApi($this->createToken(), false, $this->http->transport()))->run(ApiAction::POST, $path);
    }

    public function unsafeApiPathProvider()
    {
        return [
            'dot-dot segment' => ['/recurring/../transactions/tr_1/refunds'],
            'encoded dot-dot segment' => ['/recurring/%2e%2E/transactions'],
            'dot segment' => ['/recurring/./cancel'],
            'fragment' => ['/transactions/tr_1/refunds#/cancel'],
            'empty segment' => ['/recurring//cancel'],
            'backslash' => ['/recurring/..\\transactions'],
            'encoded slash' => ['/recurring/a%2Fb/cancel'],
            'encoded backslash' => ['/recurring/a%5Cb/cancel'],
            'encoded question mark' => ['/recurring/a%3Fb/cancel'],
            'encoded hash' => ['/recurring/a%23b/cancel'],
            'encoded CRLF' => ['/recurring/a%0D%0Ab/cancel'],
            'encoded NUL byte' => ['/recurring/a%00/cancel'],
            'empty first segment' => ['//recurring'],
            'space' => ['/recurring/a b'],
            'CRLF' => ["/recurring/a\r\nHost: evil"],
            'relative' => ['recurring/1'],
            'absolute URL' => ['https://evil.example/x'],
        ];
    }

    public function testSafeRawApiPathWithQueryIsAccepted()
    {
        $this->http->respondWith('"ok"', '"ok"');

        $api = new RawPathApi($this->createToken(), false, $this->http->transport());

        $this->assertSame('ok', $api->run(ApiAction::GET, '/transactions?'.http_build_query(['crc' => 'a#b/../c'])));
        $this->assertSame('ok', $api->run(ApiAction::GET, '/recurring'));
    }

    /**
     * encodePathSegment() and the guard of the whole API path share one rule for a path segment:
     * whatever the first one rejects, the second one rejects too when it is percent-encoded into a path.
     *
     * @dataProvider maliciousSegmentProvider
     *
     * @param mixed $segment
     */
    public function testSegmentRejectedByEncoderIsRejectedInApiPath($segment)
    {
        if (!is_string($segment)) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->http->respondWith();

        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Invalid API path');

        (new RawPathApi($this->createToken(), false, $this->http->transport()))->run(ApiAction::GET, '/recurring/'.rawurlencode($segment).'/cancel');
    }

    /**
     * @dataProvider safeSegmentProvider
     *
     * @param mixed  $segment
     * @param string $encoded
     */
    public function testSegmentAcceptedByEncoderIsAcceptedInApiPath($segment, $encoded)
    {
        $this->http->respondWith('"ok"');

        $this->assertSame('ok', (new RawPathApi($this->createToken(), false, $this->http->transport()))->run(ApiAction::GET, '/recurring/'.$encoded.'/cancel'));
    }

    private function createToken()
    {
        $accessToken = $this->createMock(AccessToken::class);

        $token = $this->createMock(Token::class);
        $token->access_token = $accessToken;

        return $token;
    }
}

trait RecordsApiPaths
{
    /** @var array<string> */
    public $paths = [];

    protected function sendRequest($apiMethod, $requestMethod, $fields = [], $headers = [])
    {
        $this->paths[] = $apiMethod;

        return parent::sendRequest($apiMethod, $requestMethod, $fields, $headers);
    }
}

class RecordingRecurringApi extends RecurringApi
{
    use RecordsApiPaths;
}

class RecordingBlikApi extends BlikApi
{
    use RecordsApiPaths;
}

class RecordingTransactionsApi extends TransactionsApi
{
    use RecordsApiPaths;
}

class RawPathApi extends ApiAction {}
