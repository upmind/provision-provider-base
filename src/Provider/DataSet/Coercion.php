<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

/**
 * Converts a value to the declared type of a data set property.
 *
 * The validation rules accept more than one form of a value, e.g., `boolean`
 * accepts `true`, `1` and `"1"`. A data set validates the value as sent, then
 * gives the converted value.
 */
final class Coercion
{
    private const TRUE = [true, 1, '1', 'yes', 'on', 'true'];

    private const FALSE = [false, 0, '0', 'no', 'off', 'false'];

    /**
     * Convert the given value to the given type. A value that has no
     * conversion stays as it is.
     *
     * @param mixed $value Value as sent
     * @param string|null $type `bool`, `int` or `float`. No other type converts
     *
     * @return mixed
     */
    public static function coerce($value, ?string $type)
    {
        switch ($type) {
            case 'bool':
                if (in_array($value, self::TRUE, true)) {
                    return true;
                }

                return in_array($value, self::FALSE, true) ? false : $value;
            case 'int':
                return is_string($value) && filter_var($value, FILTER_VALIDATE_INT) !== false
                    ? (int) $value
                    : $value;
            case 'float':
                return is_int($value) || (is_string($value) && is_numeric($value))
                    ? (float) $value
                    : $value;
            default:
                return $value;
        }
    }
}
