<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\TestStub\Declared;

enum Protocol: string
{
    case Ssh = 'ssh';
    case Ftp = 'ftp';
}
