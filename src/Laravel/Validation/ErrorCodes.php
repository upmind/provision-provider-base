<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Laravel\Validation;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationRuleParser;
use Illuminate\Validation\Validator;
use Upmind\ProvisionBase\Provider\DataSet\Validator as DataSetValidator;

/**
 * The error codes of failed validation rules.
 *
 * A code is the canonical rule name, or `rule.variant` for a size rule, e.g.
 * `min.string`. The package upmind/provision-validation-conformance defines
 * the codes.
 */
final class ErrorCodes
{
    /**
     * The rules whose code has a variant.
     */
    public const SIZE_RULES = ['between', 'gt', 'gte', 'lt', 'lte', 'max', 'min', 'size'];

    public const VARIANT_NUMERIC = 'numeric';
    public const VARIANT_ARRAY = 'array';
    public const VARIANT_STRING = 'string';

    /**
     * The rules which give a field the numeric variant.
     */
    private const NUMERIC_RULES = ['numeric', 'integer', 'decimal'];

    /**
     * The rules which give a field the numeric variant when its value is
     * numeric.
     */
    private const COMPARISON_RULES = ['gt', 'gte', 'lt', 'lte'];

    /**
     * The rules which give a field the array variant.
     */
    private const ARRAY_RULES = ['array', 'list'];

    /**
     * Get the error codes of each field that failed. Call this after the
     * validator has run.
     *
     * @return array<string,string[]>
     */
    public static function fromValidator(Validator $validator): array
    {
        if ($validator instanceof DataSetValidator) {
            return $validator->errorCodes();
        }

        return self::fromFailedRules($validator->failed(), $validator->getRules(), $validator->getData());
    }

    /**
     * Get the error codes of the failed rules of a validator. A field has
     * each code once.
     *
     * @param array<string,array<string,mixed>> $failedRules Result of Validator::failed()
     * @param array<string,array<int,mixed>> $rules Result of Validator::getRules()
     * @param array<string,mixed> $data Result of Validator::getData()
     *
     * @return array<string,string[]>
     */
    public static function fromFailedRules(array $failedRules, array $rules, array $data): array
    {
        $codes = [];

        foreach ($failedRules as $field => $failed) {
            $value = Arr::get($data, $field);

            foreach (array_keys($failed) as $rule) {
                $codes[$field][] = self::code((string)$rule, $rules[$field] ?? [], $value);
            }

            $codes[$field] = array_values(array_unique($codes[$field]));
        }

        return $codes;
    }

    /**
     * Get the error code of a failed rule.
     *
     * @param string $rule Name of the failed rule
     * @param array<int,mixed> $fieldRules All rules of the field. They give the variant of a size rule
     * @param mixed $value Value of the field
     */
    public static function code(string $rule, array $fieldRules, $value = null): string
    {
        $rule = Str::snake($rule);

        if (!in_array($rule, self::SIZE_RULES, true)) {
            return $rule;
        }

        return $rule . '.' . self::variant($fieldRules, $value);
    }

    /**
     * Get every error code that a rule can have.
     *
     * @return string[]
     */
    public static function ofRule(string $rule): array
    {
        $rule = SupportedRules::name($rule);

        if (!in_array($rule, self::SIZE_RULES, true)) {
            return [$rule];
        }

        return [
            $rule . '.' . self::VARIANT_ARRAY,
            $rule . '.' . self::VARIANT_NUMERIC,
            $rule . '.' . self::VARIANT_STRING,
        ];
    }

    /**
     * Get the size rule variant of a field. The rules of the field give the
     * variant. The value gives it only for a comparison rule: the Laravel
     * validator compares a numeric value as a number.
     *
     * @param array<int,mixed> $fieldRules
     * @param mixed $value
     */
    private static function variant(array $fieldRules, $value): string
    {
        $names = [];

        foreach ($fieldRules as $fieldRule) {
            [$name] = ValidationRuleParser::parse($fieldRule);

            if (is_string($name)) {
                $names[] = Str::snake($name);
            }
        }

        if (array_intersect(self::NUMERIC_RULES, $names) !== []) {
            return self::VARIANT_NUMERIC;
        }

        if (is_numeric($value) && array_intersect(self::COMPARISON_RULES, $names) !== []) {
            return self::VARIANT_NUMERIC;
        }

        if (array_intersect(self::ARRAY_RULES, $names) !== []) {
            return self::VARIANT_ARRAY;
        }

        return self::VARIANT_STRING;
    }
}
