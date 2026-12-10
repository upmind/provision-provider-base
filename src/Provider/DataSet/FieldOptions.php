<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use Attribute;
use Upmind\ProvisionBase\Registry\Metadata\Label;

/**
 * The values that a data set property accepts, with a label for each value.
 * On an array property, the values that each item accepts.
 *
 * Give each value as it is, e.g., `#[FieldOptions('ssh', 'ftp')]`, or as an
 * `Option` with a label, e.g., `#[FieldOptions(new Option('4wd', '4-Wheel Drive'))]`.
 * The data set adds the `in` rule.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class FieldOptions
{
    /**
     * @var list<array{value: string, label: string}>
     */
    public readonly array $options;

    /**
     * @param Option|int|string ...$options A value has the default label
     */
    public function __construct(Option|int|string ...$options)
    {
        $list = [];
        foreach ($options as $option) {
            $value = (string) ($option instanceof Option ? $option->value : $option);
            $label = $option instanceof Option ? $option->label : null;

            $list[] = ['value' => $value, 'label' => $label ?? Label::fromOptionValue($value)];
        }

        $this->options = $list;
    }

    /**
     * Get the `in` rule of the options.
     */
    public function rule(): string
    {
        return 'in:' . implode(',', array_map(self::quote(...), array_column($this->options, 'value')));
    }

    /**
     * Get the options of the first `in` rule of the given rules, with default
     * labels.
     *
     * @param array<mixed> $rules Validation rules of one field
     *
     * @return list<array{value: string, label: string}>|null
     */
    public static function fromRules(array $rules): ?array
    {
        foreach ($rules as $rule) {
            if (is_string($rule) && str_starts_with($rule, 'in:')) {
                return self::withDefaultLabels(str_getcsv(substr($rule, 3), ',', '"', '\\'));
            }
        }

        return null;
    }

    /**
     * @param array<int|string|null> $values
     *
     * @return list<array{value: string, label: string}>
     */
    private static function withDefaultLabels(array $values): array
    {
        $list = [];
        foreach ($values as $value) {
            $list[] = ['value' => (string) $value, 'label' => Label::fromOptionValue((string) $value)];
        }

        return $list;
    }

    /**
     * Quote a value that the parameter list of a rule cannot hold as it is.
     */
    private static function quote(string $value): string
    {
        return preg_match('/[,"]|^\s|\s$|^$/', $value) === 1
            ? '"' . str_replace('"', '""', $value) . '"'
            : $value;
    }
}
