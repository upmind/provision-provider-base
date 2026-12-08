<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Exception;

use Throwable;
use Upmind\ProvisionBase\ConnectionErrorClassifier;
use Upmind\ProvisionBase\Result\ErrorCode;

/**
 * Exception representing a failed connection to a provider API during provision
 * function execution. Error code connection_error.
 */
class ProviderConnectionError extends ProvisionFunctionError
{
    public const MESSAGE = 'Provider API connection failed';

    protected ErrorCode $errorCode = ErrorCode::ConnectionError;

    protected array $errorFields = ['reason' => ConnectionErrorClassifier::REASON_NETWORK, 'host' => null];

    /**
     * @param string $reason One of the ConnectionErrorClassifier REASON_* constants
     */
    public static function create(
        string $message = self::MESSAGE,
        ?Throwable $previous = null,
        string $reason = ConnectionErrorClassifier::REASON_NETWORK,
        ?string $host = null
    ): self {
        $error = new self($message, $previous ? $previous->getCode() : 0, $previous);
        $error->errorFields = ['reason' => $reason, 'host' => $host];

        return $error;
    }

    /**
     * @param Throwable $e Exception thrown by the provision function
     * @param Throwable $connectionError Connection error in the chain of $e
     * @param string|null $message Error message, or null for the default
     */
    public static function fromConnectionError(
        Throwable $e,
        Throwable $connectionError,
        ?string $message = null
    ): self {
        $data = ConnectionErrorClassifier::getData($connectionError);

        $error = new self($message ?? self::MESSAGE, 0, $e);
        $error->errorFields = ['reason' => $data['reason'], 'host' => $data['host'] ?? null];
        $error->withDebug(['connection_error' => ConnectionErrorClassifier::getDebugData($connectionError)]);

        return $error;
    }
}
