<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

/**
 * Converts the values of a data set: nested data to data sets, a value to the
 * declared type of its property, and an array item to the type of its rule.
 *
 * The validation rules accept more than one form of a value, e.g., `boolean`
 * accepts `true`, `1` and `"1"`. A data set validates the value as sent, then
 * gives the converted value.
 */
final class Coercion
{
    private const TRUE = [true, 1, '1'];

    private const FALSE = [false, 0, '0'];

    /**
     * Convert the given value to the given type. A value that has no
     * conversion stays as it is.
     *
     * An empty string becomes null if the type is nullable and is not `string`:
     * the validator does not apply the rules of an optional field to an empty
     * string.
     *
     * @param mixed $value Value as sent
     * @param string|null $type Name of the declared type, or null for no type, `mixed` or a union
     * @param bool $nullable True if the declared type accepts null
     *
     * @return mixed
     */
    public static function coerce($value, ?string $type, bool $nullable = false)
    {
        if ($value === '' && $nullable && $type !== null && $type !== 'string') {
            return null;
        }

        switch ($type) {
            case 'bool':
                if (in_array($value, self::TRUE, true)) {
                    return true;
                }

                return in_array($value, self::FALSE, true) ? false : $value;
            case 'int':
                // The `integer` rule accepts each value that this filter accepts.
                $int = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

                return $int === false ? $value : $int;
            case 'float':
                return is_int($value) || (is_string($value) && is_numeric($value))
                    ? (float) $value
                    : $value;
            default:
                return $value;
        }
    }

    /**
     * Convert the given value to the type of the given field, and each item
     * of an array to the item type of the field.
     *
     * @param mixed $value Value as sent
     *
     * @return mixed
     */
    public static function field($value, SchemaField $field)
    {
        $value = $field->union === []
            ? self::coerce($value, $field->type, $field->nullable)
            : self::union($value, $field->union, $field->nullable);

        if ($field->itemType === null || !is_array($value)) {
            return $value;
        }

        $nullable = in_array('nullable', SchemaField::namesOf($field->each ?? []), true);

        return array_map(
            static fn ($item) => self::coerce($item, $field->itemType, $nullable),
            $value
        );
    }

    /**
     * Convert the given value to one type of the given union. A value of one
     * of the types stays as it is. Any other value converts to the first of
     * `int`, `float` and `bool` in the union that has a conversion for it.
     *
     * @param mixed $value Value as sent
     * @param string[] $types Names of the types of the union, without `null`
     * @param bool $nullable True if the union accepts null
     *
     * @return mixed
     */
    public static function union($value, array $types, bool $nullable = false)
    {
        if ($value === '' && $nullable && !in_array('string', $types, true)) {
            return null;
        }

        if ($value === null || in_array(self::typeOf($value), $types, true)) {
            return $value;
        }

        foreach (array_intersect(['int', 'float', 'bool'], $types) as $type) {
            $converted = self::coerce($value, $type);

            if (self::typeOf($converted) === $type) {
                return $converted;
            }
        }

        return $value;
    }

    /**
     * Get the name of the type of the given value, as a declaration writes it.
     *
     * @param mixed $value
     */
    private static function typeOf($value): string
    {
        return ['boolean' => 'bool', 'integer' => 'int', 'double' => 'float'][gettype($value)] ?? gettype($value);
    }

    /**
     * Convert the value of each declared property to its type.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    public static function declared(array $values, Schema $schema): array
    {
        foreach ($schema->fields as $field) {
            if (array_key_exists($field->name, $values)) {
                $values[$field->name] = self::field($values[$field->name], $field);
            }
        }

        return $values;
    }

    /**
     * Replace nested data with data sets, according to the given rules.
     *
     * @param array<string, mixed> $values
     * @param (callable(mixed, class-string<DataSet>): DataSet)|null $make Makes one nested data set.
     *                                                                     The default is `toDataSet()`
     *
     * @return array<string, mixed>
     */
    public static function nest(array $values, Rules $rules, ?callable $make = null): array
    {
        $make ??= self::toDataSet(...);

        foreach ($rules->raw() as $field => $fieldRules) {
            foreach (RuleParser::explodeRules($fieldRules) as $rule) {
                if (!RuleParser::isDataSet($rule)) {
                    continue;
                }

                if (is_array($data = data_get($values, $field))) {
                    if (RuleParser::fieldIsArray($field)) {
                        $field = RuleParser::unArrayField($field);
                        $data = array_map(static fn ($item) => $make($item, $rule), $data);
                    } else {
                        $data = $make($data, $rule);
                    }

                    data_set($values, $field, $data);
                }

                continue 2;
            }
        }

        return $values;
    }

    /**
     * Convert one value to a data set, or to a list of data sets, if the rules
     * of the given key name a data set. An empty value stays as it is.
     *
     * @param string $key Value key
     * @param mixed $value Value data
     * @param (callable(mixed, class-string<DataSet>): DataSet)|null $make Makes one nested data set.
     *                                                                     The default is `toDataSet()`
     *
     * @return mixed
     */
    public static function nestValue(string $key, $value, Rules $rules, ?callable $make = null)
    {
        $make ??= self::toDataSet(...);

        foreach ([$key, sprintf('%s.*', $key)] as $ruleKey) {
            foreach (RuleParser::explodeRules($rules->raw($ruleKey)) as $rule) {
                if (RuleParser::isDataSet($rule) && is_array($value) && !empty($value)) {
                    if (RuleParser::fieldIsArray($ruleKey)) {
                        return array_map(static fn ($item) => $make($item, $rule), $value);
                    }

                    return $make($value, $rule);
                }
            }
        }

        return $value;
    }

    /**
     * Make a nested data set of the given class. The parent data set validates
     * it, so its own auto-validation is off.
     *
     * @param mixed[]|DataSet $data Raw data
     * @param class-string<DataSet> $class
     */
    public static function toDataSet($data, string $class): DataSet
    {
        $dataSet = $class::create($data);
        $dataSet->autoValidation(false);

        return $dataSet;
    }
}
