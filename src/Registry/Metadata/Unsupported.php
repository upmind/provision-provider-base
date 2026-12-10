<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Metadata;

use Attribute;

/**
 * Marks a provision function that a provider does not support. Put it on the
 * method of the provider. A job for the function returns an error and does not
 * call the method.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class Unsupported
{
    /**
     * @param string|null $reason Why the provider does not support the function, as plain text
     */
    public function __construct(
        public readonly ?string $reason = null,
    ) {
    }
}
