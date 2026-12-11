<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Exception;

use Illuminate\Contracts\Support\Arrayable;
use Throwable;
use Upmind\ProvisionBase\Result\ErrorCode;
use Upmind\ProvisionBase\Result\Result;
use Upmind\ProvisionBase\Result\ResultFactory;

/**
 * Exception representing a runtime error encountered during provision function execution.
 *
 * The error code is provider_error. A subclass can set another code and its
 * fields.
 */
class ProvisionFunctionError extends ProviderJobError
{
    /**
     * Error code.
     */
    protected ErrorCode $errorCode = ErrorCode::ProviderError;

    /**
     * The fields of the error code.
     *
     * @var array<string,mixed>
     */
    protected array $errorFields = [];

    /**
     * Error data: context for the humans who handle the error.
     *
     * @var array
     */
    protected $data;

    /**
     * Error debug data.
     *
     * @var array
     */
    protected $debug;

    public static function create(string $message, ?Throwable $previous = null): self
    {
        return new self($message, $previous ? $previous->getCode() : 0, $previous);
    }

    /**
     * Create a provider_internal_error for an unhandled exception in provider code.
     */
    public static function internal(Throwable $previous): self
    {
        $error = new self('Internal provision provider error', (int)$previous->getCode(), $previous);
        $error->errorCode = ErrorCode::ProviderInternalError;

        return $error;
    }

    public function getErrorCode(): ErrorCode
    {
        return $this->errorCode;
    }

    /**
     * @return array<string,mixed>
     */
    public function getErrorFields(): array
    {
        return $this->errorFields;
    }

    public function withData($data = []): self
    {
        if ($data instanceof Arrayable) {
            $data = $data->toArray();
        }

        $this->data = is_array($data) ? $data : [];
        return $this;
    }

    public function getData(): array
    {
        return $this->data ?? [];
    }

    public function withDebug($debug = []): self
    {
        if ($debug instanceof Arrayable) {
            $debug = $debug->toArray();
        }

        $this->debug = is_array($debug) ? $debug : [];
        return $this;
    }

    public function getDebug(): array
    {
        return $this->debug ?? [];
    }

    /**
     * Create an error provision result from this exception.
     */
    final public function toProvisionResult(): Result
    {
        return ResultFactory::fromFunctionError($this);
    }
}
