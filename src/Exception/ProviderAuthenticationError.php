<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Exception;

use Throwable;
use Upmind\ProvisionBase\Result\ErrorCode;

/**
 * The provider API rejected the credentials. Error code authentication_failed.
 */
class ProviderAuthenticationError extends ProviderHttpError
{
    public const MESSAGE = 'Provider API authentication failed';

    protected ErrorCode $errorCode = ErrorCode::AuthenticationFailed;

    protected array $errorFields = ['host' => null];

    public static function create(string $message = self::MESSAGE, ?Throwable $previous = null): self
    {
        return new self($message, $previous ? $previous->getCode() : 0, $previous);
    }
}
