<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Laravel;

use Exception;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Validation\Validator as LaravelValidator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\ServiceProvider as BaseProvider;
use League\ISO3166\ISO3166;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;
use Upmind\ProvisionBase\Laravel\Validation\Rules\CertificatePem;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\RuleParser;
use Upmind\ProvisionBase\Provider\DataSet\Validator as DataSetValidator;

/**
 * Provides additional validation rules useful for Providers
 */
class ValidationServiceProvider extends BaseProvider
{
    private ?Factory $validatorFactory = null;

    /**
     * Bootstrap services.
     *
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    public function boot(): void
    {
        $this->bootCustomRules();

        $this->bootDataSetValidatorResolver();
    }

    protected function bootCustomRules(): void
    {
        $this->bootAlphaScoreRule();

        $this->bootAlphaDashDotRule();

        $this->bootDomainNameRule();

        $this->bootInternationalPhoneRule();

        $this->bootCountryCodeRule();

        $this->bootStepRule();

        $this->bootTypeRule();

        $this->bootCertificatePemRule();

        $this->bootContainsRules();
    }

    /**
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    protected function bootDataSetValidatorResolver(): void
    {
        $factory = $this->getValidatorFactory();

        // Set Validator Factory for our DataSet classes.
        DataSet::setValidatorFactory($factory);

        $factory->resolver(function ($translator, $data, $rules, $messages, $customAttributes) use ($factory) {
            if (RuleParser::containsRule($rules, RuleParser::NESTED_DATA_SET_RULE)) {
                return new DataSetValidator($factory, $translator, $data, $rules, $messages, $customAttributes);
            }

            return new LaravelValidator($translator, $data, $rules, $messages, $customAttributes);
        });
    }

    protected function bootAlphaScoreRule(): void
    {
        $extension = function ($attribute, $value, $parameters, $validator) {
            return !preg_match('/[^\w]/', strval($value));
        };

        $factory = $this->getValidatorFactory();

        $message = 'This value must only contain letters, numbers and underscores.';

        $factory->extend('alpha_score', $extension, $message);
        $factory->extend('alpha-score', $extension, $message);
    }

    protected function bootAlphaDashDotRule(): void
    {
        $extension = function ($attribute, $value, $parameters, $validator) {
            return !preg_match('/[^\w\-\.]/', strval($value));
        };

        $factory = $this->getValidatorFactory();

        $message = 'This value must only contain letters, numbers, dashes, underscores and periods.';

        $factory->extend('alpha_dash_dot', $extension, $message);
        $factory->extend('alpha-dash-dot', $extension, $message);
    }

    protected function bootDomainNameRule(): void
    {
        $extension = function ($attribute, $value, $parameters, $validator) {
            /** @link https://stackoverflow.com/a/4694816/4741456 */
            return is_string($value)
                && preg_match('/^([a-z\d](-*[a-z\d])*)(\.([a-z\d](-*[a-z\d])*))+$/i', $value) //valid chars check
                && preg_match('/^.{3,253}$/', $value) //overall length check
                && preg_match('/^[^\.]{1,63}(\.[^\.]{1,63})*$/', $value); //length of each label
        };

        $factory = $this->getValidatorFactory();

        $message = 'This is not a valid domain name.';

        $factory->extend('domain-name', $extension, $message);
        $factory->extend('domain_name', $extension, $message);
    }

    /**
     * Provides the validation rule `international_phone` used to validate that phone number
     * inputs either conform to the provided country code (country code field specified
     * by argument to rule e.g., `international_phone:country_code`), or is in itself
     * a valid international phone number e.g., +44751587251 or +35921231234 from
     * which it is possible to parse out the international dialling code from the
     * rest of the phone number. The value must be a string or an integer.
     */
    protected function bootInternationalPhoneRule(): void
    {
        $extension = function ($attribute, $value, $parameters, $validator) {
            if (!is_string($value) && !is_int($value)) {
                return false;
            }

            $value = (string)$value;

            if (!empty($parameters[0])) {
                //validate phone number for the input country code
                $countryCode = Arr::get($validator->getData(), $parameters[0]);

                if (!$this->isValidPhoneForCountry($value, $countryCode) && !$this->manualCheckPhones($value)) {
                    return $this->failInternationalPhone(
                        $validator,
                        $attribute,
                        $this->makeReplacements('This is not a valid :COUNTRY_CODE phone number', [
                            'attribute' => $attribute,
                            'country_code' => is_scalar($countryCode) ? (string)$countryCode : '',
                        ])
                    );
                }

                return true;
            }

            //validate for a valid international phone number regardless of country

            if (!Str::startsWith($value, '+')) {
                return $this->failInternationalPhone(
                    $validator,
                    $attribute,
                    $this->makeReplacements('The phone number must begin with +{dialing code}', [
                        'attribute' => $attribute
                    ])
                );
            }

            return $this->isValidInternationalPhone($value) || $this->manualCheckPhones($value);
        };

        $factory = $this->getValidatorFactory();

        $factory->extend('international_phone', $extension, 'This is not a valid international phone number');
    }

    protected function bootCountryCodeRule(): void
    {
        $extension = function ($attribute, $value, $parameters, $validator) {
            if (!is_string($value)) {
                return false;
            }

            try {
                /**
                 * Accept "reserved" codes (deprecated / changed codes) which are not included in the ISO3166 library
                 *
                 * @link https://github.com/thephpleague/iso3166/issues/42
                 * @link https://en.wikipedia.org/wiki/ISO_3166-1_alpha-2#Transitional_reservations
                 */
                $reservedCodes = [
                    'AN',
                    'BU',
                    'CS',
                    'NT',
                    'SF',
                    'TP',
                    'UK',
                    'YU',
                    'ZR',
                    'XK', // Kosovo
                ];
                if (in_array(strtoupper($value), $reservedCodes)) {
                    return true;
                }

                $data = (new ISO3166())->alpha2($value);

                return true;
            } catch (Exception $e) {
                return false;
            }
        };

        $factory = $this->getValidatorFactory();

        $factory->extend('country_code', $extension, 'This is not a valid country code.');
    }

    protected function bootStepRule(): void
    {
        $factory = $this->getValidatorFactory();

        $factory->extend('step', 'Upmind\ProvisionBase\Laravel\Validation\Rules\Step@validateStep');
        $factory->replacer('step', 'Upmind\ProvisionBase\Laravel\Validation\Rules\Step@replaceStep');
    }

    /**
     * Provides the rule `type`. A value passes if it passes one of the given
     * type rules, e.g., `type:string,integer`.
     */
    protected function bootTypeRule(): void
    {
        $this->getValidatorFactory()->extend(
            'type',
            'Upmind\ProvisionBase\Laravel\Validation\Rules\Type@validateType',
            'The :attribute is not of a correct type.'
        );
    }

    /**
     * Provides the rules `contains_lower`, `contains_upper` and `contains_number`.
     * Each passes if a string value contains at least one character of the class.
     * The character classes match the Laravel Password rule.
     */
    protected function bootContainsRules(): void
    {
        $factory = $this->getValidatorFactory();

        $rules = [
            'contains_lower' => ['/\p{Ll}/u', 'The :attribute must contain at least one lowercase letter.'],
            'contains_upper' => ['/\p{Lu}/u', 'The :attribute must contain at least one uppercase letter.'],
            'contains_number' => ['/\pN/u', 'The :attribute must contain at least one number.'],
        ];

        foreach ($rules as $rule => [$pattern, $message]) {
            $factory->extend($rule, function ($attribute, $value) use ($pattern) {
                return is_string($value) && preg_match($pattern, $value) === 1;
            }, $message);
        }
    }

    protected function bootCertificatePemRule(): void
    {
        $factory = $this->getValidatorFactory();

        $factory->extend(
            'certificate_pem',
            CertificatePem::class,
            'The :attribute must be a certificate in PEM format'
        );
    }

    /**
     * Make the place-holder replacements on a message line.
     *
     * @see \Illuminate\Translation\Translator::makeReplacements()
     *
     * @param  string  $line
     * @param  array   $replace
     *
     * @return string
     */
    protected function makeReplacements($line, array $replace)
    {
        if (empty($replace)) {
            return $line;
        }

        $replace = $this->sortReplacements($replace);

        foreach ($replace as $key => $value) {
            $line = str_replace(
                [':' . $key, ':' . Str::upper($key), ':' . Str::ucfirst($key)],
                [$value, Str::upper($value), Str::ucfirst($value)],
                $line
            );
        }

        return $line;
    }

    /**
     * Sort the replacements array.
     *
     * @see \Illuminate\Translation\Translator::sortReplacements()
     *
     * @param  array  $replace
     *
     * @return array
     */
    protected function sortReplacements(array $replace)
    {
        return (new Collection($replace))->sortBy(function ($value, $key) {
            return mb_strlen($key) * -1;
        })->all();
    }

    /**
     * Fail the international_phone rule of the given attribute with the given
     * message. The validator records the failed rule.
     */
    private function failInternationalPhone(LaravelValidator $validator, string $attribute, string $message): bool
    {
        $validator->setCustomMessages([$attribute . '.international_phone' => $message]);

        return false;
    }

    /**
     * Determine whether the given value is a valid phone number for the given
     * country. A missing country, or one without phone numbers, never matches.
     *
     * @param mixed $country ISO 3166-1 alpha-2 code
     */
    private function isValidPhoneForCountry(string $value, $country): bool
    {
        $util = PhoneNumberUtil::getInstance();
        $region = is_string($country) ? strtoupper($country) : null;

        if (!in_array($region, $util->getSupportedRegions(), true)) {
            return false;
        }

        try {
            return $util->isValidNumberForRegion($util->parse($value, $region), $region);
        } catch (NumberParseException $e) {
            return false;
        }
    }

    /**
     * Determine whether the given value is a valid phone number in
     * international format, e.g. `+447400123456`.
     */
    private function isValidInternationalPhone(string $value): bool
    {
        $util = PhoneNumberUtil::getInstance();

        try {
            return $util->isValidNumber($util->parse($value, 'ZZ'));
        } catch (NumberParseException $e) {
            return false;
        }
    }

    private function manualCheckPhones(string $value): bool
    {
        //Morocco phone validation
        if (preg_match('/(\+212|0)\.?([ \-_\/]*)(\d[ \-_\/]*){9}/', $value)) {
            return true;
        }

        //Zimbabwe phone validation
        if (preg_match('/(\+263|0)\.?([ \-_\/]*)(\d[ \-_\/]*){9}/', $value)) {
            return true;
        }

        //Ivory Coast phone validation
        if (preg_match('/(\+225|0)\.?([ \-_\/]*)(\d[ \-_\/]*){10}/', $value)) {
            return true;
        }

        //Nigerian 91 Coast phone validation
        if (preg_match('/(\+234|0)91\.?([ \-_\/]*)(\d[ \-_\/]*){8}$/', $value)) {
            return true;
        }

        return false;
    }

    /**
     * @return \Illuminate\Validation\Factory
     * @throws \Illuminate\Contracts\Container\BindingResolutionException
     */
    private function getValidatorFactory(): Factory
    {
        if ($this->validatorFactory === null) {
            $this->validatorFactory = $this->app->make(Factory::class);
        }

        return $this->validatorFactory;
    }
}
