<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Metadata;

use Attribute;

/**
 * Metadata of a data set property.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Field
{
    /**
     * @param string|null $label Display name. The property name gives the default
     * @param string|null $description What the value is, as plain text
     * @param bool $identifier True if the value identifies the service. An application
     *                         stores the value and sends it in later function calls
     */
    public function __construct(
        public readonly ?string $label = null,
        public readonly ?string $description = null,
        public readonly bool $identifier = false,
    ) {
    }
}
