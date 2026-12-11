<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\BaseCategory;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\Registry\Metadata\Effect;
use Upmind\ProvisionBase\Registry\Metadata\ProvisionFunction;
use Upmind\ProvisionBase\TestStub\TestDataSet;

/**
 * A category whose functions use data sets with declared properties.
 */
abstract class DeclaredCategory extends BaseCategory
{
    public static function aboutCategory(): AboutData
    {
        return new AboutData([
            'name' => 'Declared Category',
            'description' => 'A category with declared data sets',
        ]);
    }

    #[ProvisionFunction(effect: Effect::Write, description: 'Create an account.')]
    abstract public function create(Inferred $params): Account;

    abstract public function getInfo(TestDataSet $params): Account;
}
