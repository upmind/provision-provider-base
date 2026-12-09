<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Metadata;

/**
 * What a provision function does to the service.
 */
enum Effect: string
{
    /** The function changes nothing. */
    case Read = 'read';

    /** The function changes the service. The change can be undone or repeated. */
    case Write = 'write';

    /** The function makes a change that cannot be undone. */
    case Destructive = 'destructive';
}
