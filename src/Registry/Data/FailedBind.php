<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Data;

/**
 * A category or provider that the registry did not register, and why.
 */
final class FailedBind
{
    public const TYPE_CATEGORY = 'category';

    public const TYPE_PROVIDER = 'provider';

    /**
     * @param string $type One of: `self::TYPE_CATEGORY`, `self::TYPE_PROVIDER`
     * @param string $identifier Identifier of the category or provider
     * @param string $class Class of the category or provider
     * @param string|null $category Identifier or class of the category of a provider
     * @param list<string> $problems One message for each problem
     */
    public function __construct(
        public readonly string $type,
        public readonly string $identifier,
        public readonly string $class,
        public readonly ?string $category,
        public readonly array $problems,
    ) {
    }

    /**
     * Get the name of the bind, e.g., `category shared-hosting` or
     * `provider shared-hosting/example`.
     */
    public function name(): string
    {
        return sprintf(
            '%s %s',
            $this->type,
            $this->category === null ? $this->identifier : $this->category . '/' . $this->identifier
        );
    }
}
