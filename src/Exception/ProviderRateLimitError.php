<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Exception;

use DateTimeInterface;
use Throwable;
use Upmind\ProvisionBase\Result\ErrorCode;

/**
 * The provider API rejected the request because of a rate limit. Error code
 * rate_limited.
 */
class ProviderRateLimitError extends ProviderHttpError
{
    public const MESSAGE = 'Provider API rate limit reached';

    protected ErrorCode $errorCode = ErrorCode::RateLimited;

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
