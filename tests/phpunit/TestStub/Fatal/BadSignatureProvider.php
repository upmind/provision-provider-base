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
 * PHP cannot load this class: create() does not agree with the category.
 */
class BadSignatureProvider extends DeclaredCategory implements ProviderInterface
{
    public function __construct(Inferred $configuration)
    {
    }

    public static function aboutProvider(): AboutData
    {
        return new AboutData(['name' => 'Bad Signature', 'description' => 'A provider with a different create()']);
    }

    public function create(Account $params): Account
    {
        return new Account([]);
    }

    public function getInfo(TestDataSet $params): Account
    {
        return new Account([]);
    }
}
