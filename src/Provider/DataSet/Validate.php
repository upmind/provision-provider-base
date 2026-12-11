<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use Attribute;

/**
 * The validation rules of a data set property.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class Validate
{
    /**
     * @var string[]
     */
    public readonly array $rules;

    /**
     * @param string ...$rules Validation rules, e.g., `'required'`, `'max:50'`
     */
    public function __construct(string ...$rules)
    {
        $this->rules = array_values($rules);
    }
}
