<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Metadata;

/**
 * The stage of the service lifecycle that a provision function does.
 */
enum Lifecycle: string
{
    /** First provisioning of an order, e.g., create, register or transfer. */
    case Setup = 'setup';

    case Renew = 'renew';

    /** Upgrade or downgrade. */
    case Change = 'change';

    case Suspend = 'suspend';

    case Unsuspend = 'unsuspend';

    case Terminate = 'terminate';
}
