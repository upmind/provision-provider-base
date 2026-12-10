<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Laravel\Validation\Rules;

use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * Attribute must pass one of the given type rules, e.g., `type:string,integer`.
 */
class Type
{
    /**
     * The type rules that the rule accepts as parameters.
     *
     * @var string[]
     */
    public const TYPES = ['string', 'integer', 'numeric', 'boolean', 'array'];

    /**
     * @param string $attribute Attribute name
     * @param mixed $value Attribute value
     * @param string[] $parameters Type rules
     * @param Validator $validator
     *
     * @throws InvalidArgumentException If a parameter is not a type rule
     */
    public function validateType($attribute, $value, $parameters, $validator): bool
    {
        if ($parameters === []) {
            throw new InvalidArgumentException('The type rule needs one type or more.');
        }

        if ($unknown = array_diff($parameters, self::TYPES)) {
            throw new InvalidArgumentException(sprintf(
                'The type rule does not accept %s. Use %s.',
                implode(', ', $unknown),
                implode(', ', self::TYPES)
            ));
        }

        foreach ($parameters as $type) {
            $passes = match ($type) {
                'string' => $validator->validateString($attribute, $value),
                'integer' => $validator->validateInteger($attribute, $value, []),
                'numeric' => $validator->validateNumeric($attribute, $value, []),
                'boolean' => $validator->validateBoolean($attribute, $value, []),
                default => $validator->validateArray($attribute, $value),
            };

            if ($passes) {
                return true;
            }
        }

        return false;
    }
}
