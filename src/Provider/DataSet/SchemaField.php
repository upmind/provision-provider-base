<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use Upmind\ProvisionBase\Registry\Metadata\Field;

/**
 * One declared property of a data set.
 */
final class SchemaField
{
    /**
     * @param string $name Property name
     * @param string|null $type Name of the declared type, or null for no type, `mixed` or a union
     * @param bool $nullable True if the property accepts null
     * @param string[] $rules Validation rules, with the rules that the type and the options give
     * @param string[]|null $each Validation rules of each array item, if any
     * @param Field|null $metadata Field metadata, if any
     * @param list<array{value: string, label: string}>|null $options Options of the `FieldOptions` attribute, if any
     * @param string|null $itemType Type of each array item: `string`, `int`, `float` or `bool`. The item
     *                              rules give it. Null if no item rule gives a type
     * @param string[] $union Names of the types of a union, without `null`. Empty for any other type
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $type,
        public readonly bool $nullable,
        public readonly array $rules,
        public readonly ?array $each,
        public readonly ?Field $metadata,
        public readonly ?array $options = null,
        public readonly ?string $itemType = null,
        public readonly array $union = [],
    ) {
    }

    /**
     * Determine whether the declared type is a data set class.
     */
    public function isDataSet(): bool
    {
        return $this->type !== null && is_subclass_of($this->type, DataSet::class);
    }

    /**
     * Get the names of the validation rules, without parameters.
     *
     * @return string[]
     */
    public function ruleNames(): array
    {
        return self::namesOf($this->rules);
    }

    /**
     * Get the names of the given validation rules, without parameters.
     *
     * @param string[] $rules
     *
     * @return string[]
     */
    public static function namesOf(array $rules): array
    {
        return array_map(
            static fn (string $rule): string => str_replace('-', '_', explode(':', $rule, 2)[0]),
            $rules
        );
    }
}
