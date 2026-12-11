<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Rules;

/**
 * A data set with a `rules()` method and a public property of the same name as
 * a field. It also nests a declared data set with a problem.
 */
class RulesAndProperty extends DataSet
{
    public protected(set) string $username;

    public static function rules(): Rules
    {
        return new Rules([
            'username' => ['required', 'string'],
            'child' => ['nullable', ReservedName::class],
        ]);
    }
}
