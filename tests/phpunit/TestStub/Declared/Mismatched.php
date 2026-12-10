<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Options;
use Upmind\ProvisionBase\Provider\DataSet\Validate;
use Upmind\ProvisionBase\Provider\DataSet\ValidateEach;

/**
 * A data set whose rules do not agree with its property types.
 */
class Mismatched extends DataSet
{
    #[Validate('required_if:sandbox,true')]
    public protected(set) int $port;

    #[Validate('present')]
    public protected(set) bool $sandbox;

    #[Validate('present', 'nullable')]
    public protected(set) string $note;

    #[ValidateEach('string')]
    public protected(set) ?string $tags;

    #[Validate('in:a,b')]
    #[Options('a', 'b')]
    public protected(set) ?string $plan;

    #[Options([])]
    public protected(set) ?string $protocol;
}
