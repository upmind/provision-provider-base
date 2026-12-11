<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Exception;

use DateTimeInterface;
use Throwable;
use Upmind\ProvisionBase\HttpErrorClassifier;
use Upmind\ProvisionBase\Result\ErrorCode;

/**
 * Exception representing a provider API HTTP error with a system error code.
 */
abstract class ProviderHttpError extends ProvisionFunctionError
{
    /**
     * Default error message.
     */
    public const MESSAGE = 'Provider API error';

    /**
     * Create the error for the given HTTP error: rate limit, unavailable or
     * authentication.
     *
     * @param Throwable $e Exception thrown by the provision function
     * @param Throwable $httpError HTTP error in the chain of $e, with an error code
     * @param string|null $message Error message, or null for the default of the error class
     */
    final public static function fromHttpError(Throwable $e, Throwable $httpError, ?string $message = null): self
    {
        $class = match (HttpErrorClassifier::getErrorCode($httpError)) {
            ErrorCode::RateLimited => ProviderRateLimitError::class,
            ErrorCode::ProviderUnavailable => ProviderUnavailableError::class,
            ErrorCode::AuthenticationFailed => ProviderAuthenticationError::class,
            default => throw new \InvalidArgumentException('The HTTP error has no error code'),
        };

        $error = new $class($message ?? $class::MESSAGE, 0, $e);
        $error->errorFields = HttpErrorClassifier::getFields($httpError);
        $error->withDebug(['http_error' => HttpErrorClassifier::getDebugData($httpError)]);

        return $error;
    }

    /**
     * @return array{retry_after: string|null, host: null}
     */
    protected static function retryAfterFields(?DateTimeInterface $retryAfter): array
    {
        return [
            'retry_after' => $retryAfter
                ? \DateTimeImmutable::createFromInterface($retryAfter)
                    ->setTimezone(new \DateTimeZone('UTC'))
                    ->format('Y-m-d\TH:i:s\Z')
                : null,
            'host' => null,
        ];
    }
}
