<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Rules;
use Upmind\ProvisionBase\Provider\DataSet\Validate;

/**
 * A data set with a `rules()` method and a property with an attribute.
 */
class RulesAndAttributes extends DataSet
{
    #[Validate('required', 'string')]
    public protected(set) string $username;

    public static function rules(): Rules
    {
        return new Rules(['username' => ['required', 'string']]);
    }
}
