<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use DateTimeImmutable;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;

/**
 * A data set with property types that a data set cannot hold.
 */
class BadTypes extends DataSet
{
    public protected(set) string|int $id;

    public protected(set) Protocol $protocol;

    public protected(set) ?DateTimeImmutable $created_at;

    /**
     * @var iterable<string>
     */
    public protected(set) iterable $items;

    public protected(set) ?self $parent;

    public protected(set) int|Protocol|null $port;
}
