<?php

namespace Tpay\Tests\OpenApi\Utilities;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tpay\OpenApi\Utilities\SensitiveDataMasker;

/**
 * @covers \Tpay\OpenApi\Utilities\SensitiveDataMasker
 */
class SensitiveDataMaskerTest extends TestCase
{
    public function testMasksCredentials()
    {
        $masked = SensitiveDataMasker::maskData([
            'client_id' => '12345-abc',
            'client_secret' => 'super-secret',
            'scope' => 'read',
            'access_token' => 'token-value',
        ]);

        self::assertSame('12345-abc', $masked['client_id']);
        self::assertSame('read', $masked['scope']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['client_secret']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['access_token']);
    }

    public function testMasksPaymentAndPayerDataRecursively()
    {
        $masked = SensitiveDataMasker::maskData([
            'amount' => 10.5,
            'description' => 'Order 1',
            'payer' => ['email' => 'jan@example.com', 'name' => 'Jan Kowalski'],
            'pay' => [
                'groupId' => 150,
                'blikPaymentData' => ['blikToken' => '777123'],
                'cardPaymentData' => ['card' => 'encrypted-card-data'],
            ],
            'transactions' => [['payer' => ['email' => 'a@example.com']]],
        ]);

        self::assertSame(10.5, $masked['amount']);
        self::assertSame('Order 1', $masked['description']);
        self::assertSame(150, $masked['pay']['groupId']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['payer']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['pay']['blikPaymentData']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['pay']['cardPaymentData']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['transactions'][0]['payer']);

        $encoded = json_encode($masked);
        self::assertFalse(strpos($encoded, '777123'));
        self::assertFalse(strpos($encoded, 'jan@example.com'));
        self::assertFalse(strpos($encoded, 'Kowalski'));
    }

    public function testKeepsNonArrayValues()
    {
        self::assertNull(SensitiveDataMasker::maskData(null));
        self::assertSame('text', SensitiveDataMasker::maskData('text'));
    }

    public function testMasksAuthorizationHeader()
    {
        $masked = SensitiveDataMasker::maskHeaders([
            'Authorization' => 'Bearer abc.def-ghi',
            'Content-Type' => 'application/json',
            'x-api-key' => 'key-value',
        ]);

        self::assertSame(['Authorization' => 'Bearer ***', 'Content-Type' => 'application/json', 'x-api-key' => '***'], $masked);
    }

    /** Free text is a URL or an exception message of the HTTP client; structured data goes through maskData(). */
    public function testMasksFreeText()
    {
        $text = 'cURL error 7 for https://api.tpay.com/x?client_secret=xyz&x=1 Authorization: Bearer abc123';

        $masked = SensitiveDataMasker::maskString($text);

        self::assertFalse(strpos($masked, 'abc123'));
        self::assertFalse(strpos($masked, 'xyz'));
        self::assertNotFalse(strpos($masked, 'x=1'));
        self::assertNotFalse(strpos($masked, 'Bearer ***'));
    }

    /** Nested query parameters, plain and percent-encoded, are masked by any sensitive part of their name. */
    public function testMasksNestedQueryParameters()
    {
        $text = 'https://api.tpay.com/x?payer%5Bemail%5D=jan%40example.com&payer[name]=Jan&data.card=4111&amount=10&account%5Bnumber%5D=PL61';

        $masked = SensitiveDataMasker::maskString($text);

        self::assertFalse(strpos($masked, 'jan%40example.com'), $masked);
        self::assertFalse(strpos($masked, '=Jan'), $masked);
        self::assertFalse(strpos($masked, '4111'), $masked);
        self::assertFalse(strpos($masked, 'PL61'), $masked);
        self::assertNotFalse(strpos($masked, 'payer%5Bemail%5D=***'), $masked);
        self::assertNotFalse(strpos($masked, 'amount=10'), $masked);
    }

    public function testMasksAccountAndReceiver()
    {
        $masked = SensitiveDataMasker::maskData([
            'account' => ['number' => 'PL61109010140000071219812874', 'name' => 'Jan Kowalski'],
            'receiver' => ['name' => 'Jan Kowalski', 'accountNumber' => 'PL61109010140000071219812874'],
            'amount' => 10,
        ]);

        self::assertSame(['account' => '***', 'receiver' => '***', 'amount' => 10], $masked);
    }

    /** Payment instruments, BLIK aliases and the POS confirmation code are masked. */
    public function testMasksRecurringBlikAndAccountSecrets()
    {
        $masked = SensitiveDataMasker::maskData([
            'paymentInstrument' => ['paymentType' => 'card_token', 'value' => 'tok_secret'],
            'blik' => ['alias' => ['value' => 'alias_secret', 'type' => 'UID']],
            'aliases' => [['value' => 'alias_secret2']],
            'pointOfSale' => ['settings' => ['confirmationCode' => 'md5_secret']],
            'regon' => '123456785',
            'krs' => '0000123456',
            'contactPerson' => [['name' => 'Jan', 'surname' => 'Kowalski']],
            'amount' => 10,
        ]);

        self::assertSame(SensitiveDataMasker::MASK, $masked['paymentInstrument']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['blik']['alias']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['aliases']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['pointOfSale']['settings']['confirmationCode']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['regon']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['krs']);
        self::assertSame(SensitiveDataMasker::MASK, $masked['contactPerson']);
        self::assertSame(10, $masked['amount']);

        $encoded = (string) json_encode($masked);
        foreach (['tok_secret', 'alias_secret', 'md5_secret', '123456785', 'Kowalski'] as $secret) {
            self::assertFalse(strpos($encoded, $secret), $secret);
        }
    }

    public function testMasksBlikAliasInUrl()
    {
        $masked = SensitiveDataMasker::maskString('https://api.tpay.com/blik/alias/alias_secret?aliasType=UID');

        self::assertSame('https://api.tpay.com/blik/alias/***?aliasType=UID', $masked);
        self::assertSame('/blik/alias/***', SensitiveDataMasker::maskString('/blik/alias/user%20alias'));
    }

    /** A long text (e.g. a long query string) is masked without a PCRE failure. */
    public function testMasksLongTextWithoutPcreFailure()
    {
        $text = 'https://api.tpay.com/reports?filter='.str_repeat('QUJD', 400000).'&token=tok_secret&status=ok';

        $masked = SensitiveDataMasker::maskString($text);

        self::assertIsStringCompat($masked);
        self::assertFalse(strpos($masked, 'tok_secret'));
        self::assertNotFalse(strpos($masked, 'status=ok'));
    }

    /** When PCRE fails, the text is never returned unmasked. */
    public function testFailsClosedWhenRegularExpressionFails()
    {
        $previous = ini_get('pcre.backtrack_limit');
        $previousJit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        try {
            $masked = SensitiveDataMasker::maskString('https://api.tpay.com/x?card_token=tok_secret&a='.str_repeat('x', 1000));
        } finally {
            ini_set('pcre.backtrack_limit', (string) $previous);
            ini_set('pcre.jit', (string) $previousJit);
        }

        self::assertIsStringCompat($masked);
        self::assertNotSame('', $masked);
        self::assertFalse(strpos($masked, 'tok_secret'));
    }

    public function testExceptionIsNotConverted()
    {
        $exception = new RuntimeException('failure');

        self::assertSame(['exception' => $exception], SensitiveDataMasker::maskData(['exception' => $exception]));
    }

    /** @param mixed $value */
    public static function assertIsStringCompat($value)
    {
        self::assertTrue(is_string($value));
    }
}
