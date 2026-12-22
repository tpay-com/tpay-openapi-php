<?php

namespace Tpay\Tests\OpenApi\Model\Fields;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tpay\OpenApi\Model\Fields\Field;
use Tpay\OpenApi\Model\Fields\Notification\Tokenization\CardBrand;
use Tpay\OpenApi\Model\Fields\Transaction\Amount;
use Tpay\OpenApi\Model\Fields\Transaction\Lang;

class FieldTest extends TestCase
{
    /**
     * @dataProvider validValueProvider
     *
     * @param mixed $property
     * @param mixed $propertyValue
     * @param mixed $valueToSet
     */
    public function testSetValueValid($property, $propertyValue, $valueToSet)
    {
        $field = new Field();

        if ($property) {
            $this->setFieldProperty($field, $property, $propertyValue);
        }
        $field->setValue($valueToSet);
        $this->assertSame($valueToSet, $field->getValue());
    }

    /** @dataProvider cardBrandProvider */
    public function testTokenizationCardBrandAcceptsSupportedBrands(string $brand)
    {
        $field = new CardBrand();
        $field->setValue($brand);

        self::assertSame($brand, $field->getValue());
    }

    public function cardBrandProvider()
    {
        return [['Mastercard'], ['Visa'], ['Maestro']];
    }

    /**
     * @dataProvider invalidValueProvider
     *
     * @param mixed $property
     * @param mixed $propertyValue
     * @param mixed $valueToSet
     * @param mixed $expectedMessage
     */
    public function testSetValueInvalid($property, $propertyValue, $valueToSet, $expectedMessage)
    {
        $field = new Field();

        if ($property) {
            $this->setFieldProperty($field, $property, $propertyValue);
        }
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $field->setValue($valueToSet);
    }

    public function testValidValueIsAcceptedAfterRejectedOne()
    {
        $field = new Amount();
        try {
            $field->setValue('abc');
            self::fail('InvalidArgumentException expected');
        } catch (InvalidArgumentException $exception) {
        }

        self::assertSame(10.5, $field->setValue(10.5)->getValue());
    }

    public function testNullSkipsRangeAndLengthChecks()
    {
        self::assertNull((new Amount())->setValue(null)->getValue());
        self::assertNull((new Lang())->setValue(null)->getValue());
    }

    public function testLengthIsCountedInCharacters()
    {
        $field = new Field();
        $this->setFieldProperty($field, 'minLength', 3);
        $this->setFieldProperty($field, 'maxLength', 4);

        self::assertSame('żółw', $field->setValue('żółw')->getValue());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is too short. Min required 3');
        $field->setValue('żó');
    }

    public function validValueProvider()
    {
        return [
            'No conditions' => [
                'property' => null,
                'propertyValue' => null,
                'value' => 123,
            ],
            'Max length' => [
                'property' => 'maxLength',
                'propertyValue' => 10,
                'value' => 'test123',
            ],
            'Min length' => [
                'property' => 'minLength',
                'propertyValue' => 3,
                'value' => 'test123',
            ],
            'Min value' => [
                'property' => 'minimum',
                'propertyValue' => 5,
                'value' => 6,
            ],
            'Max value' => [
                'property' => 'maximum',
                'propertyValue' => 12,
                'value' => 10,
            ],
            'Enum value' => [
                'property' => 'enum',
                'propertyValue' => ['one', 'two'],
                'value' => 'one',
            ],
            'Type' => [
                'property' => 'type',
                'propertyValue' => 'integer',
                'value' => 10,
            ],
            'Ipv4' => [
                'property' => 'pattern',
                'propertyValue' => '^([0-9]{1,3}\.){3}[0-9]{1,3}$',
                'value' => '127.0.0.1',
            ],
            'Integer enum value' => [
                'property' => 'enum',
                'propertyValue' => [1, 2, 3],
                'value' => 2,
            ],
            'Enum value with a space' => [
                'property' => 'enum',
                'propertyValue' => ['read', 'write', 'read write'],
                'value' => 'read write',
            ],
            'Zero maximum' => [
                'property' => 'maximum',
                'propertyValue' => 0,
                'value' => 0,
            ],
            'Pattern without anchors' => [
                'property' => 'pattern',
                'propertyValue' => '\d{4}-\d{2}-\d{2}',
                'value' => '2030-01-31',
            ],
        ];
    }

    public function invalidValueProvider()
    {
        return [
            'Over max length' => [
                'property' => 'maxLength',
                'propertyValue' => 10,
                'value' => 'test123test123',
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field is too long. Max allowed 10',
            ],
            'Under min length' => [
                'property' => 'minLength',
                'propertyValue' => 3,
                'value' => 'te',
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field is too short. Min required 3',
            ],
            'Under minimum value' => [
                'property' => 'minimum',
                'propertyValue' => 5,
                'value' => 3,
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field is too low. Min required 5',
            ],
            'Over max value' => [
                'property' => 'maximum',
                'propertyValue' => 5,
                'value' => 10,
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field exceeds the limit. Max allowed 5',
            ],
            'Wrong enum value' => [
                'property' => 'enum',
                'propertyValue' => ['one', 'two'],
                'value' => 'three',
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field is invalid. Should be one of one, two',
            ],
            // the whole value is compared, it is not split on spaces
            'Space separated enum values' => [
                'property' => 'enum',
                'propertyValue' => ['read', 'write'],
                'value' => 'read write',
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field is invalid. Should be one of read, write',
            ],
            'Repeated enum value' => [
                'property' => 'enum',
                'propertyValue' => ['Mastercard', 'Visa'],
                'value' => 'Visa Visa',
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field is invalid. Should be one of Mastercard, Visa',
            ],
            'Over zero maximum' => [
                'property' => 'maximum',
                'propertyValue' => 0,
                'value' => 1,
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field exceeds the limit. Max allowed 0',
            ],
            'Wrong type' => [
                'property' => 'type',
                'propertyValue' => 'integer',
                'value' => '',
                'expectedMessage' => 'Value type of field Tpay\OpenApi\Model\Fields\Field is invalid. Should be integer type',
            ],
            'Enum value with a numeric prefix' => [
                'property' => 'enum',
                'propertyValue' => [1, 2, 3],
                'value' => '1abc',
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field is invalid. Should be one of 1, 2, 3',
            ],
            'Trailing new line' => [
                'property' => 'pattern',
                'propertyValue' => '^[0-9]{11}$',
                'value' => "12345678901\n",
                'expectedMessage' => 'Should match ^[0-9]{11}$ pattern',
            ],
            'Text around a pattern without anchors' => [
                'property' => 'pattern',
                'propertyValue' => '\d{4}-\d{2}-\d{2}',
                'value' => 'x2030-01-31y',
                'expectedMessage' => 'Should match \d{4}-\d{2}-\d{2} pattern',
            ],
            'Ipv6' => [
                'property' => 'pattern',
                'propertyValue' => '^([0-9]{1,3}\.){3}[0-9]{1,3}$',
                'value' => '::1',
                'expectedMessage' => 'Value of field Tpay\OpenApi\Model\Fields\Field is invalid. Should match ^([0-9]{1,3}\.){3}[0-9]{1,3}$ pattern',
            ],
        ];
    }

    protected function setFieldProperty($object, $property, $value)
    {
        $ref = new ReflectionClass($object);
        $prop = $ref->getProperty($property);
        if (PHP_VERSION_ID < 80100) {
            $prop->setAccessible(true); // no effect (and deprecated in 8.5) since PHP 8.1
        }
        $prop->setValue($object, $value);
    }
}
