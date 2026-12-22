<?php

namespace Tpay\Tests\OpenApi;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionType;
use Tpay\OpenApi\Api\ApiAction;
use Tpay\OpenApi\Http\CurlClient;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\CacheCertificateProvider;
use Tpay\OpenApi\Utilities\CertificateProvider;
use Tpay\OpenApi\Webhook\NotificationOwnershipVerifierInterface;

/**
 * Signatures that are new or changed in 3.0.0 have parameter and return types.
 *
 * @coversNothing
 */
class SignaturesTest extends TestCase
{
    /**
     * @dataProvider signatureProvider
     *
     * @param string             $class
     * @param string             $method
     * @param array<null|string> $parameters
     * @param null|string        $return
     */
    public function testSignature($class, $method, array $parameters, $return)
    {
        $reflection = new ReflectionMethod($class, $method);
        $types = [];
        foreach ($reflection->getParameters() as $parameter) {
            $types[] = $parameter->hasType() ? self::name($parameter->getType()) : null;
        }

        self::assertSame($parameters, $types);
        self::assertSame($return, $reflection->hasReturnType() ? self::name($reflection->getReturnType()) : null);
    }

    public function signatureProvider()
    {
        return [
            [CertificateProvider::class, 'provide', ['string', 'bool'], null],
            [CacheCertificateProvider::class, '__construct', [Cache::class, '?string', '?'.Transport::class], null],
            [NotificationOwnershipVerifierInterface::class, 'verify', ['Tpay\OpenApi\Model\Objects\Objects', '?int'], null],
            [Transport::class, 'send', ['string', 'string', 'array', '?string'], 'Psr\Http\Message\ResponseInterface'],
            [CurlClient::class, '__construct', ['int', 'int'], null],
            [ApiAction::class, 'overrideApiUrl', ['string', 'bool'], null],
            [ApiAction::class, 'encodePathSegment', [null], 'string'],
        ];
    }

    /**
     * @param ReflectionType $type
     *
     * @return string
     */
    private static function name($type)
    {
        $name = method_exists($type, 'getName') ? $type->getName() : (string) $type;

        return ($type->allowsNull() && 'mixed' !== $name ? '?' : '').$name;
    }
}
