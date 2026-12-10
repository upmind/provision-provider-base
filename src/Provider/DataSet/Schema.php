<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use Upmind\ProvisionBase\Registry\Metadata\Field;

/**
 * The declared properties of a data set class.
 *
 * A data set declares its fields in one of two ways: as public typed
 * properties with attributes, or with a `rules()` method. A class with its own
 * `rules()` method has no declared properties here.
 */
final class Schema
{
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
     */
    private static function read(string $class): self
    {
        if ((new ReflectionMethod($class, 'rules'))->getDeclaringClass()->getName() !== DataSet::class) {
            return new self([]);
        }

        $fields = [];

        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic()) {
                $fields[$property->getName()] = self::readField($property);
            }
        }

        return new self($fields);
    }

    private static function readField(ReflectionProperty $property): SchemaField
    {
        $type = $property->getType();
        $typeName = $type instanceof ReflectionNamedType && $type->getName() !== 'mixed'
            ? $type->getName()
            : null;

        $rules = [];
        foreach ($property->getAttributes(Validate::class) as $attribute) {
            $rules = $attribute->newInstance()->rules;
        }

        if ($typeName !== null && is_subclass_of($typeName, DataSet::class) && !in_array($typeName, $rules, true)) {
            $rules[] = $typeName;
        }

        $each = null;
        foreach ($property->getAttributes(ValidateEach::class) as $attribute) {
            $each = $attribute->newInstance()->rules;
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
            $metadata
        );
    }
}
