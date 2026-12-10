<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;
use Upmind\ProvisionBase\Exception\UnsupportedValidationRule;
use Upmind\ProvisionBase\Laravel\Validation\SupportedRules;
use Upmind\ProvisionBase\Registry\Metadata\Field;

/**
 * Checks the declared properties of a data set class: that each declaration
 * has an effect, that a data set can hold the type, and that the validation
 * rules agree with the type.
 *
 * `Schema` adds the rules that a type gives, so a type has its rule. The check
 * finds a rule of the `Validate` attribute that lets a null or absent value
 * into a property that is not nullable.
 */
final class TypeCheck
{
    /**
     * The types that a declared property can have, next to `mixed` and a data
     * set class.
     */
    private const TYPES = ['string', 'bool', 'int', 'float', 'array'];

    /**
     * Get the problems of the given data set class and of the data sets that
     * it nests.
     *
     * @param class-string<DataSet> $class
     *
     * @return string[] One message for each problem
     */
    public static function problems(string $class): array
    {
        $checked = [];

        return self::check($class, $checked, []);
    }

    /**
     * @param class-string<DataSet> $class
     * @param array<class-string, true> $checked Classes that the check has seen
     * @param list<class-string> $containers Data sets that contain the given class
     *
     * @return string[]
     */
    private static function check(string $class, array &$checked, array $containers): array
    {
        if (isset($checked[$class])) {
            return [];
        }

        $checked[$class] = true;
        $containers[] = $class;
        $problems = self::declarationProblems($class);

        foreach (Schema::of($class)->fields as $field) {
            $problems = array_merge($problems, self::fieldProblems($class, $field));
        }

        foreach ($class::rules()->raw() as $key => $rules) {
            $name = explode('.', (string) $key, 2)[0];

            foreach (RuleParser::explodeRules($rules) as $rule) {
                if (!is_string($rule)) {
                    continue;
                }

                if (!is_subclass_of($rule, DataSet::class)) {
                    if (($problem = self::ruleProblem($rule)) !== null) {
                        $problems[] = sprintf('%s::$%s has the rule %s. %s', $class, $name, $rule, $problem);
                    }

                    continue;
                }

                if (in_array($rule, $containers, true)) {
                    $problems[] = sprintf(
                        '%s::$%s nests %s. A data set cannot contain itself.',
                        $class,
                        $name,
                        $rule === $class ? 'its own class' : $rule . ', which contains this data set'
                    );

                    continue;
                }

                $problems = array_merge($problems, self::check($rule, $checked, $containers));
            }
        }

        return $problems;
    }

    /**
     * Get the problems of the rules, the options and the type of one declared
     * property.
     *
     * @param class-string<DataSet> $class
     *
     * @return string[]
     */
    private static function fieldProblems(string $class, SchemaField $field): array
    {
        $problems = [];
        $rules = $field->ruleNames();

        if (!$field->nullable && !self::requiresValue($field)) {
            $problems[] = sprintf(
                '%s::$%s is not nullable but its rules do not require a value.',
                $class,
                $field->name
            );
        }

        if ($field->options === []) {
            $problems[] = sprintf('%s::$%s has a FieldOptions attribute with no values.', $class, $field->name);
        }

        $optionRules = $field->type === 'array' ? SchemaField::namesOf($field->each ?? []) : $rules;

        if ($field->options !== null && count(array_keys($optionRules, 'in', true)) > 1) {
            $problems[] = sprintf('%s::$%s has options and an in rule. Use one of them.', $class, $field->name);
        }

        if ($field->each !== null && $field->type !== 'array') {
            $problems[] = sprintf(
                '%s::$%s has item rules but its type is not array.',
                $class,
                $field->name
            );
        }

        if ($field->each === []) {
            $problems[] = sprintf('%s::$%s has a ValidateEach attribute with no rules.', $class, $field->name);
        }

        foreach (['Validate' => $field->rules, 'ValidateEach' => $field->each ?? []] as $attribute => $list) {
            $classes = array_values(array_filter(
                $list,
                static fn (string $rule): bool => is_subclass_of($rule, DataSet::class)
            ));

            if (count($classes) > 1) {
                $problems[] = sprintf(
                    '%s::$%s has more than one data set class in %s. Give one.',
                    $class,
                    $field->name,
                    $attribute
                );
            }

            if ($attribute === 'Validate' && $classes !== [] && $field->type !== null && !$field->isDataSet()) {
                $problems[] = sprintf(
                    '%s::$%s has the data set rule %s but its type is %s.'
                        . ' Use the class as the type, or ValidateEach for a list.',
                    $class,
                    $field->name,
                    $classes[0],
                    $field->type
                );
            }
        }

        return $problems;
    }

    /**
     * Get the problem of the given rule, if a data set cannot use it.
     */
    private static function ruleProblem(string $rule): ?string
    {
        try {
            SupportedRules::assertSupported($rule);
        } catch (UnsupportedValidationRule $e) {
            return str_contains(explode(':', $rule, 2)[0], '|')
                ? 'Give each rule as its own value, not with | between the rules.'
                : rtrim($e->getMessage(), '.') . '.';
        }

        return null;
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

        $ruleFields = [];
        foreach ($declared ? [] : array_keys($class::rules()->raw()) as $key) {
            $ruleFields[explode('.', (string) $key, 2)[0]] = true;
        }

        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            $name = $property->getName();
            $isField = $property->isPublic() && !$property->isStatic();

            if ($isField && $declared && $property->isPrivateSet()) {
                $problems[] = sprintf('%s::$%s is private(set). Use protected(set).', $class, $name);
            }

            if ($isField && $declared && $property->hasDefaultValue() && $property->getDefaultValue() !== null) {
                $problems[] = sprintf('%s::$%s has a default value. A data set ignores it.', $class, $name);
            }

            if ($isField && $declared && ($problem = self::typeProblem($property)) !== null) {
                $problems[] = sprintf('%s::$%s %s', $class, $name, $problem);
            }

            if ($isField && $declared && $property->hasHooks()) {
                $problems[] = sprintf('%s::$%s has a property hook. Use a method.', $class, $name);
            }

            if ($isField && $declared && ($owner = self::reservedBy($property)) !== null) {
                $problems[] = sprintf(
                    '%s::$%s has the name of a property of %s. Use another name.',
                    $class,
                    $name,
                    $owner
                );
            }

            if ($isField && !$declared && !self::hasAttribute($property) && isset($ruleFields[$name])) {
                $problems[] = sprintf(
                    '%s::$%s hides the value of the field in rules(). Remove the property or the rules() method.',
                    $class,
                    $name
                );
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

    /**
     * Get the parent class that has a property of the same name which is not
     * public, if any. The data set cannot manage such a property as a field.
     */
    private static function reservedBy(ReflectionProperty $property): ?string
    {
        $parent = $property->getDeclaringClass()->getParentClass();

        while ($parent !== false) {
            if ($parent->hasProperty($property->getName()) && !$parent->getProperty($property->getName())->isPublic()) {
                return $parent->getName();
            }

            $parent = $parent->getParentClass();
        }

        return null;
    }

    /**
     * Get the problem of the type of the given property, if a data set cannot
     * hold a value of that type.
     */
    private static function typeProblem(ReflectionProperty $property): ?string
    {
        $type = $property->getType();

        if ($type === null) {
            return null;
        }

        if ($type instanceof ReflectionNamedType) {
            $name = Schema::typeName($property, $type);

            if ($name === 'mixed' || in_array($name, self::TYPES, true) || is_subclass_of($name, DataSet::class)) {
                return null;
            }

            return sprintf(
                'has the type %s. Use string, bool, int, float, array, mixed or a data set class.',
                $name
            );
        }

        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $member) {
                if (
                    !$member instanceof ReflectionNamedType
                    || !in_array($member->getName(), [...self::TYPES, 'null'], true)
                ) {
                    return sprintf(
                        'has the type %s. A union type can hold string, bool, int, float, array and null.',
                        $type
                    );
                }
            }

            return null;
        }

        return sprintf('has the type %s. Use one type or a union type.', $type);
    }

    /**
     * Determine whether the rules of the field reject a null and an absent
     * value. `required` does. `present` does for a `string` or `array` type,
     * because the type rule rejects null.
     */
    private static function requiresValue(SchemaField $field): bool
    {
        $rules = $field->ruleNames();

        if (in_array('required', $rules, true)) {
            return true;
        }

        return in_array('present', $rules, true)
            && !in_array('nullable', $rules, true)
            && in_array($field->type, ['string', 'array'], true);
    }

    private static function hasAttribute(ReflectionProperty $property): bool
    {
        foreach ([Validate::class, ValidateEach::class, FieldOptions::class, Field::class] as $attribute) {
            if ($property->getAttributes($attribute)) {
                return true;
            }
        }

        return false;
    }
}
