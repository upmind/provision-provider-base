<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

use Upmind\ProvisionBase\Provider\BaseCategory;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;

/**
 * A category whose functions use data sets that the registry rejects.
 */
abstract class BrokenCategory extends BaseCategory
{
    public static function aboutCategory(): AboutData
    {
        return new AboutData([
            'name' => 'Broken Category',
            'description' => 'A category with data sets that have problems',
        ]);
    }

    abstract public function create(BadRules $params): Account;

    abstract public function getInfo(Mismatched $params): Account;

    abstract public function update(BadRules $params): Account;
}
