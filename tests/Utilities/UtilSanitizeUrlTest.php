<?php

namespace Tpay\Tests\OpenApi\Utilities;

use PHPUnit\Framework\TestCase;
use Tpay\OpenApi\Utilities\Util;

/**
 * @covers \Tpay\OpenApi\Utilities\Util
 */
class UtilSanitizeUrlTest extends TestCase
{
    /** @dataProvider urlProvider */
    public function testSanitizeUrl(string $url, string $expected)
    {
        self::assertSame($expected, Util::sanitizeUrl($url));
    }

    public function urlProvider()
    {
        return [
            'https' => ['https://shop.example/pay', 'https://shop.example/pay'],
            'http' => ['http://shop.example/pay', 'http://shop.example/pay'],
            'absolute path' => ['/checkout/pay', '/checkout/pay'],
            'relative path' => ['../../', '../../'],
            'query only' => ['?step=2', '?step=2'],
            'empty' => ['', ''],
            'javascript' => ['javascript:alert(1)', ''],
            'javascript with control characters' => ["java\tscript:alert(1)", ''],
            'data' => ['data:text/html,x', ''],
            // protocol-relative URLs point to another host
            'protocol-relative' => ['//evil.example/pay', ''],
            'protocol-relative with leading space' => [' //evil.example/pay', ''],
            'backslashes' => ['\\\\evil.example/pay', ''],
            'slash and backslash' => ['/\\evil.example/pay', ''],
            'protocol-relative with a tab' => ["/\t/evil.example/pay", ''],
        ];
    }
}
