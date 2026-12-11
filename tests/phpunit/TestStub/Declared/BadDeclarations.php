<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Validate;

/**
 * A data set with property declarations that do not work as fields.
 */
class BadDeclarations extends DataSet
{
    #[Validate('required', 'string')]
    public protected(set) string $username;

    #[Validate('nullable', 'integer')]
    protected ?int $port = null;

    #[Validate('nullable', 'string')]
    public private(set) ?string $domain;

    #[Validate('nullable', 'integer')]
    public protected(set) ?int $retries = 3;
}
