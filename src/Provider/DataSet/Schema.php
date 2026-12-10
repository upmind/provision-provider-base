<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use LogicException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use Throwable;
use Upmind\ProvisionBase\Registry\Metadata\Field;

/**
 * The declared properties of a data set class.
 *
 * A data set declares its fields in one of two ways: as public typed
 * properties with attributes, or with a `rules()` method. A class with its own
 * `rules()` method has no declared properties here.
 *
 * The type of a property gives rules: `nullable` or `required`, and the rule
 * of a `string`, `bool`, `int`, `float` or `array` type. A union of these types
 * gives the `type` rule. A rule of the `Validate` attribute that does the same
 * job stops the inferred rule.
 *
 * PHP has no type for an array item. The first `string`, `integer`, `numeric`
 * or `boolean` rule of the `ValidateEach` attribute gives the item type.
 */
final class Schema
{
    /**
     * The rule that each type gives, first, then the other rules that
     * guarantee a value which converts to the type.
     *
     * `bool` has `boolean` only. `accepted` and `declined` accept values that
     * `boolean` rejects, and `accepted_if` and `declined_if` do not always
     * apply.
     *
     * @var array<string, string[]>
     */
    private const TYPE_RULES = [
        'string' => ['string'],
        'bool' => ['boolean'],
        'int' => ['integer'],
        'float' => ['numeric', 'decimal', 'integer'],
        'array' => ['array', 'list'],
    ];

    /**
     * The type of an array item that each item rule gives. The first of these
     * rules in the `ValidateEach` attribute gives the type.
     *
     * @var array<string, string>
     */
    private const ITEM_TYPES = [
        'string' => 'string',
        'integer' => 'int',
        'int' => 'int',
        'numeric' => 'float',
        'boolean' => 'bool',
        'bool' => 'bool',
    ];

    /**
     * The start of the name of each rule that says when a value must be
     * present. One of these stops the inferred `required` rule.
     *
     * @var string[]
     */
    private const PRESENCE_RULES = ['required', 'present', 'sometimes', 'nullable', 'prohibited', 'missing', 'exclude'];

    /**
     * @var array<class-string, self>
     */
    private static array $cache = [];

    /**
     * @param array<string, SchemaField> $fields Declared properties by name
     */
    private function __construct(
        public readonly array $fields,
    ) {
    }

    /**
     * Get the schema of the given data set class.
     *
     * @param class-string<DataSet> $class
     */
    public static function of(string $class): self
    {
        return self::$cache[$class] ??= self::read($class);
    }

    /**
     * Determine whether the class declares the given property.
     */
    public function has(string $name): bool
    {
        return isset($this->fields[$name]);
    }

    /**
     * Determine whether the class declares properties.
     */
    public function isDeclared(): bool
    {
        return $this->fields !== [];
    }

    /**
     * Get the validation rules of the declared properties.
     *
     * @return array<string, string[]>
     */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->fields as $field) {
            $rules[$field->name] = $field->rules;

            if ($field->each !== null) {
                $rules[$field->name . '.*'] = $field->each;
            }
        }

        return $rules;
    }

    /**
     * @param class-string<DataSet> $class
     *
     * @throws LogicException If an attribute of a property is not correct
     */
    private static function read(string $class): self
    {
        if ((new ReflectionMethod($class, 'rules'))->getDeclaringClass()->getName() !== DataSet::class) {
            return new self([]);
        }

        $fields = [];

        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            try {
                $fields[$property->getName()] = self::readField($property);
            } catch (Throwable $e) {
                throw new LogicException(
                    sprintf('%s::$%s: %s', $class, $property->getName(), $e->getMessage()),
                    0,
                    $e
                );
            }
        }

        return new self($fields);
    }

    private static function readField(ReflectionProperty $property): SchemaField
    {
        $type = $property->getType();
        $typeName = $type instanceof ReflectionNamedType && $type->getName() !== 'mixed'
            ? self::typeName($property, $type)
            : null;

        $rules = [];
        foreach ($property->getAttributes(Validate::class) as $attribute) {
            $rules = $attribute->newInstance()->rules;
        }

        $rules = self::withTypeRules($type, $rules);

        if ($typeName !== null && is_subclass_of($typeName, DataSet::class) && !in_array($typeName, $rules, true)) {
            $rules[] = $typeName;
        }

        $each = null;
        foreach ($property->getAttributes(ValidateEach::class) as $attribute) {
            $each = $attribute->newInstance()->rules;
        }

        $options = null;
        foreach ($property->getAttributes(FieldOptions::class) as $attribute) {
            $options = $attribute->newInstance();
        }

        if ($options !== null && $options->options !== []) {
            if ($typeName === 'array') {
                $each = [...($each ?? []), $options->rule()];
            } else {
                $rules[] = $options->rule();
            }
        }

        $metadata = null;
        foreach ($property->getAttributes(Field::class) as $attribute) {
            $metadata = $attribute->newInstance();
        }

        return new SchemaField(
            $property->getName(),
            $typeName,
            $type === null || $type->allowsNull(),
            $rules,
            $each,
            $metadata,
            $options?->options,
            $typeName === 'array' ? self::itemType($each ?? []) : null,
            self::unionOf($type)
        );
    }

    /**
     * Get the name of the given type of the given property, with the class
     * name for `self` and `parent`. PHP 8.4 does not give the class name.
     */
    public static function typeName(ReflectionProperty $property, ReflectionNamedType $type): string
    {
        $name = $type->getName();
        $class = $property->getDeclaringClass();

        if ($name === 'self') {
            return $class->getName();
        }

        if ($name === 'parent' && $class->getParentClass() !== false) {
            return $class->getParentClass()->getName();
        }

        return $name;
    }

    /**
     * Add the rules that the type gives to the given rules. A property with
     * no type or the `mixed` type gives none.
     *
     * @param string[] $rules Rules of the `Validate` attribute
     *
     * @return string[]
     */
    private static function withTypeRules(?ReflectionType $type, array $rules): array
    {
        $typeName = $type instanceof ReflectionNamedType ? $type->getName() : null;

        if ($type === null || $typeName === 'mixed') {
            return $rules;
        }

        $names = SchemaField::namesOf($rules);

        $presence = [];
        if ($type->allowsNull()) {
            if (!array_intersect(['nullable', 'required'], $names)) {
                $presence[] = 'nullable';
            }
        } elseif (!array_filter($names, self::isPresenceRule(...))) {
            $presence[] = 'required';
        }

        $typeRules = $typeName === null ? null : self::TYPE_RULES[$typeName] ?? null;

        if ($union = self::unionOf($type)) {
            // One rule for the union: each type gives its own rule as a parameter.
            $members = array_intersect(array_keys(self::TYPE_RULES), $union);
            $parameters = array_map(static fn (string $member): string => self::TYPE_RULES[$member][0], $members);
            $typeRules = count($members) === count($union) ? ['type:' . implode(',', $parameters)] : null;
        }

        if ($typeRules === null || array_intersect(SchemaField::namesOf($typeRules), $names)) {
            return [...$presence, ...$rules];
        }

        // The type rule goes after the presence rules at the start of the list.
        $at = 0;
        while (isset($names[$at]) && ($names[$at] === 'bail' || self::isPresenceRule($names[$at]))) {
            $at++;
        }

        return [...$presence, ...array_slice($rules, 0, $at), $typeRules[0], ...array_slice($rules, $at)];
    }

    /**
     * Get the type of each array item that the given item rules give, if any.
     *
     * @param string[] $each Rules of the `ValidateEach` attribute
     */
    private static function itemType(array $each): ?string
    {
        foreach (SchemaField::namesOf($each) as $name) {
            if (isset(self::ITEM_TYPES[$name])) {
                return self::ITEM_TYPES[$name];
            }
        }

        return null;
    }

    /**
     * Get the names of the types of the given union type, without `null`.
     *
     * @return string[] Empty if the type is not a union
     */
    private static function unionOf(?ReflectionType $type): array
    {
        if (!$type instanceof ReflectionUnionType) {
            return [];
        }

        $names = [];
        foreach ($type->getTypes() as $member) {
            if ($member instanceof ReflectionNamedType && $member->getName() !== 'null') {
                $names[] = $member->getName();
            }
        }

        return $names;
    }

    private static function isPresenceRule(string $name): bool
    {
        if ($name === 'required_array_keys') {
            return false;
        }

        foreach (self::PRESENCE_RULES as $start) {
            if ($name === $start || str_starts_with($name, $start . '_')) {
                return true;
            }
        }

        return false;
    }
}
