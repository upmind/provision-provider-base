<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Result;

use InvalidArgumentException;
use JsonSerializable;
use Throwable;

/**
 * Immutable result of a provision function.
 *
 * Use ResultFactory to create instances. The factory normalises the values.
 */
final class Result implements JsonSerializable
{
    /**
     * @var string
     */
    public const STATUS_OK = 'ok';

    /**
     * @var string
     */
    public const STATUS_ERROR = 'error';

    /**
     * @param string $status Result status: ok or error
     * @param string $message User-friendly message
     * @param array|null $data Result data. Only an ok result has data.
     * @param array|null $debug Debug data
     * @param Throwable|null $exception Encountered exception. JSON output excludes it.
     * @param array|null $error Result error: code, the fields of the code and data.
     *  Only an error result has an error, and it must have one.
     *
     * @throws InvalidArgumentException If the status is not ok or error, or the
     *  data or error do not match the status
     */
    public function __construct(
        private readonly string $status,
        private readonly string $message,
        private readonly ?array $data = null,
        private readonly ?array $debug = null,
        private readonly ?Throwable $exception = null,
        private readonly ?array $error = null
    ) {
        if (!in_array($status, [self::STATUS_OK, self::STATUS_ERROR], true)) {
            throw new InvalidArgumentException(sprintf('Invalid result status: %s', $status));
        }

        if ($status === self::STATUS_OK && $error !== null) {
            throw new InvalidArgumentException('An ok result cannot have an error');
        }

        if ($status === self::STATUS_ERROR) {
            if (!is_string($error['code'] ?? null) || $error['code'] === '') {
                throw new InvalidArgumentException('An error result must have an error code');
            }

            if ($data !== null) {
                throw new InvalidArgumentException('An error result cannot have data; use error data');
            }
        }
    }

    /**
     * Return a copy with the given debug value set.
     */
    public function withDebugValue(string $key, mixed $value): self
    {
        $debug = $this->debug ?? [];
        $debug[$key] = $value;

        return new self($this->status, $this->message, $this->data, $debug, $this->exception, $this->error);
    }

    /**
     * Did the function execute successfully?
     */
    public function isOk(): bool
    {
        return $this->status === self::STATUS_OK;
    }

    /**
     * Did the function execute unsuccessfully?
     */
    public function isError(): bool
    {
        return $this->status === self::STATUS_ERROR;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getData(): ?array
    {
        return $this->data;
    }

    public function getDebug(): ?array
    {
        return $this->debug;
    }

    /**
     * Get the result error: code, the fields of the code and data. Null for an
     * ok result.
     */
    public function getError(): ?array
    {
        return $this->error;
    }

    /**
     * Get the error code: an ErrorCode value for a system error. Null for an ok
     * result.
     */
    public function getErrorCode(): ?string
    {
        return $this->error['code'] ?? null;
    }

    public function getErrorId(): ?string
    {
        return $this->debug['error_id'] ?? null;
    }

    public function getException(): ?Throwable
    {
        return $this->exception;
    }

    /**
     * @return array Result status, message, data, error and debug
     */
    public function getOutput(): array
    {
        return [
            'status' => $this->status,
            'message' => $this->message,
            'data' => $this->data,
            'error' => $this->error,
            'debug' => $this->debug,
        ];
    }

    /**
     * Encode non-empty data, error, error.data, debug and debug.data as JSON
     * objects.
     */
    public function jsonSerialize(): array
    {
        $output = $this->getOutput();

        foreach (['error', 'debug'] as $key) {
            if (!empty($output[$key]['data'])) {
                $output[$key]['data'] = (object)$output[$key]['data'];
            }
        }

        foreach (['data', 'error', 'debug'] as $key) {
            if (!empty($output[$key])) {
                $output[$key] = (object)$output[$key];
            }
        }

        return $output;
    }

    public function __debugInfo(): array
    {
        return $this->jsonSerialize();
    }
}
