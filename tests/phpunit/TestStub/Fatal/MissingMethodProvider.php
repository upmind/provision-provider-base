<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Fatal;

use Upmind\ProvisionBase\Provider\Contract\ProviderInterface;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredCategory;
use Upmind\ProvisionBase\TestStub\Declared\Inferred;

/**
 * PHP cannot load this class: it does not declare getInfo().
 */
class MissingMethodProvider extends DeclaredCategory implements ProviderInterface
{
    public function __construct(Inferred $configuration)
    {
    }

    public static function aboutProvider(): AboutData
    {
        return new AboutData(['name' => 'Missing Method', 'description' => 'A provider without getInfo()']);
    }

    public function create(Inferred $params): Account
    {
        return new Account([]);
    }
}
