<?php

namespace Tpay\OpenApi\Http;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tpay\OpenApi\Http\Psr7\Response;
use Tpay\OpenApi\Http\Psr7\Stream;

/**
 * Small PSR-18 client based on ext-curl, used when no other client is given and Guzzle is not installed.
 * TLS certificates are always verified and redirects are never followed.
 *
 * @psalm-api
 */
final class CurlClient implements ClientInterface
{
    /** @var int */
    private $timeout;

    /** @var int */
    private $connectTimeout;

    /**
     * @param int $timeout        seconds
     * @param int $connectTimeout seconds
     */
    public function __construct(int $timeout = Transport::TIMEOUT, int $connectTimeout = Transport::CONNECT_TIMEOUT)
    {
        $this->timeout = $timeout;
        $this->connectTimeout = $connectTimeout;
    }

    /** @return int seconds */
    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /** @return int seconds */
    public function getConnectTimeout(): int
    {
        return $this->connectTimeout;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        if (!function_exists('curl_init')) {
            throw new NetworkException('cURL extension is not available', $request);
        }

        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            $headers[] = $name.': '.implode(', ', $values);
        }
        $reasonPhrase = '';
        $responseHeaders = [];
        $responseBody = fopen('php://temp', 'w+b');

        $curl = curl_init();
        $options = [
            CURLOPT_URL => (string) $request->getUri(),
            CURLOPT_CUSTOMREQUEST => $request->getMethod(),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_NOBODY => 'HEAD' === $request->getMethod(),
            CURLOPT_FILE => $responseBody,
            CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$reasonPhrase, &$responseHeaders) {
                if (1 === preg_match('#^HTTP/\S+ \d{3} ?(.*)$#', trim($line), $matches)) {
                    // status line; headers of an earlier interim response (e.g. 100 Continue) are dropped
                    $reasonPhrase = $matches[1];
                    $responseHeaders = [];
                } elseif (false !== strpos($line, ':')) {
                    $responseHeaders[] = array_map('trim', explode(':', $line, 2));
                }

                return strlen($line);
            },
        ];
        if (defined('CURLOPT_PATH_AS_IS')) {
            $options[CURLOPT_PATH_AS_IS] = true;
        }
        curl_setopt_array($curl, $options);
        $body = (string) $request->getBody();
        if ('' !== $body || in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true)) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }

        $success = curl_exec($curl);
        $error = sprintf('cURL error %d: %s', curl_errno($curl), curl_error($curl));
        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) {
            curl_close($curl);
        }
        if (false === $success) {
            fclose($responseBody);

            throw new NetworkException($error, $request);
        }
        rewind($responseBody);

        return new Response($statusCode, $responseHeaders, new Stream($responseBody), $reasonPhrase);
    }
}
