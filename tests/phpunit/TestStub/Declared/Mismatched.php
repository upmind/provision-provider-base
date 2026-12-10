<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Validate;
use Upmind\ProvisionBase\Provider\DataSet\ValidateEach;

/**
 * A data set whose property types do not agree with its rules.
 */
class Mismatched extends DataSet
{
    #[Validate('required', 'numeric')]
    public protected(set) int $port;

    #[Validate('boolean')]
    public protected(set) bool $sandbox;

    #[Validate('nullable', 'string')]
    #[ValidateEach('string')]
    public protected(set) ?string $tags;
}
