<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Exception;

use DateTimeInterface;
use Throwable;
use Upmind\ProvisionBase\Result\ErrorCode;

/**
 * The provider API is unavailable, e.g. for maintenance. Error code
 * provider_unavailable.
 */
class ProviderUnavailableError extends ProviderHttpError
{
    public const MESSAGE = 'Provider API unavailable';

    protected ErrorCode $errorCode = ErrorCode::ProviderUnavailable;

    protected array $errorFields = ['retry_after' => null, 'host' => null];

    /**
     * @param DateTimeInterface|null $retryAfter When the client can retry, if known
     */
    public static function create(
        string $message = self::MESSAGE,
        ?Throwable $previous = null,
        ?DateTimeInterface $retryAfter = null
    ): self {
        $error = new self($message, $previous ? $previous->getCode() : 0, $previous);
        $error->errorFields = self::retryAfterFields($retryAfter);

        return $error;
    }
}
