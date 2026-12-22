<?php

namespace Tpay\Tests\OpenApi\Api\Reports;

use PHPUnit\Framework\TestCase;
use Tpay\OpenApi\Api\Reports\ReportsApi;
use Tpay\OpenApi\Model\Fields\Token\AccessToken;
use Tpay\OpenApi\Model\Objects\Authorization\Token;
use Tpay\Tests\OpenApi\Mock\HttpClientStub;

/**
 * @covers \Tpay\OpenApi\Api\Reports\ReportsApi
 */
class ReportsApiTest extends TestCase
{
    /** @var HttpClientStub */
    private $http;

    protected function setUp(): void
    {
        $this->http = HttpClientStub::queue();
    }

    public function testGetReports()
    {
        $accessToken = $this->createMock(AccessToken::class);

        $token = $this->createMock(Token::class);
        $token->access_token = $accessToken;

        $reportsApi = new ReportsApi($token, false, $this->http->transport());

        $this->http->respondWith('"ok"');

        $result = $reportsApi->getReports();

        self::assertSame('ok', $result);
    }

    public function testGetReportFile()
    {
        $accessToken = $this->createMock(AccessToken::class);

        $token = $this->createMock(Token::class);
        $token->access_token = $accessToken;

        $reportsApi = new ReportsApi($token, false, $this->http->transport());

        $this->http->respondWith('"ok"', '');

        $handle = $reportsApi->getReportFile('ReportId', 'FileId');

        $result = stream_get_contents($handle);

        self::assertSame('"ok"', $result);
    }
}
