<?php

namespace Tpay\Tests\OpenApi\Mock;

use InvalidArgumentException;
use RuntimeException;

/**
 * X.509 test certificates generated on the fly with ext-openssl (once per test run):
 *  - root:    self-signed test root CA,
 *  - valid:   signing certificate issued by root,
 *  - rotated: signing certificate issued by root with another key (see rotatedSigningKey()),
 *  - expired: like valid, validity period in the past,
 *  - future:  like valid, validity period in the future,
 *  - rogue:   self-signed certificate with the subject of root and a different key,
 *  - other:   self-signed certificate of an unrelated CA,
 *  - production-ca, sandbox-ca:       intermediate CA of an environment, issued by root,
 *  - production-valid, sandbox-valid: signing certificate issued by the intermediate CA of the environment.
 *
 * Tpay serves the CA of an environment as one file with the intermediate CA and the root CA: see caBundle().
 */
final class CertificateFactory
{
    const GARBAGE = "<html>not a certificate</html>\n";

    /** Looks like base64 but is not: phpseclib 3 with ext-sodium throws SodiumException for it. */
    const TEXT = 'FALSE';

    /** @var null|array<string, string> */
    private static $certificates;

    /** @var mixed */
    private static $signingKey;

    /** @var mixed */
    private static $rotatedSigningKey;

    /**
     * @param string $name one of the names listed in the class description, garbage or text
     *
     * @return string PEM
     */
    public static function pem($name)
    {
        if ('garbage' === $name) {
            return self::GARBAGE;
        }
        if ('text' === $name) {
            return self::TEXT;
        }
        if (null === self::$certificates) {
            self::generate();
        }
        if (!isset(self::$certificates[$name])) {
            throw new InvalidArgumentException('Unknown test certificate: '.$name);
        }

        return self::$certificates[$name];
    }

    /**
     * @param bool $productionMode
     *
     * @return string PEM with the intermediate CA of the environment and the root CA, like tpay-jws-root.pem
     */
    public static function caBundle($productionMode)
    {
        return self::pem($productionMode ? 'production-ca' : 'sandbox-ca').self::pem('root');
    }

    /** @return mixed private key of every signing certificate (valid, expired, future, production-valid, sandbox-valid) */
    public static function signingKey()
    {
        self::pem('valid');

        return self::$signingKey;
    }

    /** @return mixed private key of the rotated certificate */
    public static function rotatedSigningKey()
    {
        self::pem('rotated');

        return self::$rotatedSigningKey;
    }

    /** @return string PEM with the valid certificate and its private key (e.g. for a local TLS server) */
    public static function pemWithKey()
    {
        if (!openssl_pkey_export(self::signingKey(), $key)) {
            throw new RuntimeException('Unable to export a test private key');
        }

        return self::pem('valid').$key;
    }

    private static function generate()
    {
        $rootKey = self::key();
        $rogueKey = self::key();
        self::$signingKey = self::key();
        self::$rotatedSigningKey = self::key();
        $rootSubject = ['commonName' => 'Tpay SDK test root CA'];

        $root = self::issue($rootSubject, $rootKey, null, $rootKey);
        $valid = self::issue(['commonName' => 'Tpay SDK test signing certificate'], self::$signingKey, $root, $rootKey);

        $productionKey = self::key();
        $sandboxKey = self::key();
        $productionCa = self::issue(['commonName' => 'Tpay SDK test production CA'], $productionKey, $root, $rootKey);
        $sandboxCa = self::issue(['commonName' => 'Tpay SDK test sandbox CA'], $sandboxKey, $root, $rootKey);
        $signingSubject = ['commonName' => 'Tpay SDK test signing certificate'];

        self::$certificates = [
            'root' => $root,
            'valid' => $valid,
            'rotated' => self::issue(['commonName' => 'Tpay SDK test signing certificate'], self::$rotatedSigningKey, $root, $rootKey),
            'production-ca' => $productionCa,
            'sandbox-ca' => $sandboxCa,
            'production-valid' => self::issue($signingSubject, self::$signingKey, $productionCa, $productionKey),
            'sandbox-valid' => self::issue($signingSubject, self::$signingKey, $sandboxCa, $sandboxKey),
            'expired' => self::withValidity($valid, $rootKey, '-2 years', '-1 year'),
            'future' => self::withValidity($valid, $rootKey, '+1 year', '+2 years'),
            'rogue' => self::issue($rootSubject, $rogueKey, null, $rogueKey),
            'other' => self::issue(['commonName' => 'Tpay SDK test other CA'], $rogueKey, null, $rogueKey),
        ];
    }

    /** @return mixed */
    private static function key()
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if (false === $key) {
            throw new RuntimeException('Unable to generate a test private key');
        }

        return $key;
    }

    /**
     * @param array<string, string> $subject
     * @param mixed                 $subjectKey
     * @param null|string           $issuer     PEM of the issuer certificate, null = self-signed
     * @param mixed                 $issuerKey
     *
     * @return string PEM
     */
    private static function issue(array $subject, $subjectKey, $issuer, $issuerKey)
    {
        $options = ['digest_alg' => 'sha256'];
        $csr = openssl_csr_new($subject, $subjectKey, $options);
        $certificate = false === $csr ? false : openssl_csr_sign($csr, $issuer, $issuerKey, 30, $options, random_int(1, PHP_INT_MAX));
        if (false === $certificate || !openssl_x509_export($certificate, $pem)) {
            throw new RuntimeException('Unable to generate a test certificate');
        }

        return $pem;
    }

    /**
     * ext-openssl cannot set notBefore, so the validity period (two UTCTime values of the same length)
     * is replaced in the DER and the certificate is signed again with the issuer key.
     *
     * @param string $pem
     * @param mixed  $issuerKey
     * @param string $notBefore relative date
     * @param string $notAfter  relative date
     *
     * @return string PEM
     */
    private static function withValidity($pem, $issuerKey, $notBefore, $notAfter)
    {
        $der = base64_decode((string) preg_replace('/-----[A-Z ]+-----|\s/', '', $pem));
        $validity = "\x30\x1e\x17\x0d".gmdate('ymdHis', strtotime($notBefore))."Z\x17\x0d".gmdate('ymdHis', strtotime($notAfter)).'Z';
        $der = preg_replace('/\x30\x1e\x17\x0d\d{12}Z\x17\x0d\d{12}Z/', $validity, $der, 1, $replaced);
        // Certificate ::= SEQUENCE (4-byte header) { tbsCertificate SEQUENCE (4-byte header), algorithm, signature }
        $tbsCertificate = substr($der, 4, 4 + unpack('n', substr($der, 6, 2))[1]);
        if (1 !== $replaced || !openssl_sign($tbsCertificate, $signature, $issuerKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Unable to change the validity period of a test certificate');
        }
        $der = substr($der, 0, -strlen($signature)).$signature;

        return "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END CERTIFICATE-----\n";
    }
}
