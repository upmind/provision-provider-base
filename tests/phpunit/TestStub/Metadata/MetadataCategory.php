<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Metadata;

use Upmind\ProvisionBase\Provider\BaseCategory;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\Provider\DataSet\ResultData;
use Upmind\ProvisionBase\Registry\Metadata\Effect;
use Upmind\ProvisionBase\Registry\Metadata\Lifecycle;
use Upmind\ProvisionBase\Registry\Metadata\ProvisionFunction;
use Upmind\ProvisionBase\TestStub\TestDataSet;

abstract class MetadataCategory extends BaseCategory
{
    public static function aboutCategory(): AboutData
    {
        return new AboutData([
            'name' => 'Metadata Category',
            'description' => 'A category with function metadata',
        ]);
    }

    #[ProvisionFunction(
        effect: Effect::Write,
        lifecycle: Lifecycle::Setup,
        description: 'Create a service for a new order.',
    )]
    abstract public function create(TestDataSet $params): ResultData;

    #[ProvisionFunction(effect: Effect::Read, label: 'Get information')]
    abstract public function getInfo(TestDataSet $params): ResultData;

    abstract public function changePackage(TestDataSet $params): ResultData;

    #[ProvisionFunction(effect: Effect::Destructive, lifecycle: Lifecycle::Terminate)]
    abstract public function terminate(TestDataSet $params): ResultData;

    #[ProvisionFunction(effect: Effect::Write)]
    abstract public function grantReseller(TestDataSet $params): ResultData;
}
