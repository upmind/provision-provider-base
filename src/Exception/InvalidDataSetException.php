<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Exception;

use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as LaravelValidator;
use InvalidArgumentException;
use Upmind\ProvisionBase\Exception\Contract\ProvisionException;
use Upmind\ProvisionBase\Laravel\Validation\ErrorCodes;

/**
 * The given data failed to pass the validation rules for this type of dataset
 */
class InvalidDataSetException extends InvalidArgumentException implements ProvisionException
{
    /**
     * Optional error key prefix.
     *
     * @var string|null
     */
    protected $errorPrefix;

    /**
     * @param ValidationException $validationException
     */
    protected $validationException;

    public function __construct(ValidationException $validationException, ?string $message = null)
    {
        $this->validationException = $validationException;

        parent::__construct($message ?: $validationException->getMessage(), 0, $validationException);
    }

    /**
     * @return static
     */
    public function setErrorPrefix(?string $prefix)
    {
        $this->errorPrefix = $prefix ?: null;

        return $this;
    }

    /**
     * @return array<string,string[]>
     */
    public function errors(): array
    {
        return $this->withErrorPrefix($this->validationException->errors());
    }

    /**
     * Get the error codes of each field that failed, e.g. `min.string`.
     *
     * @see ErrorCodes
     *
     * @return array<string,string[]>
     */
    public function errorCodes(): array
    {
        $validator = $this->validationException->validator;

        if ($validator instanceof LaravelValidator) {
            return $this->withErrorPrefix(ErrorCodes::fromValidator($validator));
        }

        return [];
    }

    /**
     * @param array<string,string[]> $errors
     *
     * @return array<string,string[]>
     */
    private function withErrorPrefix(array $errors): array
    {
        $prefix = isset($this->errorPrefix)
            ? rtrim($this->errorPrefix, '.')
            : null;

        if (empty($prefix)) {
            return $errors;
        }

        return collect($errors)
            ->mapWithKeys(function ($error, $key) use ($prefix) {
                return [
                    sprintf('%s.%s', $prefix, ltrim((string)$key, '.')) => $error
                ];
            })
            ->all();
    }
}
