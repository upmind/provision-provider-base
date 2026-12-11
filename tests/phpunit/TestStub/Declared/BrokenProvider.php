<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\Contract\ProviderInterface;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\TestStub\TestDataSet;

/**
 * A provider of a good category whose configuration data set the registry
 * rejects.
 */
class BrokenProvider extends DeclaredCategory implements ProviderInterface
{
    // @phpstan-ignore-next-line Unused parameter keeps the expected signature.
    public function __construct(BadRules $configuration)
    {
    }

    public static function aboutProvider(): AboutData
    {
        return new AboutData([
            'name' => 'Broken Provider',
            'description' => 'A provider with a configuration that has problems',
        ]);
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
