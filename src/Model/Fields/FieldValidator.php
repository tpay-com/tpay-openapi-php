<?php

namespace Tpay\OpenApi\Model\Fields;

class FieldValidator implements FieldTypes
{
    /**
     * @param int    $maxLength
     * @param string $value
     *
     * @return bool
     */
    public function isTooLong($maxLength, $value)
    {
        return $this->length($value) > $maxLength;
    }

    /**
     * @param int    $minLength
     * @param string $value
     *
     * @return bool
     */
    public function isTooShort($minLength, $value)
    {
        return $this->length($value) < $minLength;
    }

    /**
     * @param string $value
     * @param string $pattern
     *
     * @return bool
     */
    public function isValidPattern($value, $pattern)
    {
        return 1 === preg_match('/^(?:'.$pattern.')$/Du', $value);
    }

    /**
     * @param string $value
     * @param array  $enum
     *
     * @return bool
     */
    public function isValidEnum($value, $enum)
    {
        if (!is_array($enum)) {
            return true;
        }
        // the whole value must be one of the allowed values (a value with spaces, e.g. "read write", is listed as such)
        if (!is_scalar($value)) {
            return false;
        }

        return in_array((string) $value, array_map('strval', $enum), true);
    }

    /**
     * @param string $fieldType
     * @param mixed  $value
     *
     * @return bool
     */
    public function isValueValidType($fieldType, $value)
    {
        $isValid = true;
        if ($fieldType === static::BOOL) {
            $isValid = is_bool($value);
        }
        if ($fieldType === static::STRING) {
            $isValid = is_string($value);
        }
        if ($fieldType === static::INT) {
            $isValid = is_int($value);
        }
        if ($fieldType === static::NUMBER) {
            $isValid = is_numeric($value);
        }

        return $isValid;
    }

    /**
     * @param mixed $value
     *
     * @return int number of UTF-8 characters, or of bytes when the value is not valid UTF-8
     */
    private function length($value)
    {
        $value = (string) $value;
        $length = preg_match_all('/./su', $value);

        return false === $length ? strlen($value) : $length;
    }
}
