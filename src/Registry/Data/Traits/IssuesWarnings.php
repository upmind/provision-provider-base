<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Data\Traits;

use Illuminate\Support\Facades\App;
use Upmind\ProvisionBase\Registry\Registry;

trait IssuesWarnings
{
    protected function warning(string $text): void
    {
        Registry::getLogger()?->warning('Provision registry: ' . $text);

        if (App::getFacadeRoot() !== null && App::runningInConsole()) {
            printf("WARNING: %s\n", $text);
        }
    }
}
