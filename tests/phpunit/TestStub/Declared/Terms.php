<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Validate;

/**
 * Bool properties with rules of the `accepted` family.
 */
class Terms extends DataSet
{
    public protected(set) ?string $plan;

    #[Validate('accepted_if:plan,paid')]
    public protected(set) ?bool $terms;

    #[Validate('accepted')]
    public protected(set) bool $always;
}
