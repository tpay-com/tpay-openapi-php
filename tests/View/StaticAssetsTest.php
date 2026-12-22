<?php

namespace Tpay\Tests\OpenApi\View;

use PHPUnit\Framework\TestCase;
use Tpay\OpenApi\Forms\PaymentForms;

/**
 * Version of the bundled jQuery and the randomness of the bundled JSEncrypt.
 *
 * @coversNothing
 */
class StaticAssetsTest extends TestCase
{
    const JQUERY_PATH = '/../../src/View/JS/jquery.min.js';

    public function testBundledJqueryIsNotVulnerable()
    {
        $content = (string) file_get_contents(__DIR__.self::JQUERY_PATH);

        self::assertSame(1, preg_match('/^\/\*! jQuery v(\d+\.\d+\.\d+) /', $content, $matches));
        self::assertTrue(
            version_compare($matches[1], '3.5.0', '>='),
            sprintf('Bundled jQuery %s is affected by CVE-2020-11022/CVE-2020-11023', $matches[1])
        );
        // rxhtmlTag of jQuery.htmlPrefilter before 3.5.0
        self::assertFalse(strpos($content, '<(?!area|br|col|embed|hr|img|input|link|meta|param)'));
        // official jquery-3.7.1.min.js (npm "jquery@3.7.1" dist file, SRI sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=)
        self::assertSame(
            'fc9a93dd241f6b045cbff0481cf4e1901becd0e12fb45166a8f17f95823f0b1a',
            hash('sha256', $content)
        );
    }

    /** CL-26-021: the padding of the card data is random from the Web Crypto API only. */
    public function testJsencryptUsesWebCryptoRandomness()
    {
        $content = (string) file_get_contents(__DIR__.'/../../src/View/JS/jsencrypt.min.js');

        self::assertFalse(strpos($content, 'Math.random'));
        self::assertFalse(strpos($content, 'crypto.random('));
        self::assertNotFalse(strpos($content, 'cryptoApi.getRandomValues(bytes)'));
    }

    /** The card form is not sent when the card data could not be encrypted. */
    public function testCardFormIsNotSentWithoutEncryptedCardData()
    {
        $content = (string) file_get_contents(__DIR__.'/../../src/View/JS/cardPayment.js');

        self::assertNotFalse(strpos($content, "if (typeof encrypted !== 'string' || encrypted === '') {"));
        self::assertFalse(strpos($content, '$.isNumeric'));
    }

    public function testCardFormCanSkipBundledJquery()
    {
        $forms = new PaymentForms('en');

        self::assertNotFalse(strpos($forms->getOnSiteCardForm('cnNh', 'pay.php'), 'View/JS/jquery.min.js'));
        self::assertFalse(strpos($forms->getOnSiteCardForm('cnNh', 'pay.php', true, true, [], false), 'View/JS/jquery.min.js'));
    }
}
