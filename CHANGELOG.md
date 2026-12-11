# Changelog

All notable changes to the package will be documented in this file.

## Unreleased

- Require PHP 8.4; support PHP 8.4, 8.5 and 8.6
- Require Laravel 13 (`illuminate/*` ^13.0)
- Require `guzzlehttp/guzzle` ^8.0
- Require `league/iso3166` ^4.0 and `psr/log` ^3.0
- Update dev dependencies to `phpstan/phpstan` ^2.0 and `phpunit/phpunit` ^12.0 || ^13.0
- Update `Provider::unsetInstance()` and `ClassRegister::__sleep()` to set the property to null instead of unsetting it
- Remove deprecated AttributeQuery classes and the `provision_attribute_query` validation rule
- Remove Guzzle stack history & request debug data (which use history)
- Remove `$debugLog` argument from `BaseCategory::getGuzzleHandlerStack()`
- Update `BaseCategory::getLogger()` to return a NullLogger when no logger is set
- Add `DataSet::setValidatorFactory()` and `DataSet::getValidatorFactory()`; use the
  injected validator factory instead of the Validator facade
- Update FormFactory to cast `min`/`max` rule values to int or float
- Update FormField::typeShouldBePassword() to match private key and passphrase
  field names, e.g., `client_private_key` and `key_passphrase`
  - Text fields with these names now render as `input_password`
- Add `DataSetInterface`, which declares the `DataSet` constructor signature
- Remove the `$autoValidation` argument from `DataSet::__construct()` and `DataSet::create()`
  - Call `autoValidation(false)` on the instance to disable auto-validation
  - Subclass constructors must match `__construct($values = [])`
- Replace `Result`, `ProviderResult` and `ResultInterface` with one immutable, final `Result` DTO
- Add `ResultFactory` to create results and add debug data
  - It replaces the `ProviderResult` constructor, `create*()` methods and `with*()` mutators
  - `fromJson()` throws `JsonException` or `InvalidArgumentException` for invalid input
- Fix `ProviderJob::execute()` for provision functions that return an array, and stop it
  hiding unexpected exceptions
- Fix `international_phone` without a country argument accepting any value that starts with `+`
- Update `international_phone` to fail as a rule, so `Validator::failed()` reports it
- Update `international_phone` with a country argument to accept country `XK` (Kosovo)
- Update the data set validator to report nested data set failures in `Validator::failed()`
- Run the validation conformance cases of `upmind/provision-validation-conformance` in PHPUnit
- Add `SupportedRules`; `RuleParser::expand()` throws `UnsupportedValidationRule` for any rule outside the allowlist
  - Block rules which query a database, do DNS lookups, read the authenticated user or inspect uploaded files
- Add `contains_lower`, `contains_upper` and `contains_number` validation rules
- Update `SupportedRules` to allow every Laravel rule which needs only the input data: 75 more
  rules, e.g. `required_unless`, `between`, `after`, `uuid` and `distinct`
- Require `ramsey/uuid` and `symfony/uid`, which the `uuid` and `ulid` rules need
- Allow the `dns` parameter of the `email` rule
- Add `ErrorCodes`: the error code of each failed validation rule, e.g. `min.string`
  - Add `InvalidDataSetException::errorCodes()` and `DataSet\Validator::errorCodes()`
- Require `upmind/provision-validation-conformance` 2.0.3; the conformance cases check error codes
- Require `illuminate/validation` ^13.45: it changed `not_in` and `doesnt_contain`, and the
  conformance cases follow it
- Update `ErrorCodes` to give each code once for a field
- Update `DataSet` to throw `LogicException` when the validator factory makes a validator
  which is not a Laravel validator; `InvalidDataSetException::errorCodes()` throws it too
- Update `international_phone` to read a string or an integer, and `country_code` to read a
  string. Each other type fails; an array or a null no longer throws `TypeError`
- Remove the `propaganistas/laravel-phone` dependency; `international_phone` uses
  `giggsey/libphonenumber-for-php-lite` directly
  - This package no longer registers the `phone` rule or the `phone()` helper. Require
    `propaganistas/laravel-phone` directly if you use them
- Add `ConnectionErrorClassifier` and `ProviderConnectionError`
  - `ProviderJob` renders provider API connection, timeout and SSL errors as
    `Provider API connection failed`
  - Result data `connection_error` has the `reason` and `host`; debug data has the details
  - Detects PSR-18 network exceptions (incl. Guzzle 7 and 8), Guzzle 8 timeouts,
    Guzzle 6/7 cURL connection errnos and SoapFault transport faults, also when wrapped
- Add `CategoryRegisterInterface` and `ProviderRegisterInterface`
  - `Registry`, `Provider`, `FunctionRegister` and console commands now type hint these
    interfaces instead of the concrete register classes
- Add function metadata in `Upmind\ProvisionBase\Registry\Metadata`
  - `#[ProvisionFunction]` on a category method sets `effect`, `lifecycle`, `label` and `description`
  - `FunctionRegister` has `getMetadata()`, `getLabel()`, `getDescription()`, `getEffect()` and `getLifecycle()`
  - `Label::fromIdentifier()` makes the default label from the function name
- Add `#[Unsupported]` for a provider method
  - `ProviderRegisterInterface` has `getUnsupportedFunctions()` and `supportsFunction()`
  - A job for an unsupported function returns the error "Operation not supported" and does not call the method
- Add data sets with declared properties
  - A field is a `public protected(set)` property with the `#[Validate]` attribute
  - An assignment to a declared property throws `Error`
  - `#[ValidateEach]` gives the rules or the data set class of each array item
  - A property with a data set type is a nested data set
  - `DataSet::rules()` is no longer abstract. A class with a `rules()` method works as before
- Convert the values of declared `bool`, `int` and `float` properties to the declared type
  - Validation uses the values as sent. `raw()` returns the values as sent
  - `toArray()` returns the converted values, for a data set with declared properties only
  - Each nested data set gives its own array: a data set with a `rules()` method gives the converted values of a
    nested data set with declared properties
  - An empty string is null for a nullable property whose type is not `string`
  - The first `string`, `integer`, `numeric` or `boolean` rule of `#[ValidateEach]` gives the type of each
    array item, e.g., `integer` converts `"80"` to `80`
- Add `TypeCheck`, which reports a property that is not nullable whose rules accept a null or absent value
  - It also reports a property with an attribute that is not public, a `private(set)` property, a
    default value and an attribute on a class with a `rules()` method
  - It also reports a type that a data set cannot hold, e.g., an enum or a class that is not a data set
  - It also reports a data set that contains its own class
  - It also reports a property hook, a field with the name of a parent class property, a rule that is not
    supported, rules with `|` in one argument, and a `ValidateEach` with no rules or with two data set classes
  - It also reads a data set with a `rules()` method and the data sets that it nests, and reports a public
    property that hides a field
  - `RegistryError` has one problem on each line
  - An attribute that PHP cannot make throws `LogicException` with the class and the property
  - The registry throws `RegistryError` for such a data set
- Add `#[Field]` and `#[DataSetInfo]` metadata for fields and data sets
  - `DataSetRegister` has `getFields()`, `getField()`, `getMetadata()`, `getLabel()` and `getDescription()`
  - `#[Field(sensitive: true)]` marks a sensitive value, e.g., a password. `FieldRegister` has `isSensitive()`
- Infer rules from the type of a declared property
  - A type that is not nullable gives `required`. A nullable type gives `nullable`
  - `string`, `bool`, `int`, `float` and `array` give `string`, `boolean`, `integer`, `numeric` and `array`
  - A rule of `#[Validate]` that does the same job replaces the inferred rule, e.g., `present` or `list`
  - A `bool` property always has `boolean`. `accepted`, `declined`, `accepted_if` and `declined_if` add to it
- Add `#[FieldOptions]`, which gives the `in` rule of a field and a label for each value
  - Each argument is a value or an `Option` with a value and a label
  - Add `FieldRegister::getOptions()`. A field with an `in` rule has options with default labels
- Remove `ResultData::rules()`. `DataSet::rules()` gives the same default
- Add `EmptyResult`, the return data set of a function with no return values
- Fix `isset()` on a data set value that is null: it now gives `false`, as for a PHP property or array key
  - This applies to `isset($data->key)` and `isset($data['key'])`. `has()` still gives `true` for a null value
- Check each category and provider, with its data sets, in its own bind
  - `RegistryError` names the category or provider and lists the problems of all its data sets.
    `getProblems()` and `getBind()` return them
  - The registry writes each problem, and each warning, to the application log
  - A provider with a problem does not stay in its category. Add `CategoryRegisterInterface::removeProvider()`
- Add the environment variable `PROVISION_BIND_ERRORS`. With the value `skip`, the registry logs a bind
  error and does not register the class
  - Add `Registry::getSkippedBinds()`. The `upmind:provision:summary` command lists the skipped classes
    with their problems, and fails if there is one
  - In this mode the registry loads each class of a bind in a child PHP process first. A class that PHP
    cannot load, for example one without an abstract method of its category, is a bind error and no
    longer ends the process. Add `ClassLoadCheck` and `Registry::getClassLoadCheck()`
  - The registry keeps the classes that passed in the file `bootstrap/cache/provision-class-check.json`.
    An entry is valid while the files of the class keep their content.
    `upmind:provision:clear` deletes the file. Add `ClassLoadCache`
  - Add the dependency `symfony/process`
- Say which bind was in progress when a PHP fatal error ends the process. The registry writes the bind
  and the `upmind:provision:summary` command to the application log. A console command also prints
  them to the error output
- Update `upmind:provision:cache` to build the registry before it replaces the cache. A bind error
  no longer clears the cache

## v4.3.4 - 2025-12-22

- Fix FormField::determineNumericDataType() evaluation of step rule

## v4.3.3 - 2025-12-01

- Fix FormElement::validationRules() return type error when property is uninitialised

## v4.3.2 - 2025-12-01

- Update FormField::normalizeOptions() to cast values to strings to align with TYPE_SELECT data type

## v4.3.1 - 2025-07-15

- Update FormField::determineNumericDataType() to accept null value for attributes to avoid type error

## v4.3.0 - 2025-06-10

- Broaden PHP version support
- Broaden Laravel version support
- Add PHPUnit tests; tweaks to improve testability

## v4.2.2 - 2025-01-21

- Add `XK` (Kosovo) to the list of reserved countries in the `country_code` validation rule

## v4.2.1 - 2024-10-31

- Fix `certificate_pem` validation rule to also work with 76 character lines of base64

## v4.2.0 - 2024-08-19

- Dispatch event upon registry cache if content has changed

## v4.1.0 - 2024-04-16

- Ignore and deprecate `$debugLog` argument in `BaseCategory::getGuzzleHandlerStack()`

## v4.0.1 - 2024-02-27

- Fix RuleParser issue with Rule expected to be a string, while a class or callback
  might be provided, when a Laravel application is loaded

## v4.0 - 2024-02-13

- Update minimum PHP version to 8.1 and minimum Laravel version to 10.0
  - Update dependencies accordingly
  - Improve various return types + constructor safety accordingly
- Remove Provider Storage filesystem adapter + related code
- Remove deprecated HtmlField + related code
- Deprecate AttributeQuery classes

## v3.7.3 - 2025-01-21

- Add `XK` (Kosovo) to the list of reserved countries in the `country_code` validation rule

## v3.7.2 - 2024-10-31

- Fix `certificate_pem` validation rule to also work with 76 character lines of base64

## v3.7.1 - 2024-02-27

- Fix RuleParser issue with Rule expected to be a string, while a class or callback
  might be provided, when a Laravel application is loaded

## v3.7.0 - 2023-04-05

- Add SystemInfo dataset to contain system/environment/runtime metadata e.g., `outgoing_ips`
  and inject into all Provider instances in ProviderFactory (closes #8)

## v3.6.1 - 2023-02-24

- Update OptionData rules allow empty label

## v3.6 - 2023-02-24

- Add new Helper methods
  - Helper::buildUrl()
  - Helper::urlAppendQuery()

## v3.5.3 - 2023-02-24

- Update OptionData rules allow empty label

## v3.5.2 - 2022-11-09

- Add missing deprecation flag to Rules::toHtmlFields()

## v3.5.1 - 2022-11-09

- Remove unnecessary FormFactory::createField() strtolower() to fix issues with
  case sensitive `in:` rule arguments

## v3.5.0 - 2022-11-08

- Update RuleParser
  - Fix parseRule() returned arguments when rule arguments are missing
  - Add new methods including getRuleArguments(), containsAnyRule() and
    getFieldPrefix()
  - Update filterNestedItems() to support optionally also returning the rules of
    the parent
- Add Html Form classes which improve the semantic HTML field representation of
  more complicated validation rule sets such as those containing variable length
  arrays or nested/multi-assoc fields
  - FormFactory
  - Form
  - FormElement
  - FormGroup
  - FormField
- Deprecate HtmlField

## v3.4.0 - 2022-10-21

Update BaseCategory Guzzle stack
  - Record a history of requests/responses in $this->guzzleHistory
  - Add getLastGuzzleRequestDebug() which returns an array of debug information
    about the most recent request + response

## v3.3.0 - 2022-10-20

- Add Helper::generateStrictPassword() for generating passwords adhering to strict
  rules

## v3.2.0 - 2022-10-18

- Widen guzzlehttp/guzzle version constraint to allow v7

## v3.1.1 - 2022-10-17

- Fix DataSet\\Rules::toHtmlFields() to not return fields for NESTED_DATA_SET_RULE
  keys

## v3.1.0 - 2022-10-15

- Update ProviderInterface to extend LogsDebugData so that a logger instance is
  always injected to every Provider

## v3.0.0 - 2022-10-14

### New
- Add console commands for inspecting and caching the provision registry
- Add HtmlField class for representing a set of validation rules by an input form
  field
- Add method to conveniently convert a DataSet\Rules instance to an array of HtmlField
  instances
- Add optional `icon` and `logo_url` values to Provider + Category AboutData
- Update ProvisionResult to add support for destructor exception debug data
- Add getter and setter methods for Logger and Filesystem in ProviderFactory
- Various minor bugfixes and convenience methods added to internal classes

### Changed (Breaking)
- Move custom validation rule classes to their own sub-directory/namespace
- Explicitly unset Provider instance when executing a ProviderJob to immediately
  trigger destructors
- Changes to various internal class method parameter types

## v2.1.3 - 2022-09-23

- Fix spelling error in Upmind\ProvisionBase\Provider\Helper\Api\Response::getDefaultMessage()

## v2.1.2 - 2022-08-26

- Update ProviderJob always return result with `execution_time` debug

## v2.1.1 - 2022-08-12

- Implement international_phone validation rule workaround for new
  Nigeria 091 phone number format

## v2.1 - 2022-08-05

- Add new `certificate_pem` validation rule

## v2.0.5 - 2022-07-25

- Prevent type errors resulting from passing non-string values to preg_match in
  ValidationServiceProvider

## v2.0.4 - 2022-07-13

- FIX (Issue #2): Implement international_phone validation rule workaround for
  new Zimbabwe, Ivory Coast & Morocco phone number formats

## v2.0.3 - 2022-07-06

- FIX (Issue #1): Make Registry serialization compatible with PHP 7.4

## v2.0.2 - 2022-07-05

- Explicitly require `psr/log:^1.1`

## v2.0.1 - 2022-04-29

- FIX: Bind provision Registry as a singleton in ProvisionServiceProvider

## v2.0 - 2022-04-29

Initial public release
