<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\FieldOptions;
use Upmind\ProvisionBase\Provider\DataSet\Option;
use Upmind\ProvisionBase\Provider\DataSet\Validate;
use Upmind\ProvisionBase\Provider\DataSet\ValidateEach;

/**
 * A data set whose property types give most of its rules.
 */
class Inferred extends DataSet
{
    public protected(set) string $username;

    public protected(set) ?string $domain;

    #[Validate('min:1', 'max:65535')]
    public protected(set) int $port;

    public protected(set) ?float $disk_gb;

    public protected(set) bool $sandbox;

    #[Validate('accepted')]
    public protected(set) bool $terms;

    /**
     * @var list<string>
     */
    #[Validate('present')]
    #[ValidateEach('string')]
    public protected(set) array $tags;

    #[Validate('required_with:domain', 'max:10')]
    public protected(set) ?string $zone;

    public protected(set) string|int $customer_id;

    public protected(set) string|int|null $reference;

    public protected(set) NameServer $primary_ns;

    public protected(set) ?NameServer $secondary_ns;

    /**
     * @var mixed
     */
    public $note;

    #[FieldOptions('monthly', new Option('4wd', '4-Wheel Drive'))]
    public protected(set) string $plan;

    #[FieldOptions('ssh', 'ftp', 'TLSv1.2')]
    public protected(set) ?string $protocol;

    /**
     * @var list<string>|null
     */
    #[Validate('max:2')]
    #[FieldOptions('read', 'write')]
    public protected(set) ?array $permissions;

    #[FieldOptions(new Option(1, 'One'), new Option(2, 'Two'))]
    public protected(set) ?int $level;

    #[Validate('in:a,b')]
    public protected(set) ?string $letter;

    /**
     * @var list<int>|null
     */
    #[ValidateEach('integer', 'min:1')]
    public protected(set) ?array $ports;

    /**
     * @var list<string>|null
     */
    #[ValidateEach('string', 'numeric')]
    public protected(set) ?array $amounts;

    /**
     * @var list<bool|null>|null
     */
    #[ValidateEach('nullable', 'boolean')]
    public protected(set) ?array $flags;
}
