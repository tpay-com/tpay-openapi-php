<?php

namespace Tpay\Tests\OpenApi\Forms;

use PHPUnit\Framework\TestCase;
use Tpay\OpenApi\Forms\PaymentForms;
use Tpay\OpenApi\Locale\Lang;
use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Utilities\Util;

/**
 * Output encoding in src/View/Templates/*.phtml.
 *
 * @covers \Tpay\OpenApi\Forms\PaymentForms
 * @covers \Tpay\OpenApi\Utilities\Util
 */
class PaymentFormsTest extends TestCase
{
    const HTML_PAYLOAD = '"><script>alert(1)</script><x a="';
    const JS_SINGLE_QUOTE_PAYLOAD = "');alert(1);//";
    const JS_DOUBLE_QUOTE_PAYLOAD = '");alert(1);//</script><script>alert(2)</script>';

    /** @var null|string */
    private $libraryPath;

    protected function setUp(): void
    {
        $this->libraryPath = Util::$libraryPath;
    }

    protected function tearDown(): void
    {
        Util::$libraryPath = $this->libraryPath;
    }

    public function testOnSiteCardFormEncodesRsaKeyAndRedirectPathInScript()
    {
        $html = (new PaymentForms('en'))->getOnSiteCardForm(
            self::JS_DOUBLE_QUOTE_PAYLOAD,
            self::JS_SINGLE_QUOTE_PAYLOAD
        );

        self::assertNotSame('', $html);
        self::assertSame(1, substr_count($html, '<script type="text/javascript">'));
        self::assertHtmlNotContains('alert(2)</script>', $html);
        self::assertHtmlNotContains('<script>alert', $html);
        self::assertHtmlNotContains("');alert(1)", $html);
        self::assertHtmlNotContains('");alert(1)', $html);
        self::assertHtmlContains(
            'new CardPayment('.Util::escapeJs(self::JS_SINGLE_QUOTE_PAYLOAD).', '.Util::escapeJs(self::JS_DOUBLE_QUOTE_PAYLOAD).');',
            $html
        );
        self::assertSame(
            [self::JS_SINGLE_QUOTE_PAYLOAD, self::JS_DOUBLE_QUOTE_PAYLOAD],
            $this->extractCardPaymentArguments($html)
        );
    }

    public function testOnSiteCardFormDropsJavascriptRedirectUrl()
    {
        $html = (new PaymentForms('en'))->getOnSiteCardForm('cnNh', " jAvA\tScRiPt:alert(document.cookie)", true, true, [
            ['cardId' => '1', 'shortCode' => '1234', 'vendor' => 'visa'],
        ]);

        self::assertHtmlNotContains('alert(document.cookie)', $html);
        self::assertHtmlContains('new CardPayment("", "cnNh");', $html);
        self::assertHtmlContains('action=""', $html);
    }

    public function testSavedCardFormEncodesStoredCardData()
    {
        $html = (new PaymentForms('en'))->getOnSiteCardForm('cnNh', 'pay.php', true, true, [
            ['cardId' => self::HTML_PAYLOAD, 'shortCode' => '<img src=x onerror=alert(1)>', 'vendor' => 'visa" onmouseover="alert(1)'],
        ]);

        self::assertHtmlNotContains('<script>alert', $html);
        self::assertHtmlNotContains('<img src=x', $html);
        self::assertHtmlNotContains('" onmouseover="', $html);
        self::assertHtmlContains('&lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertHtmlContains('class="tpay-visa&quot; onmouseover=&quot;alert(1)-icon"', $html);
        self::assertHtmlContains('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;&lt;x a=&quot;"', $html);
    }

    public function testBankSelectionFormEncodesGroupsAndUrls()
    {
        $groups = [[
            'id' => "1');alert(1);//\"><script>alert(2)</script>",
            'name' => self::HTML_PAYLOAD,
            'img' => 'javascript:alert(3)',
        ]];
        $forms = new PaymentForms('en');

        foreach ([false, true] as $smallList) {
            $html = $forms->getBankSelectionForm($groups, $smallList, true, 'javascript:alert(4)');

            self::assertHtmlNotContains('<script>alert', $html);
            self::assertHtmlNotContains('javascript:', $html);
            self::assertHtmlNotContains("changeBank('1')", $html);
            self::assertHtmlContains('action=""', $html);
        }

        $html = $forms->getBankSelectionForm([['id' => "1');alert(1);//", 'name' => 'Bank', 'img' => 'https://example.com/b.png']]);
        self::assertHtmlContains('onclick="changeBank(&quot;1\\u0027);alert(1);\\/\\/&quot;)"', $html);
        self::assertHtmlContains('src="https://example.com/b.png"', $html);
    }

    public function testBlikFormEncodesActionUrl()
    {
        $html = (new PaymentForms('en'))->getBlikCodeForm('blik.php?a=1&b="><script>alert(1)</script>');

        self::assertHtmlNotContains('<script>alert', $html);
        self::assertHtmlContains('action="blik.php?a=1&amp;b=&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html);
    }

    public function testStaticFilesUrlIsEncoded()
    {
        Util::$libraryPath = '"><script>alert(1)</script>/';
        $html = (new PaymentForms('en'))->getOnSiteCardForm('cnNh', 'pay.php', true, true, [
            ['cardId' => '1', 'shortCode' => '1234', 'vendor' => 'visa'],
        ]);
        self::assertHtmlNotContains('<script>alert', $html);

        Util::$libraryPath = 'javascript:alert(1)//';
        $html = (new PaymentForms('en'))->getBlikCodeForm('blik.php');
        self::assertHtmlNotContains('javascript:', $html);
    }

    /** The language and the paths passed to the constructor apply to that object only. */
    public function testConfigurationIsPerInstance()
    {
        $language = Lang::$currentLanguage;
        Util::$libraryPath = '/global/';

        $polish = new PaymentForms('pl', '/assets/tpay/');
        $english = new PaymentForms('en');

        self::assertSame($language, Lang::$currentLanguage);
        self::assertNotFalse(strpos($polish->getBlikCodeForm('/pay'), 'href="/assets/tpay/View/Styles/style.css"'));
        self::assertNotFalse(strpos($polish->getBlikCodeForm('/pay'), Util::escapeHtml('Zapłać z Tpay')));
        self::assertNotFalse(strpos($english->getBlikCodeForm('/pay'), 'href="/global/View/Styles/style.css"'));
        self::assertNotFalse(strpos($english->getBlikCodeForm('/pay'), 'Pay with Tpay'));
        self::assertSame($language, Lang::$currentLanguage);
    }

    /** NEW-Q-04: a translation with quotes stays inside its HTML attribute. */
    public function testTranslationsAreEncodedInAttributes()
    {
        $html = (new PaymentForms('pl'))->getBlikCodeForm('/pay');

        self::assertHtmlContains('title="Wpisz 6 cyfrowy kod i naciśnij &quot;Kupuję i płacę&quot; aby powiązać transakcję blik."', $html);
    }

    /** Q-07: the simple bank list has no submit button, so the regulations script must not use it. */
    public function testSimpleBankSelectionFormDoesNotUseTheMissingSubmitButton()
    {
        $html = (new PaymentForms('en'))->getBankSelectionForm([], false, true, '/pay', true);

        self::assertHtmlNotContains('id="tpay-payment-submit"', $html);
        self::assertHtmlContains('if (submit_form_input !== null) {', $html);
    }

    public function testLinksOpenedInANewWindowHaveNoOpener()
    {
        $forms = new PaymentForms('en');

        foreach ([$forms->getBlikCodeForm('/pay'), $forms->getBankSelectionForm([], false, true, '/pay')] as $html) {
            self::assertSame(substr_count($html, 'target="_blank"'), substr_count($html, 'target="_blank" rel="noopener noreferrer"'));
            self::assertNotFalse(strpos($html, 'target="_blank"'));
        }
    }

    public function testTemplateNameOutsideTheTemplateDirectoryIsRejected()
    {
        $this->expectException(TpayException::class);
        $this->expectExceptionMessage('Invalid template file name');

        Util::parseTemplate('../Templates/gate');
    }

    public function testSavedCardIdIsTakenFromIdWithoutCardId()
    {
        $html = (new PaymentForms('en'))->getOnSiteCardForm('cnNh', 'pay.php', true, true, [
            ['id' => 'a1b2', 'shortCode' => '1234', 'vendor' => 'visa'],
        ]);

        self::assertHtmlContains('value="a1b2"', $html);
    }

    public function testUnsupportedLanguageIsRejected()
    {
        $this->expectException(TpayException::class);

        new PaymentForms('xx');
    }

    public function testUnknownTranslationKeyGivesTheKey()
    {
        self::assertSame('no_such_key', Lang::get('no_such_key'));
    }

    public function testFormsCanBeRenderedMoreThanOncePerRequest()
    {
        $forms = new PaymentForms('en');

        $first = $forms->getOnSiteCardForm('cnNh', 'pay.php');
        $second = $forms->getOnSiteCardForm('cnNh', 'pay.php');

        self::assertHtmlContains('new CardPayment("pay.php", "cnNh");', $first);
        self::assertSame($first, $second);
        self::assertSame($forms->getBlikCodeForm('a.php'), $forms->getBlikCodeForm('a.php'));
    }

    /** Lint of the templates: every PHP `echo` must go through an encoder. */
    public function testTemplatesDoNotEchoRawValues()
    {
        $allowedRawEchoes = [
            '$data[\'new_card_form\']',
            '$tpayStaticFilesUrl',
        ];
        $files = glob(__DIR__.'/../../src/View/Templates/*.phtml');
        self::assertCount(4, $files);

        foreach ($files as $file) {
            $tokens = token_get_all((string) file_get_contents($file));
            foreach ($tokens as $index => $token) {
                if (!is_array($token) || T_ECHO !== $token[0]) {
                    continue;
                }
                // split the echoed expression on top-level concatenation operators
                $parts = [''];
                $depth = 0;
                for ($i = $index + 1; isset($tokens[$i]); $i++) {
                    $current = $tokens[$i];
                    if (';' === $current || (is_array($current) && T_CLOSE_TAG === $current[0])) {
                        break;
                    }
                    if (is_array($current) && in_array($current[0], [T_WHITESPACE, T_COMMENT], true)) {
                        continue;
                    }
                    if ('(' === $current) {
                        $depth++;
                    } elseif (')' === $current) {
                        $depth--;
                    } elseif ('.' === $current && 0 === $depth) {
                        $parts[] = '';

                        continue;
                    }
                    $parts[count($parts) - 1] .= is_array($current) ? $current[1] : $current;
                }
                foreach ($parts as $part) {
                    $isLiteral = 1 === preg_match("/^'[^']*'$/", $part);
                    $isEncoded = 0 === strpos($part, 'Util::escape');
                    self::assertTrue(
                        $isLiteral || $isEncoded || in_array($part, $allowedRawEchoes, true),
                        sprintf('Raw echo in %s: %s', basename($file), $part)
                    );
                }
            }
        }
    }

    /**
     * @param string $needle
     * @param string $haystack
     * @param mixed  $message
     */
    public static function assertHtmlContains($needle, $haystack, $message = '')
    {
        self::assertTrue(false !== strpos($haystack, $needle), $message ?: sprintf('Failed asserting that HTML contains "%s".', $needle));
    }

    /**
     * @param string $needle
     * @param string $haystack
     * @param mixed  $message
     */
    public static function assertHtmlNotContains($needle, $haystack, $message = '')
    {
        self::assertFalse(false !== strpos($haystack, $needle), $message ?: sprintf('Failed asserting that HTML does not contain "%s".', $needle));
    }

    /**
     * @param string $html
     *
     * @return array
     */
    private function extractCardPaymentArguments($html)
    {
        self::assertSame(1, preg_match('/new CardPayment\((.*)\);\s*\}\);/', $html, $matches));

        return json_decode('['.$matches[1].']', true);
    }
}
