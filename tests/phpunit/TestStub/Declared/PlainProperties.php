<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Validate;

/**
 * A data set with public properties that do not restrict the set scope.
 */
class PlainProperties extends DataSet
{
    #[Validate('required', 'integer')]
    public int $port;

    #[Validate('nullable', 'string')]
    public $note;
}
