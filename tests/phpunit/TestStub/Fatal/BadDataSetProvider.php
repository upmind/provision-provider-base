<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Fatal;

use Upmind\ProvisionBase\Provider\Contract\ProviderInterface;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredCategory;
use Upmind\ProvisionBase\TestStub\Declared\Inferred;
use Upmind\ProvisionBase\TestStub\TestDataSet;

/**
 * PHP can load this class, but not the data set of its constructor.
 */
class BadDataSetProvider extends DeclaredCategory implements ProviderInterface
{
    public function __construct(BadDataSet $configuration)
    {
    }

    public static function aboutProvider(): AboutData
    {
        return new AboutData(['name' => 'Bad Data Set', 'description' => 'A provider with a data set PHP cannot load']);
    }

    public function create(Inferred $params): Account
    {
        return new Account([]);
    }

    public function getInfo(TestDataSet $params): Account
    {
        return new Account([]);
    }
}
