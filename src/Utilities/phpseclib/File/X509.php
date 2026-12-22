<?php

namespace Tpay\OpenApi\Utilities\phpseclib\File;

use RuntimeException;
use Tpay\OpenApi\Utilities\TpayException;

if (class_exists('phpseclib3\File\X509')) {
    class X509 extends \phpseclib3\File\X509
    {
        /**
         * @psalm-suppress PossiblyUnusedParam psalm attributes the calls to the other conditional declaration of this class
         *
         * @param mixed  $publicKey
         * @param string $hash
         * @param int    $signature
         *
         * @throws TpayException
         */
        public function withSettings($publicKey, $hash, $signature)
        {
            if (!$publicKey instanceof \phpseclib3\Crypt\RSA\PublicKey) {
                throw new TpayException('Certificate does not contain an RSA public key');
            }

            return $publicKey->withHash($hash)->withPadding($signature);
        }
    }
} elseif (class_exists('phpseclib\File\X509')) {
    class X509 extends \phpseclib\File\X509
    {
        /**
         * @param mixed  $publicKey
         * @param string $hash
         * @param int    $signature
         *
         * @throws TpayException
         */
        public function withSettings($publicKey, $hash, $signature)
        {
            if (!$publicKey instanceof \phpseclib\Crypt\RSA) {
                throw new TpayException('Certificate does not contain an RSA public key');
            }

            $publicKey->setHash($hash);
            $publicKey->setSignatureMode($signature);

            return $publicKey;
        }
    }
} else {
    throw new RuntimeException('Cannot find supported phpseclib/phpseclib library');
}
