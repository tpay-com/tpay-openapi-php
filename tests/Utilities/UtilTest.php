<?php

namespace Tpay\Tests\OpenApi\Utilities;

use PHPUnit\Framework\TestCase;
use Tpay\OpenApi\Forms\PaymentForms;
use Tpay\OpenApi\Utilities\Util;

class UtilTest extends TestCase
{
    public function testRendersEachFormWithoutDisturbingTheCallerBuffer()
    {
        $forms = new PaymentForms();
        $level = ob_get_level();
        ob_start();

        try {
            echo 'outer buffer';
            $first = $forms->getBlikCodeForm('/first');
            $second = $forms->getBlikCodeForm('/second');

            $this->assertNotFalse(strpos($first, 'action="/first"'));
            $this->assertNotFalse(strpos($second, 'action="/second"'));
            $this->assertSame($level + 1, ob_get_level());
            $this->assertSame('outer buffer', ob_get_contents());
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    public function testMissingTemplateDoesNotOpenABuffer()
    {
        $level = ob_get_level();
        try {
            $this->assertSame('', Util::parseTemplate('missing-template'));
            $this->assertSame($level, ob_get_level());
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }
}
