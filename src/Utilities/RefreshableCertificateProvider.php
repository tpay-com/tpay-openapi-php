<?php

namespace Tpay\OpenApi\Utilities;

use Tpay\OpenApi\Utilities\phpseclib\File\X509;

/**
 * A certificate provider that can download a cached signing certificate again. JWSVerifiedPaymentNotification calls
 * refresh() once when a signature does not verify with the cached certificate, so a certificate rotated under
 * the same name is picked up without waiting for the cache to expire.
 */
interface RefreshableCertificateProvider extends CertificateProvider
{
    /**
     * Downloads and validates the signing certificate again, bypassing the cache. Implementations must limit how
     * often this is done: an unauthenticated request can trigger it.
     *
     * @param string $certificatePath URL of the signing certificate (x5u)
     * @param bool   $productionMode  true for production, false for sandbox
     *
     * @throws TpayException
     *
     * @return null|X509 null when the certificate was not downloaded again (refreshed recently) or has not changed
     */
    public function refresh(string $certificatePath, bool $productionMode): ?X509;
}
