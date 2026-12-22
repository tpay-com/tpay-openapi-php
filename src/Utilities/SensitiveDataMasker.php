<?php

namespace Tpay\OpenApi\Utilities;

use Throwable;

/**
 * Masks credentials, payment instrument data and payer personal data before they are written to logs.
 */
final class SensitiveDataMasker
{
    const MASK = '***';

    /**
     * Keys (normalized: lowercase, without "_" and "-") whose whole value is replaced with the mask.
     * Arrays under these keys (e.g. "payer", "address") are masked entirely.
     */
    const SENSITIVE_KEYS = [
        // credentials
        'clientsecret',
        'accesstoken',
        'refreshtoken',
        'authorization',
        'password',
        'secret',
        'apikey',
        'apipassword',
        // payment instruments
        'bliktoken',
        'blikpaymentdata',
        'card',
        'carddata',
        'cardpaymentdata',
        'cardtoken',
        'token',
        'tokenvalue',
        'tokenpaymentdatatokenvalue',
        'preauthorizedtoken',
        'applepaypaymentdata',
        'googlepaypaymentdata',
        'cvc',
        'cvv',
        'pan',
        'cardnumber',
        'paymentinstrument',
        'alias',
        'aliases',
        'blikalias',
        'aliasvalue',
        'blikpayid',
        'payid',
        // merchant secrets
        'confirmationcode',
        'securitycode',
        'merchantsecret',
        'md5sum',
        // payer / personal data
        'payer',
        'contact',
        'email',
        'payeremail',
        'tremail',
        'phone',
        'surname',
        'address',
        'owneraddress',
        'ownername',
        'street',
        'housenumber',
        'flatnumber',
        'postalcode',
        'taxid',
        'regon',
        'krs',
        'pesel',
        'person',
        'persons',
        'contactperson',
        'dateofbirth',
        'serialnumber',
        'ip',
        'useragent',
        'account',
        'accountnumber',
        'accountno',
        'bankaccount',
        'iban',
        'receiver',
    ];

    const SENSITIVE_HEADERS = [
        'authorization',
        'proxyauthorization',
        'cookie',
        'setcookie',
        'xapikey',
    ];

    /** Returned by maskString() when the text cannot be masked reliably (e.g. PCRE backtrack limit). */
    const MASKING_ERROR = '[MASKING_ERROR]';

    /**
     * @param mixed $data
     *
     * @return mixed
     */
    public static function maskData($data)
    {
        if ($data instanceof Throwable) {
            return $data;
        }
        if (is_object($data)) {
            $data = json_decode((string) json_encode($data), true);
        }
        if (!is_array($data)) {
            return $data;
        }

        $result = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $result[$key] = null === $value ? null : self::MASK;

                continue;
            }
            $result[$key] = self::maskData($value);
        }

        return $result;
    }

    /**
     * @param array<string, string> $headers name => value
     *
     * @return array<string, string>
     */
    public static function maskHeaders(array $headers)
    {
        foreach ($headers as $name => $value) {
            if (in_array(self::normalize((string) $name), self::SENSITIVE_HEADERS, true)) {
                $headers[$name] = preg_match('/^(Bearer|Basic|Digest)\s/i', (string) $value, $matches) ? $matches[1].' '.self::MASK : self::MASK;
            }
        }

        return $headers;
    }

    /**
     * Masks a URL or a short free text (e.g. an exception message of the HTTP client): Bearer / Basic credentials,
     * the BLIK alias in /blik/alias/<value> and sensitive key=value pairs. Structured data goes through maskData().
     * Fails closed: when a regular expression fails, MASKING_ERROR is returned instead of the unmasked text.
     *
     * @param string $text
     *
     * @return string
     */
    public static function maskString($text)
    {
        if (!is_string($text) || '' === $text) {
            return $text;
        }

        $text = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9\-._~+\/]+=*/i', '$1 '.self::MASK, $text);
        if (null !== $text) {
            $text = preg_replace('~(/blik/alias/)[^?/\s"#]+~i', '$1'.self::MASK, $text);
        }
        if (null !== $text) {
            // keys of nested query parameters too: payer[email]=..., payer%5Bemail%5D=...
            $text = preg_replace_callback(
                '/([?&\s]|^)([A-Za-z0-9_\-.%\[\]]+)=([^&\s"]*)/',
                function ($matches) {
                    return self::isSensitiveQueryKey($matches[2]) ? $matches[1].$matches[2].'='.self::MASK : $matches[0];
                },
                $text
            );
        }

        return null === $text ? self::MASKING_ERROR : $text;
    }

    /**
     * A query parameter name is sensitive when any of its parts is (payer[email], data.card, payer%5Bemail%5D).
     *
     * @param string $key
     */
    private static function isSensitiveQueryKey($key): bool
    {
        foreach ((array) preg_split('/[\[\].]+/', rawurldecode($key), -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (self::isSensitiveKey((string) $part)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $key
     *
     * @return bool
     */
    private static function isSensitiveKey($key)
    {
        return in_array(self::normalize($key), self::SENSITIVE_KEYS, true);
    }

    /**
     * @param string $key
     *
     * @return string
     */
    private static function normalize($key)
    {
        return strtolower(str_replace(['_', '-', ' '], '', trim($key)));
    }
}
