<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Validate;
use Upmind\ProvisionBase\Registry\Metadata\DataSetInfo;
use Upmind\ProvisionBase\Registry\Metadata\Field;

#[DataSetInfo(label: 'Name server', description: 'One name server of a domain.')]
class NameServer extends DataSet
{
    #[Field(description: 'Host name of the name server.')]
    #[Validate('required', 'string')]
    public protected(set) string $host;

    #[Field(label: 'IP address')]
    #[Validate('nullable', 'ip')]
    public protected(set) ?string $ip;

    #[Validate('nullable', 'integer')]
    public protected(set) ?int $priority;
}
