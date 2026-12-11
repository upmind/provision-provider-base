<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Validate;
use Upmind\ProvisionBase\Provider\DataSet\ValidateEach;

/**
 * A data set with rules that a data set cannot use.
 */
class BadRules extends DataSet
{
    #[Validate('required|max:5')]
    public protected(set) string $username;

    #[Validate('requird')]
    public protected(set) ?string $domain;

    #[Validate('exists:users')]
    public protected(set) ?string $owner;

    /**
     * @var mixed[]|null
     */
    #[ValidateEach]
    public protected(set) ?array $tags;

    /**
     * @var mixed[]|null
     */
    #[ValidateEach(NameServer::class, Account::class)]
    public protected(set) ?array $servers;

    /**
     * @var mixed[]|null
     */
    #[Validate(NameServer::class)]
    public protected(set) ?array $primary_ns;

    public string $upper {
        get => 'A';
    }
}
