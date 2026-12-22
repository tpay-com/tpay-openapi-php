<?php

namespace Tpay\Tests\OpenApi\Utilities;

use PHPUnit\Framework\TestCase;
use Tpay\OpenApi\Utilities\ServerValidator;

/**
 * @covers \Tpay\OpenApi\Utilities\ServerValidator
 */
class ServerValidatorTest extends TestCase
{
    const SECURE_IP = '195.149.229.109';

    /** @var array<string, mixed> */
    private $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    /**
     * @dataProvider requestProvider
     *
     * @param bool        $validateForwardedIP
     * @param null|string $remoteIP
     * @param null|string $forwardedIP
     * @param bool        $expected
     */
    public function testIsValid($validateForwardedIP, $remoteIP, $forwardedIP, $expected, array $trustedProxies = [])
    {
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);
        if (null !== $remoteIP) {
            $_SERVER['REMOTE_ADDR'] = $remoteIP;
        }
        if (null !== $forwardedIP) {
            $_SERVER['HTTP_X_FORWARDED_FOR'] = $forwardedIP;
        }

        self::assertSame($expected, (new ServerValidator(true, $validateForwardedIP, [self::SECURE_IP], $trustedProxies))->isValid());
    }

    public function requestProvider()
    {
        return [
            'secure remote address' => [false, self::SECURE_IP, null, true],
            'other remote address' => [false, '10.0.0.1', null, false],
            'no address' => [true, null, null, false],
            'forwarded address not trusted' => [false, '10.0.0.1', self::SECURE_IP, false],
            'forwarded address from a trusted proxy' => [true, '10.0.0.1', self::SECURE_IP, true, ['10.0.0.1']],
            'forwarded address from a trusted proxy range' => [true, '10.0.0.1', self::SECURE_IP, true, ['10.0.0.0/8']],
            'other forwarded address' => [true, '10.0.0.1', '10.0.0.2', false, ['10.0.0.1']],
            // CL-26-016: X-Forwarded-For is set by the client unless a trusted proxy is in front of the shop
            'forwarded address without trusted proxies' => [true, '10.0.0.1', self::SECURE_IP, false],
            'forwarded address from an untrusted remote address' => [true, '203.0.113.7', self::SECURE_IP, false, ['10.0.0.1']],
            // multi-hop list: the right-most address that is not a trusted proxy is the client
            'secure address appended by a trusted proxy' => [true, '10.0.0.1', '203.0.113.7, '.self::SECURE_IP, true, ['10.0.0.1']],
            'secure address spoofed by the client' => [true, '10.0.0.1', self::SECURE_IP.', 203.0.113.7', false, ['10.0.0.1']],
            'chain of trusted proxies' => [true, '10.0.0.1', self::SECURE_IP.', 10.0.0.2', true, ['10.0.0.0/8']],
            'malformed forwarded address' => [true, '10.0.0.1', 'unknown, '.self::SECURE_IP.'x', false, ['10.0.0.1']],
            'only trusted proxies' => [true, '10.0.0.1', '10.0.0.2', false, ['10.0.0.0/8']],
            'ipv6 trusted proxy' => [true, '2001:db8::1', self::SECURE_IP, true, ['2001:db8::/32']],
        ];
    }

    /** @dataProvider ipRangeProvider */
    public function testIpMatches(string $ip, string $range, bool $expected)
    {
        self::assertSame($expected, ServerValidator::ipMatches($ip, $range));
    }

    public function ipRangeProvider()
    {
        return [
            'same address' => ['10.0.0.1', '10.0.0.1', true],
            'other address' => ['10.0.0.2', '10.0.0.1', false],
            'in range' => ['192.168.1.200', '192.168.1.128/25', true],
            'out of range' => ['192.168.1.100', '192.168.1.128/25', false],
            'zero prefix' => ['8.8.8.8', '0.0.0.0/0', true],
            'invalid prefix' => ['10.0.0.1', '10.0.0.0/33', false],
            'mixed families' => ['10.0.0.1', '::ffff:10.0.0.1', false],
            'ipv6 range' => ['2001:db8::5', '2001:db8::/64', true],
            'not an address' => ['x', '10.0.0.0/8', false],
        ];
    }

    public function testValidationCanBeDisabled()
    {
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR']);

        self::assertTrue((new ServerValidator(false, false, [self::SECURE_IP]))->isValid());
    }
}
