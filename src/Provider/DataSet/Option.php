<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

/**
 * One value of the `FieldOptions` attribute, with its label.
 */
final class Option
{
    /**
     * @param int|string $value Value that the property accepts
     * @param string|null $label Display name. The value gives the default
     */
    public function __construct(
        public readonly int|string $value,
        public readonly ?string $label = null,
    ) {
    }
}
