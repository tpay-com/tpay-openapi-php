<?php

namespace Tpay\OpenApi\Webhook;

use InvalidArgumentException;
use Psr\Log\LogLevel;
use SensitiveParameter;
use Tpay\OpenApi\Exception\TpayThrowable;
use Tpay\OpenApi\Model\Fields\Field;
use Tpay\OpenApi\Model\Objects\NotificationBody\BasicPayment;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasExpired;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasRegister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUnregister;
use Tpay\OpenApi\Model\Objects\NotificationBody\BlikAliasUpdated;
use Tpay\OpenApi\Model\Objects\NotificationBody\MarketplaceTransaction;
use Tpay\OpenApi\Model\Objects\NotificationBody\MerchantIdAware;
use Tpay\OpenApi\Model\Objects\NotificationBody\Recurring;
use Tpay\OpenApi\Model\Objects\NotificationBody\Tokenization;
use Tpay\OpenApi\Model\Objects\NotificationBody\TokenUpdate;
use Tpay\OpenApi\Model\Objects\Objects;
use Tpay\OpenApi\Utilities\CertificateProvider;
use Tpay\OpenApi\Utilities\Logger;
use Tpay\OpenApi\Utilities\phpseclib\Crypt\RSA;
use Tpay\OpenApi\Utilities\phpseclib\File\X509;
use Tpay\OpenApi\Utilities\RefreshableCertificateProvider;
use Tpay\OpenApi\Utilities\RequestParser;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Utilities\Util;
use UnexpectedValueException;

/** @psalm-api */
class JWSVerifiedPaymentNotification extends Notification
{
    const PRODUCTION_PREFIX = 'https://secure.tpay.com';
    const SANDBOX_PREFIX = 'https://secure.sandbox.tpay.com';

    /** Path of a signing certificate: one file name in /x509/, without dot-segments, empty segments, query or fragment. */
    const CERTIFICATE_PATH_PATTERN = '/x509/[A-Za-z0-9][A-Za-z0-9._-]*\\.pem';

    /** Notification class by the "type" field (the data is in "data"). */
    private const TYPES = [
        'tokenization' => Tokenization::class,
        'token_update' => TokenUpdate::class,
        'marketplace_transaction' => MarketplaceTransaction::class,
    ];

    /** Notification class by the "event" field (the data is in "msg_value"). */
    private const EVENTS = [
        'ALIAS_REGISTER' => BlikAliasRegister::class,
        'ALIAS_UNREGISTER' => BlikAliasUnregister::class,
        'ALIAS_UPDATE' => BlikAliasUpdated::class,
        'ALIAS_EXPIRED' => BlikAliasExpired::class,
    ];

    /** @var bool */
    private $productionMode;

    /** @var string */
    private $merchantSecret;

    /** @var RequestParser */
    private $requestParser;

    /** @var CertificateProvider */
    private $certificateProvider;

    /** @var null|int */
    private $merchantId;

    /** @var NotificationOwnershipVerifierInterface */
    private $ownershipVerifier;

    /**
     * Every notification is bound to the configured merchant before it is returned (STRICT mode):
     *  - BasicPayment: md5sum computed with $merchantSecret must match; if $merchantId is set, `id` must match too,
     *  - BlikAlias*: top-level `id` of the signed payload must equal $merchantId ($merchantId is REQUIRED),
     *  - Tokenization, TokenUpdate, MarketplaceTransaction, Recurring: their payload carries no merchant-bound data,
     *    so they are accepted only when $ownershipVerifier confirms the ownership out-of-band. When no verifier is
     *    passed, DefaultNotificationOwnershipVerifier is used, which currently rejects them (fail-closed).
     *
     * @param string                                      $merchantSecret    Merchant notification check secret (security code), must not be empty
     * @param null|bool                                   $productionMode    true for prod or false for sandbox environment (null: prod)
     * @param null|int|string                             $merchantId        Merchant (seller) id, required for BLIK alias notifications
     * @param null|NotificationOwnershipVerifierInterface $ownershipVerifier Required to accept notifications without merchant-bound data (default: DefaultNotificationOwnershipVerifier, fail-closed)
     *
     * @throws TpayException when $merchantSecret is empty or $merchantId is not a positive integer
     */
    public function __construct(
        CertificateProvider $certificateProvider,
        #[SensitiveParameter]
        string $merchantSecret,
        ?bool $productionMode = true,
        ?RequestParser $requestParser = null,
        $merchantId = null,
        ?NotificationOwnershipVerifierInterface $ownershipVerifier = null
    ) {
        if ('' === trim($merchantSecret)) {
            throw new TpayException('Merchant secret (notification security code) must not be empty');
        }
        $this->productionMode = null === $productionMode ? true : $productionMode;
        $this->merchantSecret = $merchantSecret;
        $this->merchantId = null === $merchantId ? null : self::normalizeMerchantId($merchantId);
        // TODO: agree the default verifier behaviour with Tpay; until then it rejects
        $this->ownershipVerifier = null === $ownershipVerifier ? new DefaultNotificationOwnershipVerifier() : $ownershipVerifier;
        $this->requestParser = null === $requestParser ? new RequestParser() : $requestParser;
        $this->certificateProvider = $certificateProvider;
        parent::__construct();
    }

    /**
     * Get checked notification object.
     * If exception occurs it means that something went wrong with notification verification process.
     *
     * @throws TpayException
     *
     * @return BasicPayment|MarketplaceTransaction|Objects|Tokenization|TokenUpdate
     */
    public function getNotification()
    {
        try {
            // the signature is verified before the body is parsed
            $this->checkJwsSignature();
            $notification = $this->getNotificationObject();
            $this->checkMerchantBinding($notification);
        } catch (TpayException $exception) {
            Logger::log(LogLevel::ERROR, 'Tpay notification rejected: '.$exception->getMessage(), ['exception' => $exception]);

            throw $exception;
        } catch (InvalidArgumentException|TpayThrowable|UnexpectedValueException $exception) {
            // invalid field values of a signed notification; rethrown as TpayException, which integrations catch
            Logger::log(LogLevel::ERROR, 'Tpay notification rejected: invalid notification data', ['exception' => $exception]);

            throw new TpayException('Invalid notification data', 0, $exception);
        }

        return $notification;
    }

    /**
     * True for a signing certificate URL accepted in x5u: the Tpay host (production or sandbox) and
     * CERTIFICATE_PATH_PATTERN.
     *
     * @param mixed $url
     */
    public static function isCertificateUrl($url): bool
    {
        foreach ([self::PRODUCTION_PREFIX, self::SANDBOX_PREFIX] as $prefix) {
            if (self::matchesCertificateUrl($url, $prefix)) {
                return true;
            }
        }

        return false;
    }

    protected function checkJwsSignature()
    {
        $jws = $this->requestParser->getSignature();
        // A RequestParser subclass is not bound by the @return type of getSignature().
        // @phpstan-ignore-next-line
        $parts = is_string($jws) ? explode('.', $jws) : [];
        if (3 !== count($parts)) {
            throw new TpayException('Invalid JWS header');
        }
        [$headers, , $signature] = $parts;
        if ('' === $headers || '' === $signature) {
            throw new TpayException('Invalid JWS header');
        }
        $headersData = json_decode(self::base64UrlDecode($headers), true);
        if (!is_array($headersData) || (array_key_exists('alg', $headersData) && 'RS256' !== $headersData['alg'])) {
            throw new TpayException('Invalid JWS header');
        }
        $x5u = isset($headersData['x5u']) ? $headersData['x5u'] : null;
        if (null === $x5u) {
            throw new TpayException('Missing x5u header');
        }

        $this->checkX5u($x5u);

        // Notification data is parsed only from the signed body, so it must not be empty
        // (PHP does not expose a multipart/form-data body in php://input).
        $body = $this->requestParser->getPayload();
        if (!is_string($body) || '' === $body) {
            throw new TpayException('Empty notification body');
        }

        $x509 = $this->certificateProvider->provide($x5u, (bool) $this->productionMode);

        $signedData = $headers.'.'.str_replace('=', '', strtr(base64_encode($body), '+/', '-_'));
        $decodedSignature = self::base64UrlDecode($signature);

        if (!self::verifySignature($x509, $signedData, $decodedSignature)) {
            // a certificate rotated under the same name: the provider downloads it again (rate limited)
            $refreshed = $this->refreshCertificate($x5u);
            if (null === $refreshed || !self::verifySignature($refreshed, $signedData, $decodedSignature)) {
                throw new TpayException('FALSE - Invalid JWS signature');
            }
        }
    }

    /**
     * The certificate URL must point to the Tpay host of the configured environment (https, no port,
     * user info, query or fragment) and to a single file in /x509/ (CERTIFICATE_PATH_PATTERN): every
     * certificate has exactly one accepted URL, so it has one cache entry. The certificate itself is
     * validated against the Tpay CA.
     *
     * @param mixed $x5u
     *
     * @throws TpayException
     */
    private function checkX5u($x5u)
    {
        if (!self::matchesCertificateUrl($x5u, $this->getResourcePrefix())) {
            throw new TpayException('Wrong x5u url');
        }
    }

    /**
     * @param mixed  $url
     * @param string $prefix
     */
    private static function matchesCertificateUrl($url, $prefix): bool
    {
        return is_string($url) && 1 === preg_match('#^'.preg_quote($prefix, '#').self::CERTIFICATE_PATH_PATTERN.'$#D', $url);
    }

    /**
     * @param X509   $x509       as returned by the certificate provider
     * @param string $signedData
     * @param string $signature
     */
    private static function verifySignature($x509, $signedData, $signature): bool
    {
        $publicKey = $x509->withSettings($x509->getPublicKey(), 'sha256', RSA::SIGNATURE_PKCS1);

        return (bool) $publicKey->verify($signedData, $signature);
    }

    /**
     * @param string $x5u
     *
     * @return null|X509 the certificate downloaded again, null when the provider cannot or may not refresh it now
     */
    private function refreshCertificate($x5u): ?X509
    {
        if (!$this->certificateProvider instanceof RefreshableCertificateProvider) {
            return null;
        }

        try {
            return $this->certificateProvider->refresh($x5u, (bool) $this->productionMode);
        } catch (TpayException $exception) {
            Logger::log(LogLevel::WARNING, 'Tpay signing certificate could not be refreshed: '.$exception->getMessage());

            return null;
        }
    }

    /**
     * @param int    $id
     * @param string $transactionId
     * @param string $amount
     * @param string $orderId
     * @param string $requestMd5
     *
     * @throws TpayException
     */
    private function checkMd5Validity($id, $transactionId, $amount, $orderId, $requestMd5)
    {
        // The merchant secret is read from the property, never passed as an argument: arguments end up in stack traces.
        if (!is_string($requestMd5) || !hash_equals(md5($id.$transactionId.$amount.$orderId.$this->merchantSecret), $requestMd5)) {
            throw new TpayException('MD5 checksum is invalid');
        }
    }

    /**
     * Binds a JWS-verified notification to this merchant. Fail-closed: a notification without a merchant id
     * is accepted only when the ownership verifier confirms it.
     *
     * @throws TpayException
     */
    private function checkMerchantBinding(Objects $notification)
    {
        if ($notification instanceof BasicPayment) {
            $this->checkMd5($notification);
            if (null === $this->merchantId) {
                // already bound by md5sum (merchant secret); the merchant id is compared only when configured
                return;
            }
        }

        if ($notification instanceof MerchantIdAware) {
            $this->checkMerchantId($notification->getMerchantId());

            return;
        }

        if (true !== $this->ownershipVerifier->verify($notification, $this->merchantId)) {
            throw new TpayException(sprintf(
                'Notification %s was rejected by the ownership verifier',
                get_class($notification)
            ));
        }
    }

    /**
     * @param mixed $notificationMerchantId
     *
     * @throws TpayException
     */
    private function checkMerchantId($notificationMerchantId)
    {
        if (null === $this->merchantId) {
            throw new TpayException(
                'Merchant id must be configured in JWSVerifiedPaymentNotification to verify BLIK alias notifications'
            );
        }
        if (null === $notificationMerchantId || '' === $notificationMerchantId) {
            throw new TpayException('Notification does not contain merchant id');
        }
        if ((string) $notificationMerchantId !== (string) $this->merchantId) {
            throw new TpayException('Notification merchant id does not match the configured merchant id');
        }
    }

    /**
     * @param mixed $merchantId
     *
     * @throws TpayException
     *
     * @return int
     */
    private static function normalizeMerchantId($merchantId)
    {
        if (is_string($merchantId)) {
            $merchantId = trim($merchantId);
        }
        if (is_int($merchantId) && $merchantId > 0) {
            return $merchantId;
        }
        if (is_string($merchantId) && 1 === preg_match('/^[1-9][0-9]{0,17}$/', $merchantId)) {
            return (int) $merchantId;
        }

        throw new TpayException('Merchant id must be a positive integer');
    }

    /**
     * @param BasicPayment $notification
     *
     * @throws TpayException
     */
    private function checkMd5($notification)
    {
        $this->checkMd5Validity(
            $notification->id->getValue(),
            $notification->tr_id->getValue(),
            Util::numberFormat($notification->tr_amount->getValue()),
            $notification->tr_crc->getValue(),
            $notification->md5sum->getValue()
        );
    }

    /** @return string */
    private function getResourcePrefix()
    {
        if ($this->productionMode) {
            return self::PRODUCTION_PREFIX;
        }

        return self::SANDBOX_PREFIX;
    }

    /**
     * @throws TpayException
     *
     * @return BasicPayment|MarketplaceTransaction|Objects|Tokenization|TokenUpdate
     */
    private function getNotificationObject()
    {
        $source = $this->requestParser->getParsedContent();

        // request values are not quoted in exception messages
        if (isset($source['tr_id'])) {
            $requestBody = new BasicPayment();
        } elseif (isset($source['type'])) {
            $requestBody = self::create(self::TYPES, $source['type']);
            if (null === $requestBody || !isset($source['data']) || !is_array($source['data'])) {
                throw new TpayException('Not recognised or invalid notification type');
            }
            $source = $source['data'];
        } elseif (isset($source['event'])) {
            $requestBody = self::create(self::EVENTS, $source['event']);
            if (null === $requestBody || !isset($source['msg_value']) || !is_array($source['msg_value'])) {
                throw new TpayException('Not recognised or invalid notification event');
            }
            // the merchant id comes from the top level of the payload, not from msg_value
            $merchantId = isset($source['id']) ? $source['id'] : null;
            $source = $source['msg_value'];
            unset($source['id']);
            if (null !== $merchantId) {
                $source['id'] = $merchantId;
            }
        } elseif (isset($source['recurringId'])) {
            $requestBody = new Recurring();
        } else {
            throw new TpayException('Cannot determine notification type');
        }

        $source = $this->castRequestBody($source, $requestBody);

        $this->Manager
            ->setRequestBody($requestBody)
            ->setFields($source, false);

        return $this->Manager->getRequestBody();
    }

    /**
     * @param array<string, class-string<Objects>> $classes
     * @param mixed                                $name
     *
     * @return null|Objects
     */
    private static function create(array $classes, $name)
    {
        return is_string($name) && isset($classes[$name]) ? new $classes[$name]() : null;
    }

    /**
     * @param string $value
     *
     * @return string
     */
    private static function base64UrlDecode($value)
    {
        return (string) base64_decode(strtr($value, '-_', '+/'));
    }

    private function castRequestBody($source, $requestBody)
    {
        $fields = [];
        $definitions = $requestBody::OBJECT_FIELDS;

        foreach ($source as $parameter => $value) {
            if (!isset($definitions[$parameter])) {
                continue;
            }

            $definition = $definitions[$parameter];

            /** @var Field $field */
            $field = new $definition();

            $fields[$parameter] = Util::cast(
                $value,
                $field->getType()
            );
        }

        return $fields;
    }
}
