<?php

namespace Tpay\Tests\OpenApi\Utilities;

use Doctrine\Common\Cache\ArrayCache;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use PSX\Cache\Pool;
use Tpay\OpenApi\Http\NetworkException;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment;
use Tpay\OpenApi\Utilities\Cache;
use Tpay\OpenApi\Utilities\CacheCertificateProvider;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification;
use Tpay\Tests\OpenApi\Mock\CertificateFactory;
use Tpay\Tests\OpenApi\Mock\HttpClientStub;
use Tpay\Tests\OpenApi\Mock\RequestParserMock;

/**
 * Download of the signing certificate through the PSR-18 client of the SDK (the same one as for API calls).
 *
 * @covers \Tpay\OpenApi\Utilities\CacheCertificateProvider
 * @covers \Tpay\OpenApi\Webhook\JWSVerifiedPaymentNotification
 */
class CacheCertificateProviderDownloadTest extends TestCase
{
    const X5U = 'https://secure.tpay.com/x509/notifications-jws.pem';

    public function testCertificateIsDownloadedWithThePsr18Client()
    {
        $client = HttpClientStub::responding(200, CertificateFactory::pem('valid'));

        $x509 = $this->provider($client)->provide(self::X5U, true);

        self::assertTrue($x509->validateSignature());
        self::assertCount(1, $client->requests);
        self::assertSame('GET', $client->requests[0]->getMethod());
        self::assertSame(self::X5U, (string) $client->requests[0]->getUri());
        self::assertSame(['Host' => ['secure.tpay.com']], $client->requests[0]->getHeaders());
        self::assertSame('', (string) $client->requests[0]->getBody());
    }

    /**
     * @dataProvider failedDownloadProvider
     *
     * @param int    $statusCode
     * @param string $body
     * @param string $expectedMessage
     */
    public function testOnlyADirectResponseWithACertificateIsAccepted($statusCode, $body, $expectedMessage)
    {
        $client = HttpClientStub::responding($statusCode, $body, [['Location', 'https://attacker.example/x.pem']]);

        try {
            $this->provider($client)->provide(self::X5U, true);
            self::fail('TpayException expected');
        } catch (TpayException $exception) {
            self::assertNotFalse(strpos($exception->getMessage(), $expectedMessage), $exception->getMessage());
        }
        self::assertCount(1, $client->requests);
    }

    public function failedDownloadProvider()
    {
        $certificate = CertificateFactory::pem('valid');

        return [
            'not found' => [404, 'Not Found', 'Unable to download certificate'],
            'redirect is not followed' => [302, $certificate, 'Unable to download certificate'],
            'permanent redirect' => [301, '', 'Unable to download certificate'],
            'partial content' => [206, $certificate, 'Unable to download certificate'],
            'server error' => [500, $certificate, 'Unable to download certificate'],
            'empty body' => [200, '', 'Unable to download certificate'],
            'too large' => [200, $certificate.str_repeat("\n", CacheCertificateProvider::MAX_CERTIFICATE_SIZE), 'Certificate is too large'],
            'not a certificate' => [200, CertificateFactory::GARBAGE, 'not signed by Tpay CA'],
        ];
    }

    /** Without a custom root CA the Tpay CA is downloaded with the same client, from the fixed Tpay address. */
    public function testTpayCaIsDownloadedWithThePsr18Client()
    {
        $client = new HttpClientStub(static function (RequestInterface $request) {
            return HttpClientStub::response(
                200,
                '/x509/tpay-jws-root.pem' === $request->getUri()->getPath()
                    ? CertificateFactory::caBundle(false)
                    : CertificateFactory::pem('sandbox-valid')
            );
        });
        $cache = new Cache(new Pool(new ArrayCache()));
        $x5u = 'https://secure.sandbox.tpay.com/x509/notifications-jws.pem';

        foreach ([1, 2] as $attempt) {
            $provider = new CacheCertificateProvider($cache, null, new Transport($client));
            self::assertTrue($provider->provide($x5u, false)->validateSignature());
        }

        self::assertCount(2, $client->requests);
        self::assertSame('GET', $client->requests[0]->getMethod());
        self::assertSame('https://secure.sandbox.tpay.com/x509/tpay-jws-root.pem', (string) $client->requests[0]->getUri());
        self::assertSame(['Host' => ['secure.sandbox.tpay.com']], $client->requests[0]->getHeaders());
        self::assertSame($x5u, (string) $client->requests[1]->getUri());
    }

    /**
     * @dataProvider failedDownloadProvider
     *
     * @param int    $statusCode
     * @param string $body
     * @param string $expectedMessage
     */
    public function testOnlyADirectResponseWithACertificateIsAcceptedAsTpayCa($statusCode, $body, $expectedMessage)
    {
        $client = HttpClientStub::responding($statusCode, $body, [['Location', 'https://attacker.example/x.pem']]);
        $cache = new Cache(new Pool(new ArrayCache()));
        $provider = new CacheCertificateProvider($cache, null, new Transport($client));
        if ('not signed by Tpay CA' === $expectedMessage) {
            $expectedMessage = 'CA certificate is invalid';
        }

        foreach ([$expectedMessage, 'failed recently'] as $message) {
            try {
                $provider->provide(self::X5U, true);
                self::fail('TpayException expected');
            } catch (TpayException $exception) {
                self::assertNotFalse(strpos($exception->getMessage(), $message), $exception->getMessage());
            }
        }

        // one request for the CA; the signing certificate is not requested while the CA is unavailable
        self::assertCount(1, $client->requests);
        self::assertSame(CacheCertificateProvider::PRODUCTION_ROOT_CA_URL, (string) $client->requests[0]->getUri());
        self::assertNull($cache->get('trusted_'.md5(CacheCertificateProvider::PRODUCTION_ROOT_CA_URL)));
    }

    public function testClientFailureIsADownloadFailure()
    {
        $client = new HttpClientStub(static function (RequestInterface $request) {
            throw new NetworkException('cURL error 6: Could not resolve host', $request);
        });
        $provider = $this->provider($client);

        foreach (['Unable to download certificate', 'failed recently'] as $expectedMessage) {
            try {
                $provider->provide(self::X5U, true);
                self::fail('TpayException expected');
            } catch (TpayException $exception) {
                self::assertNotFalse(strpos($exception->getMessage(), $expectedMessage), $exception->getMessage());
            }
        }
        self::assertCount(1, $client->requests);
    }

    public function testOnlyHttpsUrlIsRequested()
    {
        $client = HttpClientStub::responding(200, CertificateFactory::pem('valid'));
        $provider = $this->provider($client);

        foreach (['http://secure.tpay.com/x509/a.pem', 'file:///etc/passwd', 'ftp://secure.tpay.com/a.pem', 'HTTPS://secure.tpay.com/x509/a.pem'] as $url) {
            try {
                $provider->provide($url, true);
                self::fail('TpayException expected for '.$url);
            } catch (TpayException $exception) {
                self::assertNotFalse(strpos($exception->getMessage(), 'must use https'));
            }
        }
        self::assertSame([], $client->requests);
    }

    /** The whole path: signed notification, certificate downloaded with the HTTP client, chain to the root CA. */
    public function testNotificationSignedWithTheDownloadedCertificateIsAccepted()
    {
        $client = HttpClientStub::responding(200, CertificateFactory::pem('valid'));
        $provider = $this->provider($client);
        $data = [
            'id' => '1010',
            'tr_id' => 'TR-1',
            'tr_date' => '2026-12-10 09:27:59',
            'tr_crc' => 'crc',
            'tr_amount' => '10.00',
            'tr_paid' => '10.00',
            'tr_desc' => 'Order',
            'tr_status' => 'TRUE',
            'tr_error' => 'none',
            'tr_email' => 'test@example.com',
        ];
        $data['md5sum'] = md5('1010TR-110.00crcsecret');
        $payload = http_build_query($data);
        $header = self::encode((string) json_encode(['alg' => 'RS256', 'x5u' => self::X5U]));
        openssl_sign($header.'.'.self::encode($payload), $signature, CertificateFactory::signingKey(), OPENSSL_ALGO_SHA256);
        $jws = $header.'..'.self::encode($signature);

        foreach ([1, 2] as $attempt) {
            $notification = new JWSVerifiedPaymentNotification(
                $provider,
                'secret',
                true,
                new RequestParserMock('application/x-www-form-urlencoded', null, $payload, $jws),
                1010
            );
            self::assertInstanceOf(BasicPayment::class, $notification->getNotification());
        }
        self::assertCount(1, $client->requests);

        $tampered = new JWSVerifiedPaymentNotification(
            $provider,
            'secret',
            true,
            new RequestParserMock('application/x-www-form-urlencoded', null, str_replace('10.00', '99.00', $payload), $jws),
            1010
        );
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Invalid JWS signature');
        $tampered->getNotification();
    }

    /**
     * @param string $value
     *
     * @return string
     */
    private static function encode($value)
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /** @return CacheCertificateProvider */
    private function provider(HttpClientStub $client)
    {
        return new CacheCertificateProvider(
            new Cache(new Pool(new ArrayCache())),
            CertificateFactory::pem('root'),
            new Transport($client)
        );
    }
}
