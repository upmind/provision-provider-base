<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Rules;

/**
 * A data set with a `rules()` method that nests a data set with declared
 * properties.
 *
 * @property-read int|string $priority
 * @property-read NameServer $server
 */
class RulesWithDeclaredChild extends DataSet
{
    public static function rules(): Rules
    {
        return new Rules([
            'priority' => ['required', 'integer'],
            'server' => ['required', NameServer::class],
        ]);
    }
}
