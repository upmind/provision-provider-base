<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\Contract\ProviderInterface;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\Registry\Metadata\Unsupported;
use Upmind\ProvisionBase\TestStub\TestDataSet;

class DeclaredProvider extends DeclaredCategory implements ProviderInterface
{
    // @phpstan-ignore-next-line Unused parameter keeps the expected signature.
    public function __construct(Inferred $configuration)
    {
    }

    public static function aboutProvider(): AboutData
    {
        return new AboutData([
            'name' => 'Declared Provider',
            'description' => 'A provider with declared data sets',
        ]);
    }

    public function create(Inferred $params): Account
    {
        return new Account(['username' => $params->username, 'port' => $params->port]);
    }

    #[Unsupported('This provider cannot read an account.')]
    public function getInfo(TestDataSet $params): Account
    {
        return new Account([]);
    }
}
