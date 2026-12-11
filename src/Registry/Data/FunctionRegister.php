<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Data;

use Upmind\ProvisionBase\Exception\RegistryError;
use Upmind\ProvisionBase\Registry\Data\Contract\CategoryRegisterInterface;
use Upmind\ProvisionBase\Registry\Data\Contract\ProviderRegisterInterface;
use Upmind\ProvisionBase\Registry\Metadata\Effect;
use Upmind\ProvisionBase\Registry\Metadata\Label;
use Upmind\ProvisionBase\Registry\Metadata\Lifecycle;
use Upmind\ProvisionBase\Registry\Metadata\ProvisionFunction;

/**
 * Register for a function.
 */
class FunctionRegister implements RegisterInterface
{
    /**
     * Function name.
     *
     * @var string
     */
    protected $name;

    /**
     * Category or Provider parent register.
     *
     * @var CategoryRegisterInterface|ProviderRegisterInterface
     */
    protected $parent;

    /**
     * Function parameter DataSet.
     *
     * @var DataSetRegister
     */
    protected $parameter;

    /**
     * Function return DataSet.
     *
     * @var DataSetRegister
     */
    protected $return;

    /**
     * Function metadata, if the category declares it.
     *
     * @var ProvisionFunction|null
     */
    protected $metadata;

    /**
     * @param string $name Function name
     * @param string|null $parameterDataSetClass DataSet class name for the function parameters
     * @param string|null $returnDataSetClass DataSet class name for the function return data
     * @param CategoryRegisterInterface|ProviderRegisterInterface $parent Parent register
     * @param ProvisionFunction|null $metadata Function metadata, if any
     */
    public function __construct(
        string $name,
        ?string $parameterDataSetClass,
        ?string $returnDataSetClass,
        CategoryRegisterInterface|ProviderRegisterInterface $parent,
        ?ProvisionFunction $metadata = null
    ) {
        $this->name = $name;
        $this->parent = $parent;
        $this->metadata = $metadata;
        $this->parameter = new DataSetRegister(DataSetRegister::TYPE_PARAMETER, $parameterDataSetClass, $this);
        $this->return = new DataSetRegister(DataSetRegister::TYPE_RETURN, $returnDataSetClass, $this);
    }

    /**
     * Enumerate parameter and return data.
     */
    public function enumerateData(): void
    {
        $name = $this->getName();
        $problems = [
            ...RegistryError::problemsOf(fn () => $this->getParameter()->enumerateData(), $name . '() parameter'),
            ...RegistryError::problemsOf(fn () => $this->getReturn()->enumerateData(), $name . '() return'),
        ];

        if ($problems !== []) {
            throw RegistryError::forProblems($problems);
        }
    }

    /**
     * Determine whether the given function register instance or name is this register.
     */
    public function is($register): bool
    {
        if (is_string($register)) {
            return $register === $this->getName();
        }

        return $register === $this;
    }

    /**
     * Determine whether this register is for a provider constructor.
     */
    public function isConstructor(): bool
    {
        return $this->parent instanceof ProviderRegisterInterface
            && $this->name === '__construct';
    }

    /**
     * Get the function name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Get the parent register.
     */
    public function getParent(): CategoryRegisterInterface|ProviderRegisterInterface
    {
        return $this->parent;
    }

    /**
     * Get the category register of this function.
     */
    public function getCategory(): CategoryRegisterInterface
    {
        if ($this->parent instanceof CategoryRegisterInterface) {
            return $this->parent;
        }

        return $this->parent->getCategory();
    }

    /**
     * Get the function parameter data set.
     */
    public function getParameter(): DataSetRegister
    {
        return $this->parameter;
    }

    /**
     * Get the function return data set.
     */
    public function getReturn(): DataSetRegister
    {
        return $this->return;
    }

    /**
     * Get the function metadata, if the category declares it.
     */
    public function getMetadata(): ?ProvisionFunction
    {
        return $this->metadata;
    }

    /**
     * Get the display label. The function name gives the default.
     */
    public function getLabel(): string
    {
        return $this->metadata?->label ?? Label::fromIdentifier($this->name);
    }

    /**
     * Get the description, if any.
     */
    public function getDescription(): ?string
    {
        return $this->metadata?->description;
    }

    /**
     * Get what the function does to the service, if the category declares it.
     */
    public function getEffect(): ?Effect
    {
        return $this->metadata?->effect;
    }

    /**
     * Get the lifecycle stage that the function does, if any.
     */
    public function getLifecycle(): ?Lifecycle
    {
        return $this->metadata?->lifecycle;
    }

    public function __toString()
    {
        return $this->name;
    }

    public function __debugInfo()
    {
        return [
            'name' => $this->name,
            'metadata' => $this->metadata,
            'parameter' => $this->parameter,
            'return' => $this->return,
        ];
    }
}
