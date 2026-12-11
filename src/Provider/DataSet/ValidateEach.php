<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use Attribute;

/**
 * The validation rules of each item of an array property. To make each item a
 * nested data set, give the data set class name.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class ValidateEach
{
    /**
     * @var string[]
     */
    public readonly array $rules;

    /**
     * @param string ...$rules Validation rules, or one data set class name
     */
    public function __construct(string ...$rules)
    {
        $this->rules = array_values($rules);
    }
}
