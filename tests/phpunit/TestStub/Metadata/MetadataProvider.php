<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Metadata;

use LogicException;
use Upmind\ProvisionBase\Provider\Contract\ProviderInterface;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\Provider\DataSet\ResultData;
use Upmind\ProvisionBase\Registry\Metadata\Unsupported;
use Upmind\ProvisionBase\TestStub\TestDataSet;

class MetadataProvider extends MetadataCategory implements ProviderInterface
{
    // @phpstan-ignore-next-line Unused parameter keeps the expected signature.
    public function __construct(TestDataSet $configuration)
    {
    }

    public static function aboutProvider(): AboutData
    {
        return new AboutData([
            'name' => 'Metadata Provider',
            'description' => 'A provider with unsupported functions',
        ]);
    }

    public function create(TestDataSet $params): ResultData
    {
        return ResultData::create()->setMessage('Created');
    }

    public function getInfo(TestDataSet $params): ResultData
    {
        return ResultData::create();
    }

    #[Unsupported]
    public function changePackage(TestDataSet $params): ResultData
    {
        throw new LogicException('The job must not call an unsupported function');
    }

    public function terminate(TestDataSet $params): ResultData
    {
        return ResultData::create();
    }

    #[Unsupported('This provider has no reseller accounts.')]
    public function grantReseller(TestDataSet $params): ResultData
    {
        throw new LogicException('The job must not call an unsupported function');
    }
}
