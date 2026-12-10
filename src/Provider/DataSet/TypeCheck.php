<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use ReflectionClass;
use ReflectionProperty;
use Upmind\ProvisionBase\Registry\Metadata\Field;

/**
 * Checks the declared properties of a data set class: that each declaration
 * has an effect, and that each type agrees with its validation rules, so that
 * a valid value always fits the type.
 */
final class TypeCheck
{
    /**
     * The rules that guarantee a value which converts to each type.
     *
     * @var array<string, string[]>
     */
    private const GUARANTEES = [
        'bool' => ['boolean', 'accepted', 'declined'],
        'int' => ['integer'],
        'float' => ['numeric', 'decimal', 'integer'],
        'array' => ['array', 'list'],
    ];

    /**
     * Get the problems of the given data set class and of the data sets that
     * it nests.
     *
     * The check does not cover `string`, union and class types.
     *
     * @param class-string<DataSet> $class
     *
     * @return string[] One message for each problem
     */
    public static function problems(string $class): array
    {
        $checked = [];

        return self::check($class, $checked);
    }

    /**
     * @param class-string<DataSet> $class
     * @param array<class-string, true> $checked Classes that the check has seen
     *
     * @return string[]
     */
    private static function check(string $class, array &$checked): array
    {
        if (isset($checked[$class])) {
            return [];
        }

        $checked[$class] = true;
        $problems = self::declarationProblems($class);

        foreach (Schema::of($class)->fields as $field) {
            $rules = $field->ruleNames();

            foreach (array_merge($field->rules, $field->each ?? []) as $rule) {
                if (is_subclass_of($rule, DataSet::class)) {
                    $problems = array_merge($problems, self::check($rule, $checked));
                }
            }

            $guarantees = $field->type === null ? null : (self::GUARANTEES[$field->type] ?? null);

            if ($guarantees !== null && !array_intersect($guarantees, $rules)) {
                $problems[] = sprintf(
                    '%s::$%s has type %s but no rule that guarantees it. Add one of: %s.',
                    $class,
                    $field->name,
                    $field->type,
                    implode(', ', $guarantees)
                );
            }

            if (!$field->nullable && !in_array('required', $rules, true)) {
                $problems[] = sprintf(
                    '%s::$%s is not nullable but has no required rule.',
                    $class,
                    $field->name
                );
            }

            if ($field->each !== null && $field->type !== 'array') {
                $problems[] = sprintf(
                    '%s::$%s has item rules but its type is not array.',
                    $class,
                    $field->name
                );
            }
        }

        return $problems;
    }

    /**
     * Get the problems of property declarations that the data set ignores or
     * cannot manage.
     *
     * @param class-string<DataSet> $class
     *
     * @return string[]
     */
    private static function declarationProblems(string $class): array
    {
        $declared = Schema::of($class)->isDeclared();
        $problems = [];

        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            $name = $property->getName();
            $isField = $property->isPublic() && !$property->isStatic();

            if ($isField && $declared && $property->isPrivateSet()) {
                $problems[] = sprintf('%s::$%s is private(set). Use protected(set).', $class, $name);
            }

            if ($isField && $declared && $property->hasDefaultValue() && $property->getDefaultValue() !== null) {
                $problems[] = sprintf('%s::$%s has a default value. A data set ignores it.', $class, $name);
            }

            if (!self::hasAttribute($property)) {
                continue;
            }

            if (!$isField) {
                $problems[] = sprintf(
                    '%s::$%s has a data set attribute but is not a public instance property.',
                    $class,
                    $name
                );
            } elseif (!$declared) {
                $problems[] = sprintf(
                    '%s::$%s has a data set attribute but the class has a rules() method.',
                    $class,
                    $name
                );
            }
        }

        return $problems;
    }

    private static function hasAttribute(ReflectionProperty $property): bool
    {
        foreach ([Validate::class, ValidateEach::class, Field::class] as $attribute) {
            if ($property->getAttributes($attribute)) {
                return true;
            }
        }

        return false;
    }
}
