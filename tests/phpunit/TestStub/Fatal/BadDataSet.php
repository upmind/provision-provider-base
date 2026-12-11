<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Fatal;

use Upmind\ProvisionBase\TestStub\Declared\Account;

/**
 * PHP cannot load this class: the property type does not agree with the parent.
 */
class BadDataSet extends Account
{
    public protected(set) int $username;
}
