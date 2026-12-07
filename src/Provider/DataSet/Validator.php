<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Provider\DataSet;

use Illuminate\Contracts\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\Validator as LaravelValidator;
use Upmind\ProvisionBase\Laravel\Validation\ErrorCodes;

class Validator extends LaravelValidator
{
    /**
     * @var \Illuminate\Validation\Factory
     */
    protected $factory;

    /**
     * Error codes of the nested validators, keyed by field name with prefix.
     *
     * @var array<string,string[]>
     */
    protected $nestedErrorCodes = [];

    /**
     * Create a new Validator instance.
     *
     * @param  \Illuminate\Contracts\Translation\Translator  $translator
     * @param  array  $data
     * @param  array  $rules
     * @param  array  $messages
     * @param  array  $customAttributes
     * @return void
     */
    public function __construct(
        Factory $factory,
        Translator $translator,
        array $data,
        array $rules,
        array $messages = [],
        array $customAttributes = []
    ) {
        $this->factory = $factory;

        $rules = RuleParser::expandWildcardRules($rules, $data);

        foreach (array_keys($rules) as $fieldName) {
            if (!isset($rules[$fieldName])) {
                continue;
            }

            $fieldRules = RuleParser::explodeRules($rules[$fieldName]);
            if (in_array(RuleParser::NESTED_DATA_SET_RULE, $fieldRules)) {
                // remove nested data set rule
                $rules[$fieldName] = array_diff($fieldRules, [RuleParser::NESTED_DATA_SET_RULE]);

                // split nested data + rules into a separate nested validator
                $rules = $this->addNestedValidator(
                    $fieldName,
                    $data,
                    $rules,
                    $messages,
                    $customAttributes
                );
            }
        }

        parent::__construct($translator, $data, $rules, $messages, $customAttributes);
    }

    /**
     * Get the error codes of each field that failed. Call this after the
     * validator has run.
     *
     * @see ErrorCodes
     *
     * @return array<string,string[]>
     */
    public function errorCodes(): array
    {
        return array_merge(
            ErrorCodes::fromFailedRules($this->failed(), $this->getRules(), $this->getData()),
            $this->nestedErrorCodes
        );
    }

    /**
     * Split nested rules + data under the given fieldName into an "after" validator,
     * then return a new rule set for the main validator.
     *
     * @param  string $fieldName
     * @param  array  $data
     * @param  array  $rules
     * @param  array  $messages
     * @param  array  $customAttributes
     *
     * @return array  $rules New rule set, excluding those being validated in the nested validator
     */
    protected function addNestedValidator(
        string $fieldName,
        array $data,
        array $rules,
        array $messages,
        array $customAttributes
    ): array {
        $nestedRules = RuleParser::filterNestedItems($rules, $fieldName);

        if (is_array($nestedData = data_get($data, $fieldName))) {
            $nestedMessages =  RuleParser::filterNestedItems($messages, $fieldName);
            $nestedCustomAttributes = RuleParser::filterNestedItems($customAttributes, $fieldName);

            $nestedValidator = $this->factory->make(
                $nestedData,
                RuleParser::unprefixFieldKeys($nestedRules, $fieldName),
                RuleParser::unprefixFieldKeys($nestedMessages, $fieldName),
                RuleParser::unprefixFieldKeys($nestedCustomAttributes, $fieldName)
            );

            $this->after(function (self $parentValidator) use ($nestedValidator, $fieldName) {
                $nestedErrors = RuleParser::prefixFieldKeys(
                    $nestedValidator->errors()->toArray(),
                    $fieldName
                );

                $parentValidator->errors()->merge($nestedErrors);

                $parentValidator->failedRules = array_merge(
                    $parentValidator->failedRules,
                    RuleParser::prefixFieldKeys($nestedValidator->failed(), $fieldName)
                );

                // The parent does not have the nested rules, so only the
                // nested validator can find the variant of a size rule.
                $parentValidator->nestedErrorCodes = array_merge(
                    $parentValidator->nestedErrorCodes,
                    RuleParser::prefixFieldKeys(
                        ErrorCodes::fromValidator($nestedValidator),
                        $fieldName
                    )
                );
            });
        }

        // remove nested rules from main validator
        return array_diff_key($rules, $nestedRules);
    }
}
