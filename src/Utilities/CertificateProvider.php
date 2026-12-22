<?php

namespace Tpay\OpenApi\Utilities;

use Tpay\OpenApi\Utilities\phpseclib\File\X509;

interface CertificateProvider
{
    /**
     * Returns the signing certificate from $certificatePath, verified against the trusted Tpay CA
     * of the given environment.
     *
     * @param string $certificatePath URL of the signing certificate (x5u)
     * @param bool   $productionMode  true for production, false for sandbox
     *
     * @throws TpayException
     *
     * @return X509
     */
    public function provide(string $certificatePath, bool $productionMode);
}
