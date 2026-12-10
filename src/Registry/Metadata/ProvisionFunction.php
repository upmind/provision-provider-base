<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Metadata;

use Attribute;

/**
 * Metadata of a provision function. Put it on the abstract method of a category.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class ProvisionFunction
{
    /**
     * @param Effect $effect What the function does to the service
     * @param Lifecycle|null $lifecycle Lifecycle stage, if the function does one
     * @param string|null $label Display name. The function name gives the default
     * @param string|null $description What the function does, as plain text
     */
    public function __construct(
        public readonly Effect $effect,
        public readonly ?Lifecycle $lifecycle = null,
        public readonly ?string $label = null,
        public readonly ?string $description = null,
    ) {
    }
}
