<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Metadata;

use Attribute;

/**
 * Metadata of a data set class.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class DataSetInfo
{
    /**
     * @param string|null $label Display name. The class name gives the default
     * @param string|null $description What the data set is, as plain text
     * @param string|null $identifier Stable name of the data set, unique in its category.
     *                                The class name gives the default
     */
    public function __construct(
        public readonly ?string $label = null,
        public readonly ?string $description = null,
        public readonly ?string $identifier = null,
    ) {
    }
}
