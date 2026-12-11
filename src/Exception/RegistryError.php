<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Exception;

use Throwable;
use Upmind\ProvisionBase\Exception\Contract\ProvisionException;
use Upmind\ProvisionBase\Registry\Data\FailedBind;
use Upmind\ProvisionBase\Registry\Registry;

final class RegistryError extends \LogicException implements ProvisionException
{
    /**
     * @var list<string>
     */
    private array $problems = [];

    private ?FailedBind $bind = null;

    /**
     * Get one message for each problem. An error with no list gives its
     * message.
     *
     * @return list<string>
     */
    public function getProblems(): array
    {
        return $this->problems ?: [$this->getMessage()];
    }

    /**
     * Get the bind that failed, if the error is a bind error.
     */
    public function getBind(): ?FailedBind
    {
        return $this->bind;
    }

    /**
     * @param string[] $problems One message for each problem
     */
    public static function forProblems(array $problems): self
    {
        $error = new static(implode("\n", $problems));
        $error->problems = array_values(array_unique($problems));

        return $error;
    }

    public static function forBind(FailedBind $bind, ?Throwable $previous = null): self
    {
        $error = new static(sprintf(
            "Provision %s (%s) has %d %s:\n- %s\nTo start without it, set the environment variable %s=%s.",
            $bind->name(),
            $bind->class,
            count($bind->problems),
            count($bind->problems) === 1 ? 'problem' : 'problems',
            implode("\n- ", $bind->problems),
            Registry::BIND_ERRORS_VARIABLE,
            Registry::BIND_ERRORS_SKIP
        ), 0, $previous);
        $error->problems = $bind->problems;
        $error->bind = $bind;

        return $error;
    }

    /**
     * Run the given check and get its problems. An error that is not a
     * `RegistryError` gives one problem, with the given context first.
     *
     * @return list<string>
     */
    public static function problemsOf(callable $check, string $context): array
    {
        try {
            $check();
        } catch (RegistryError $e) {
            return $e->getProblems();
        } catch (Throwable $e) {
            return [str_contains($e->getMessage(), $context) ? $e->getMessage() : $context . ': ' . $e->getMessage()];
        }

        return [];
    }

    public static function forInvalidCategoryClass($class): self
    {
        return new static("Provision Category {$class} does not implement CategoryInterface");
    }

    public static function forInvalidProviderClass($class): self
    {
        return new static("Provision Provider {$class} does not implement ProviderInterface");
    }

    public static function forInexistentCategoryClass($class): self
    {
        return new static("Provision Category class {$class} does not exist");
    }

    public static function forInexistentProviderClass($class): self
    {
        return new static("Provision Provider class {$class} does not exist");
    }

    public static function forProviderClassNotSubclassOfCategory($category, $provider): self
    {
        return new static("Provision Provider {$provider} is not a subclass of Category {$category}");
    }

    public static function forUninstantiableProviderClass($class): self
    {
        return new static("Provision Provider {$class} is not instantiable");
    }

    public static function forUndefinedProviderFunctions($category, $provider, array $undefinedFunctions): self
    {
        return new static(
            "Provision Provider {$provider} does not provide the following "
                . "functions required by Category {$category}: "
                . implode(', ', $undefinedFunctions)
        );
    }

    public static function forDuplicateCategoryAlias($alias, $existingClass): self
    {
        return new static("Provision Category alias {$alias} is already being used by {$existingClass}");
    }

    public static function forDuplicateProviderAlias($alias, $existingClass): self
    {
        return new static("Provision Provider alias {$alias} is already being used by {$existingClass}");
    }

    public static function forAlreadyInstantiated(): self
    {
        return new static("Provision Registry instance has already been set");
    }
}
