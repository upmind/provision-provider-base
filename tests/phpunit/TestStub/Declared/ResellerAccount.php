<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\Validate;

/**
 * A data set which adds a property to the properties of its parent class.
 */
class ResellerAccount extends Account
{
    #[Validate('nullable', 'integer')]
    public protected(set) ?int $account_limit;
}
