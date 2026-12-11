<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Data;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use Upmind\ProvisionBase\Exception\RegistryError;
use Upmind\ProvisionBase\Provider\Contract\ProviderInterface;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\Registry\Data\Contract\CategoryRegisterInterface;
use Upmind\ProvisionBase\Registry\Data\Contract\ProviderRegisterInterface;
use Upmind\ProvisionBase\Registry\Metadata\Unsupported;

/**
 * Register for a provision provider.
 */
class ProviderRegister extends ClassRegister implements ProviderRegisterInterface
{
    /**
     * About data.
     *
     * @var AboutData|null
     */
    protected $about;

    /**
     * @var FunctionRegister|null
     */
    protected $constructor;

    /**
     * Reason, or null, for each function that the provider does not support.
     *
     * @var array<string, string|null>|null
     */
    protected $unsupported;

    /**
     * @param string $identifier Unique identifier
     * @param string $class Fully-namespaced class name
     *
     * @see `self::IDENTIFIER_REGEX`
     */
    public function __construct(string $identifier, string $class, CategoryRegister $category)
    {
        parent::__construct(...func_get_args());
    }

    public function getAbout(): AboutData
    {
        if (!isset($this->about)) {
            $this->about = $this->class::aboutProvider();
        }

        return $this->about;
    }

    /**
     * Get the provider's constructor register.
     */
    public function getConstructor(): FunctionRegister
    {
        if (!isset($this->constructor)) {
            if ($constructor = $this->getReflection()->getConstructor()) {
                $dataSetClass = $this->getMethodParameterDataSetClass($constructor);
            }

            $this->constructor = new FunctionRegister($constructor->getName(), $dataSetClass ?? null, null, $this);
        }

        return $this->constructor;
    }

    /**
     * @inheritDoc
     */
    public function checkClass(): void
    {
        if (!$this->getReflection()->isInstantiable()) {
            throw new InvalidArgumentException(sprintf('%s must be instantiable', $this->getClass()));
        }
    }

    /**
     * Enumerate provider about data and constructor data.
     */
    public function enumerateData(): void
    {
        $problems = [
            ...RegistryError::problemsOf(fn () => $this->getAbout()->validateIfNotYetValidated(), 'aboutProvider()'),
            ...RegistryError::problemsOf(fn () => $this->getConstructor()->enumerateData(), '__construct()'),
            ...RegistryError::problemsOf(fn () => $this->getUnsupportedFunctions(), 'Unsupported'),
        ];

        if ($problems !== []) {
            throw RegistryError::forProblems($problems);
        }
    }

    /**
     * Return the parent category register.
     */
    public function getCategory(): CategoryRegisterInterface
    {
        return $this->getParent();
    }

    /**
     * Return the available provision functions.
     *
     * @return Collection<array-key, FunctionRegister>
     */
    public function getFunctions(): Collection
    {
        return $this->getCategory()->getFunctions();
    }

    /**
     * Determine whether this provision provider can execute the given provision function.
     *
     * @param string|FunctionRegister $function Function name or register
     */
    public function hasFunction($function): bool
    {
        return $this->getCategory()->hasFunction($function);
    }

    /**
     * Return the given function register.
     *
     * @param string|FunctionRegister $function Function name or register
     */
    public function getFunction($function): ?FunctionRegister
    {
        return $this->getCategory()->getFunction($function);
    }

    /**
     * @inheritDoc
     */
    public function getUnsupportedFunctions(): array
    {
        if (!isset($this->unsupported)) {
            $this->unsupported = [];

            foreach ($this->getFunctions() as $function) {
                $method = $this->getReflection()->getMethod($function->getName());

                foreach ($method->getAttributes(Unsupported::class) as $attribute) {
                    $this->unsupported[$function->getName()] = $attribute->newInstance()->reason;
                }
            }
        }

        return $this->unsupported;
    }

    /**
     * @inheritDoc
     */
    public function supportsFunction($function): bool
    {
        $register = $this->getFunction($function);

        return $register !== null
            && !array_key_exists($register->getName(), $this->getUnsupportedFunctions());
    }

    /**
     * @inheritDoc
     */
    protected function getInterface(): string
    {
        return ProviderInterface::class;
    }

    /**
     * @inheritDoc
     */
    protected function checkRegister(): void
    {
        parent::checkRegister();

        if (!$this->hasParent()) {
            throw new InvalidArgumentException(
                sprintf(
                    '%s %s must have a parent %s',
                    class_basename($this),
                    $this->getIdentifier(),
                    class_basename(CategoryRegister::class)
                )
            );
        }
    }

    /**
     * @inheritDoc
     */
    protected function checkParent(ClassRegister $parent): void
    {
        if (!$parent instanceof CategoryRegister) {
            throw new InvalidArgumentException(
                sprintf(
                    '%s %s parent must be of type %s',
                    class_basename($this),
                    $this->getIdentifier(),
                    class_basename(CategoryRegister::class)
                )
            );
        }

        parent::checkParent($parent);
    }

    /**
     * @inheritDoc
     */
    protected function checkChild(ClassRegister $child): void
    {
        throw new InvalidArgumentException(
            sprintf('%s %s cannot have child registers', class_basename($this), $this->getIdentifier())
        );
    }

    public function __debugInfo()
    {
        $return = parent::__debugInfo();

        if ($this->constructor) {
            $return['constructor'] = $this->constructor;
        }

        return $return;
    }
}
