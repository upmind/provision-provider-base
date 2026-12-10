<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Data;

use InvalidArgumentException;
use ReflectionClass;
use Upmind\ProvisionBase\Exception\RegistryError;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\EmptyData;
use Upmind\ProvisionBase\Provider\DataSet\Options;
use Upmind\ProvisionBase\Provider\DataSet\ResultData;
use Upmind\ProvisionBase\Provider\DataSet\Rules;
use Upmind\ProvisionBase\Provider\DataSet\Schema;
use Upmind\ProvisionBase\Provider\DataSet\TypeCheck;
use Upmind\ProvisionBase\Registry\Metadata\DataSetInfo;
use Upmind\ProvisionBase\Registry\Metadata\Label;

/**
 * Register for a DataSet.
 */
class DataSetRegister implements RegisterInterface
{
    /**
     * DataSet is a parameter type.
     *
     * @var string
     */
    public const TYPE_PARAMETER = 'parameter';

    /**
     * DataSet is a return type.
     *
     * @var string
     */
    public const TYPE_RETURN = 'return';

    /**
     * One of: `self::TYPE_PARAMETER`, `self::TYPE_RETURN`.
     *
     * @var string
     */
    protected $type;

    /**
     * DataSet class name.
     *
     * @var string
     */
    protected $class;

    /**
     * DataSet rules.
     *
     * @var Rules
     */
    protected $rules = null;

    /**
     * Parent function.
     *
     * @var FunctionRegister
     */
    protected $function;

    /**
     * Fields of the data set, by name.
     *
     * @var array<string, FieldRegister>|null
     */
    protected $fields = null;

    /**
     * Data set metadata, or false if the class declares none.
     *
     * @var DataSetInfo|false|null
     */
    protected $metadata = null;

    /**
     * True after the type check passes. A register from the cache keeps it,
     * so that it does not read the class again.
     *
     * @var bool
     */
    protected $typeChecked = false;

    /**
     * @param string $type One of: `self::TYPE_PARAMETER`, `self::TYPE_RETURN`
     * @param string|null $class DataSet class, if any
     * @param FunctionRegister $function Parent function
     */
    final public function __construct(string $type, ?string $class, FunctionRegister $function)
    {
        $this->type = $type;
        $this->class = $class ?: $this->getDefaultClass($type, $function);
        $this->function = $function;

        $this->checkType();
        $this->checkClass();
    }

    /**
     * Read the rules, fields and metadata of the class, and check its types.
     * The register stores the results, so a register from the cache does not
     * read the class.
     */
    public function enumerateData(): void
    {
        $this->getRules()->expand();
        $this->getFields();
        $this->getMetadata();

        if ($this->typeChecked) {
            return;
        }

        if ($problems = TypeCheck::problems($this->class)) {
            throw RegistryError::forDataSetTypeProblems($problems);
        }

        $this->typeChecked = true;
    }

    /**
     * Determine whether the given data set register instance or class is this register.
     */
    public function is($dataSet): bool
    {
        if (is_string($dataSet)) {
            return $dataSet === $this->getClass();
        }

        return $dataSet === $this;
    }

    /**
     * Determine whether this is the function parameter.
     */
    public function isParameter(): bool
    {
        return $this->getType() === self::TYPE_PARAMETER;
    }

    /**
     * Determine whether this is the function return.
     */
    public function isReturn(): bool
    {
        return $this->getType() === self::TYPE_RETURN;
    }

    /**
     * Return the type, one of: `self::TYPE_PARAMETER`, `self::TYPE_RETURN`.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Return the DataSet class name.
     */
    public function getClass(): string
    {
        return $this->class;
    }

    /**
     * Return the DataSet Rules.
     */
    public function getRules(): Rules
    {
        if (!isset($this->rules)) {
            $this->rules = $this->class::rules();
        }

        return $this->rules;
    }

    /**
     * Return the fields of the data set, by name. A nested data set is one field.
     *
     * @return array<string, FieldRegister>
     */
    public function getFields(): array
    {
        if (!isset($this->fields)) {
            $this->fields = [];
            $schema = Schema::of($this->class);

            foreach ($schema->fields as $field) {
                $this->fields[$field->name] = new FieldRegister(
                    $field->name,
                    $field->metadata,
                    $field->options ?: Options::fromRules($field->rules) ?? Options::fromRules($field->each ?? [])
                );
            }

            if (!$schema->isDeclared()) {
                $rules = $this->getRules();

                foreach (array_keys($rules->raw()) as $name) {
                    $name = explode('.', (string) $name, 2)[0];
                    $this->fields[$name] ??= new FieldRegister(
                        $name,
                        null,
                        Options::fromRules($rules->raw($name)) ?? Options::fromRules($rules->raw($name . '.*'))
                    );
                }
            }
        }

        return $this->fields;
    }

    /**
     * Return the given field, if the data set has it.
     */
    public function getField(string $name): ?FieldRegister
    {
        return $this->getFields()[$name] ?? null;
    }

    /**
     * Return the data set metadata, if the class declares it.
     */
    public function getMetadata(): ?DataSetInfo
    {
        if (!isset($this->metadata)) {
            $this->metadata = false;

            foreach ((new ReflectionClass($this->class))->getAttributes(DataSetInfo::class) as $attribute) {
                $this->metadata = $attribute->newInstance();
            }
        }

        return $this->metadata ?: null;
    }

    /**
     * Return the stable name of the data set. The class name gives the default.
     */
    public function getIdentifier(): string
    {
        return $this->getMetadata()?->identifier ?? class_basename($this->class);
    }

    /**
     * Return the display label. The class name gives the default.
     */
    public function getLabel(): string
    {
        return $this->getMetadata()?->label ?? Label::fromIdentifier(class_basename($this->class));
    }

    /**
     * Return the description, if any.
     */
    public function getDescription(): ?string
    {
        return $this->getMetadata()?->description;
    }

    /**
     * Return the parent function register.
     */
    public function getFunction(): FunctionRegister
    {
        return $this->function;
    }

    /**
     * Get the default class for this data set register.
     *
     * @return string ResultData or EmptyData classes, depending on type/function.
     */
    protected function getDefaultClass(string $type, FunctionRegister $function): string
    {
        if ($type === self::TYPE_RETURN && !$function->isConstructor()) {
            return ResultData::class;
        }

        return EmptyData::class;
    }

    /**
     * Check the data set register type.
     */
    protected function checkType(): void
    {
        if (!in_array($this->getType(), [self::TYPE_PARAMETER, self::TYPE_RETURN])) {
            throw new InvalidArgumentException(sprintf('%s type is invalid', class_basename($this)));
        }
    }

    /**
     * Check the data set class.
     */
    protected function checkClass(): void
    {
        if (!is_subclass_of($this->getClass(), DataSet::class)) {
            throw new InvalidArgumentException(
                sprintf(
                    '%s class must be a subclass of %s',
                    class_basename($this->getClass()),
                    class_basename(DataSet::class)
                )
            );
        }
    }

    public function __toString()
    {
        return class_basename($this->class);
    }

    public function __debugInfo()
    {
        $return = [
            'type' => $this->type,
            'class' => $this->class
        ];

        if (isset($this->rules)) {
            $return['rules'] = $this->rules;
        }

        return $return;
    }
}
