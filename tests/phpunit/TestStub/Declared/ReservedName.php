<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\ResultData;

/**
 * A result data set with a field that has the name of a property of its
 * parent class.
 */
class ReservedName extends ResultData
{
    /**
     * @var string
     */
    public $message;
}
