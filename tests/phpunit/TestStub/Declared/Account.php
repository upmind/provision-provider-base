<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Validate;
use Upmind\ProvisionBase\Provider\DataSet\ValidateEach;
use Upmind\ProvisionBase\Registry\Metadata\DataSetInfo;
use Upmind\ProvisionBase\Registry\Metadata\Field;

#[DataSetInfo(
    label: 'Account information',
    description: 'Current state of an account.',
)]
class Account extends DataSet
{
    #[Field(description: 'Username of the account.', identifier: true)]
    #[Validate('required', 'string')]
    public protected(set) string $username;

    #[Field(label: 'Primary domain')]
    #[Validate('nullable', 'string')]
    public protected(set) ?string $domain;

    #[Validate('nullable', 'boolean')]
    public protected(set) ?bool $suspended;

    #[Validate('sometimes', 'declined')]
    public protected(set) ?bool $marketing;

    #[Validate('required', 'integer', 'min:1')]
    public protected(set) int $port;

    #[Validate('nullable', 'numeric')]
    public protected(set) ?float $disk_gb;

    #[Field(sensitive: true)]
    #[Validate('nullable')]
    public protected(set) string|int|null $customer_id;

    #[Validate('nullable', 'numeric')]
    public protected(set) ?string $big_number;

    #[Validate('required_without:username')]
    public protected(set) ?NameServer $primary_ns;

    /**
     * @var list<NameServer>|null
     */
    #[Validate('nullable', 'array', 'max:5')]
    #[ValidateEach(NameServer::class)]
    public protected(set) ?array $nameservers;

    /**
     * @var list<string>|null
     */
    #[Validate('nullable', 'array')]
    #[ValidateEach('string', 'max:20')]
    public protected(set) ?array $tags;

    public function setDomain(?string $domain): static
    {
        $this->setValue('domain', $domain);

        return $this;
    }

    public function setPort(int|string $port): static
    {
        $this->setValue('port', $port);

        return $this;
    }
}
