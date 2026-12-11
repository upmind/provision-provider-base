# Upmind Provision Provider Base

[![Latest Version on Packagist](https://img.shields.io/packagist/v/upmind/provision-provider-base.svg?style=flat-square)](https://packagist.org/packages/upmind/provision-provider-base)

**To see an example of this library in action, check out [upmind/provision-workbench](https://github.com/upmind-automation/provision-workbench#readme)**

This library contains all the base interfaces, classes and logic to create
provision category and provider classes, and register them for use in a laravel
application.

Normally this library will not be used standalone, as it will be installed as a
sub-dependency of a provision category/provider library such as
[upmind/provision-provider-shared-hosting](https://github.com/upmind-automation/provision-provider-shared-hosting#readme).

- [Requirements](#requirements)
- [Installation](#installation)
  - [Docker](#docker)
- [Usage](#usage)
  - [Categories](#create-a-category)
      - [Example Category](#example-category)
  - [Providers](#create-a-provider)
      - [Example Provider](#example-provider)
  - [Function Metadata](#function-metadata)
  - [Provision Registry](#registering-categories-and-providers)
      - [Example Service Provider](#example-service-provider)
      - [Using the Provision Registry](#using-the-provision-registry)
      - [Caching the Provision Registry](#caching-the-provision-registry)
  - [Executing Functions](#executing-provision-functions)
- [Data Sets](#data-sets)
  - [Example Parameter Data Set](#example-parameter-data-set)
  - [Example Return Data Set](#example-return-data-set)
  - [Example Configuration Data Set](#example-configuration-data-set)
- [Changelog](#changelog)
- [Contributing](#contributing)
- [Credits](#credits)
- [License](#license)
- [Upmind](#upmind)

## Requirements

- PHP 8.4, 8.5 or 8.6
- Laravel 13 (`illuminate/*` ^13.0)
- Guzzle 8

## Installation

```bash
composer require upmind/provision-provider-base
```

### Docker

The package provides samples of Dockerfile files to support local development and testing.

To use them, you need to have Docker and Docker Compose installed on your machine.

A `Makefile` is provided to simplify the usage of the docker-compose files.
  - `make setup-php84`, `make setup-php85` or `make setup-php86` sets up the development environment for that PHP version.
  - `make static-analysis` runs the static analysis.

## Usage

The sections below describe how to create Provision Categories and Provider
classes. Very simply, a provision [Category](#create-a-category) is an abstract
class which declares provision functions as abstract public methods. [Provider](#create-a-provider)
classes extend their parent Category class, and must therefore implement each
abstract provision function declared for the Category.

This library makes use of self-validating DataSets, which are explained [below](#data-sets).

### Create a Category

Provision categories are abstract classes which MUST implement [CategoryInterface](./src/Provider/Contract/CategoryInterface.php).
For convenience, a [BaseCategory](./src/Provider/BaseCategory.php) exists which can
be extended so that all Providers will have access to some common methods which
aid in producing provision function results.

Category classes act as the provision 'contract' and are responsible for 2 key
things:
1. Defining [AboutData](./src/Provider/DataSet/AboutData.php) which contains
the human-readable name and description and other metadata about the
category, by implementing [CategoryInterface::aboutCategory()](./src/Provider/Contract/CategoryInterface.php).
2. Defining abstract public methods which make up the available provision
functions of this category. These abstract methods should define their
parameters by type-hinting a single [DataSet](#data-sets)
class and their return values by return-typing a [ResultData](./src/Provider/DataSet/ResultData.php)
class, if parameters or return values are needed for any given function.

##### Example Category

```php
<?php

declare(strict_types=1);

namespace Upmind\ProvisionExample\Category\CoffeeSubscription;

use Upmind\ProvisionBase\Provider\BaseCategory;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\Provider\DataSet\EmptyResult;
use Upmind\ProvisionBase\Registry\Metadata\Effect;
use Upmind\ProvisionBase\Registry\Metadata\Lifecycle;
use Upmind\ProvisionBase\Registry\Metadata\ProvisionFunction;
use Upmind\ProvisionExample\Category\CoffeeSubscription\Data\SubscribeParams;
use Upmind\ProvisionExample\Category\CoffeeSubscription\Data\Subscription;
use Upmind\ProvisionExample\Category\CoffeeSubscription\Data\SubscriptionId;

/**
 * A category for coffee subscriptions. Each provider is a coffee roaster.
 */
abstract class CoffeeSubscriptionCategory extends BaseCategory
{
    public static function aboutCategory(): AboutData
    {
        return AboutData::create()
            ->setName('Coffee Subscription')
            ->setDescription('Regular deliveries of coffee from a roaster');
    }

    #[ProvisionFunction(
        effect: Effect::Write,
        lifecycle: Lifecycle::Setup,
        description: 'Start a subscription for a new order.',
    )]
    abstract public function subscribe(SubscribeParams $params): Subscription;

    #[ProvisionFunction(
        effect: Effect::Write,
        lifecycle: Lifecycle::Suspend,
        description: 'Stop the deliveries until the subscription resumes.',
    )]
    abstract public function pause(SubscriptionId $params): Subscription;

    #[ProvisionFunction(
        effect: Effect::Destructive,
        lifecycle: Lifecycle::Terminate,
        label: 'Cancel subscription',
    )]
    abstract public function cancel(SubscriptionId $params): EmptyResult;
}
```

The `ProvisionFunction` attribute describes each function. See
[Function Metadata](#function-metadata). The data sets are in
[Data Sets](#data-sets).

### Create a Provider

Provision providers are classes which MUST extend their parent category class,
and also MUST implement [ProviderInterface](./src/Provider/Contract/ProviderInterface.php).
Since each provider in a category abides by the same 'contract', they receive
and must return the same data according to the DataSet type/return hints
defined in the abstract category functions.

Each provider represents a different implementation of a category and may
therefore require different data to configure them, such as API credentials etc.
This is supported by means of the provider class constructor, where the
required configuration data is defined by type-hinting a single DataSet
parameter.

Provider classes are the instantiable class implementations of provision
categories and are responsible for 3 main things:
1. Defining [AboutData](./src/Provider/DataSet/AboutData.php) which contains the
human-readable name and description and other metadata about the provider, by
implementing [ProviderInterface::aboutProvider()](./src/Provider/Contract/ProviderInterface.php).
2. Optionally defining a constructor which type-hints the DataSet required to
'configure' (instantiate) instances of the class.
3. Implementing each provision function defined by the category

##### Example Provider

```php
<?php

declare(strict_types=1);

namespace Upmind\ProvisionExample\Category\CoffeeSubscription;

use Upmind\ProvisionBase\Provider\Contract\ProviderInterface;
use Upmind\ProvisionBase\Provider\DataSet\AboutData;
use Upmind\ProvisionBase\Provider\DataSet\EmptyResult;
use Upmind\ProvisionExample\Category\CoffeeSubscription\Data\FooConfiguration;
use Upmind\ProvisionExample\Category\CoffeeSubscription\Data\SubscribeParams;
use Upmind\ProvisionExample\Category\CoffeeSubscription\Data\Subscription;
use Upmind\ProvisionExample\Category\CoffeeSubscription\Data\SubscriptionId;

/**
 * The roaster 'Foo'. It supports each function of the category.
 */
class RoasterFoo extends CoffeeSubscriptionCategory implements ProviderInterface
{
    /**
     * A provider receives its configuration in its constructor.
     */
    public function __construct(protected FooConfiguration $configuration)
    {
    }

    public static function aboutProvider(): AboutData
    {
        return AboutData::create()
            ->setName('Roaster Foo')
            ->setDescription('A roaster that sends whole bean and ground coffee');
    }

    public function subscribe(SubscribeParams $params): Subscription
    {
        if ($params->decaf) {
            $this->errorResult('This roaster has no decaffeinated coffee');
        }

        // Send the order to the API of the roaster, with $this->configuration->api_key.

        return Subscription::create()
            ->setMessage('Subscription started')
            ->setSubscriptionId('SUB-1001')
            ->setStatus('active');
    }

    public function pause(SubscriptionId $params): Subscription
    {
        return Subscription::create()
            ->setMessage('Subscription paused')
            ->setSubscriptionId($params->subscription_id)
            ->setStatus('paused');
    }

    public function cancel(SubscriptionId $params): EmptyResult
    {
        return EmptyResult::create()->setMessage('Subscription cancelled');
    }
}
```

`errorResult()` stops the function and gives an error result with the message.

### Function Metadata

A category describes each provision function with the
[ProvisionFunction](./src/Registry/Metadata/ProvisionFunction.php) attribute,
as the [example category](#example-category) does. The registry reads it. An
application can use it to suggest defaults, e.g., which function to run when
an order activates, or who can run a function.

| Argument | Values | Meaning |
|---|---|---|
| `effect` | `Effect::Read`, `Effect::Write`, `Effect::Destructive` | What the function does to the service. `Destructive` cannot be undone. |
| `lifecycle` | `Lifecycle::Setup`, `Renew`, `Change`, `Suspend`, `Unsuspend`, `Terminate`, or none | The lifecycle stage that the function does. |
| `label` | Plain text | Display name. The default comes from the function name: `changePackage` gives "Change package". |
| `description` | Plain text | What the function does. |

A provider marks a function that it does not support with the
[Unsupported](./src/Registry/Metadata/Unsupported.php) attribute. A job for
the function returns the error "Operation not supported" and does not call the
method.

```php
<?php

use Upmind\ProvisionBase\Registry\Metadata\Unsupported;

/**
 * The roaster 'Bar'. It cannot pause a subscription.
 */
class RoasterBar extends CoffeeSubscriptionCategory implements ProviderInterface
{
    #[Unsupported('This roaster cannot pause a subscription.')]
    public function pause(SubscriptionId $params): Subscription
    {
        $this->errorResult('Operation not supported');
    }
}
```

Read the metadata from the registry:

```php
<?php

$category = Upmind\ProvisionBase\Registry\Registry::getInstance()->getCategory('coffee-subscription');

$function = $category->getFunction('subscribe');
$function->getLabel();       // => 'Subscribe'
$function->getDescription(); // => 'Start a subscription for a new order.'
$function->getEffect();      // => Effect::Write
$function->getLifecycle();   // => Lifecycle::Setup

$category->getFunction('cancel')->getLabel(); // => 'Cancel subscription'

$provider = $category->getProvider('bar');
$provider->supportsFunction('pause'); // => false
$provider->getUnsupportedFunctions();
// => ['pause' => 'This roaster cannot pause a subscription.']
```

### Registering Categories and Providers

Categories and Providers are registered in a laravel application in the boot()
method of a [Service Provider](https://laravel.com/docs/master/providers).
Your service provider should extend this library's [ProvisionServiceProvider](./src/Laravel/ProvisionServiceProvider.php)
which gives it access to the 2 methods `bindCategory()` and `bindProvider()`.
Each provision category registered in an application must have a unique
identifier specified in the first argument of bindCategory(), and each provider
must have a unique identifier within their category specified in the second
argument of bindProvider().

##### Example Service Provider

```php
<?php

declare(strict_types=1);

namespace Upmind\ProvisionExample\Category\CoffeeSubscription\Laravel;

use Upmind\ProvisionBase\Laravel\ProvisionServiceProvider;
use Upmind\ProvisionExample\Category\CoffeeSubscription\CoffeeSubscriptionCategory;
use Upmind\ProvisionExample\Category\CoffeeSubscription\RoasterBar;
use Upmind\ProvisionExample\Category\CoffeeSubscription\RoasterFoo;

class ServiceProvider extends ProvisionServiceProvider
{
    /**
     * Bind the coffee subscription category and its providers.
     */
    public function boot()
    {
        $this->bindCategory('coffee-subscription', CoffeeSubscriptionCategory::class);

        $this->bindProvider('coffee-subscription', 'foo', RoasterFoo::class);
        $this->bindProvider('coffee-subscription', 'bar', RoasterBar::class);
    }
}
```

#### Bind Errors

Each bind checks its class and the data sets of the class. A class with a
problem throws [RegistryError](./src/Exception/RegistryError.php), and the
application does not start. The error names the category or provider and lists
each problem. The registry also writes each problem to the application log.

```
Provision provider coffee-subscription/foo (Upmind\ProvisionExample\Category\CoffeeSubscription\RoasterFoo) has 2 problems:
- Upmind\ProvisionExample\Category\CoffeeSubscription\Data\FooConfiguration::$port has the type DateTime. Use string, bool, int, float, array, mixed or a data set class.
- Upmind\ProvisionExample\Category\CoffeeSubscription\Data\FooConfiguration::$api_key has the rule required|max:5. Give each rule as its own value, not with | between the rules.
To start without it, set the environment variable PROVISION_BIND_ERRORS=skip.
```

To start without the broken classes and list them, run:

```bash
PROVISION_BIND_ERRORS=skip php artisan upmind:provision:summary
```

With `PROVISION_BIND_ERRORS=skip`, the registry logs the problems and does not
register the class. The application starts without it. A provider of a skipped
category is also skipped. The summary lists each skipped class with its
problems, and the command fails if there is one.

For local development, add `PROVISION_BIND_ERRORS=skip` to the `.env` file.
One broken category or provider then does not stop the application.

`Registry::getSkippedBinds()` returns the skipped classes.

PHP ends the process when it loads some broken classes, for example a provider
that does not declare an abstract method of its category. PHP code cannot
catch this error. With `PROVISION_BIND_ERRORS=skip`, the registry thus loads
each class of a bind in a child PHP process first. A class that ends the child
process is a bind error, and the message of PHP is its problem:

```
Provider coffee-subscription/foo (Upmind\ProvisionExample\Category\CoffeeSubscription\RoasterFoo)
  - PHP cannot load Upmind\ProvisionExample\Category\CoffeeSubscription\RoasterFoo: Class Upmind\ProvisionExample\Category\CoffeeSubscription\RoasterFoo contains 1 abstract method and must therefore be declared abstract or implement the remaining methods (Upmind\ProvisionExample\Category\CoffeeSubscription\CoffeeSubscriptionCategory::pause)
```

- The check runs only with `PROVISION_BIND_ERRORS=skip`, and only when the
  registry does the binds. A cached registry does none.
- The registry keeps the classes that passed in the file
  `bootstrap/cache/provision-class-check.json`. A later start needs no child
  process for a class while each file that its child process loaded keeps its
  content. The first start, and the start after a change, are slower.
- The file does not keep a class that failed. Each start checks the class
  again, so a fix shows at once.
- `upmind:provision:clear` also deletes the file.
- The check needs the function `proc_open` and a PHP command line binary of
  the same PHP version. This also applies to a web request: the child process
  is always a command line process. If one is not available, the registry
  logs a warning and PHP ends the process as before.
- The check covers the classes that Composer loads.

Without `PROVISION_BIND_ERRORS=skip`, PHP still ends the process for such a
class. The registry then writes the bind and the command above to the
application log. A console command also prints them:

```
Provision provider coffee-subscription/foo (Upmind\ProvisionExample\Category\CoffeeSubscription\RoasterFoo): PHP ended the process during this bind.
To start without the broken classes and list them, run: PROVISION_BIND_ERRORS=skip php artisan upmind:provision:summary
```

#### Using the Provision Registry

The provision [Registry](./src/Registry/Registry.php) uses reflection to inspect
and verify each category and provider registration, enumerate their AboutData
and available provision functions and respective data sets and validation rules.

For the example category above, this code gets the validation rules of the
parameter and return data sets of the `subscribe` function:

```php
<?php

$registry = Upmind\ProvisionBase\Registry\Registry::getInstance();

$subscribe = $registry->getCategory('coffee-subscription')
    ->getFunction('subscribe');
// => Instance of Upmind\ProvisionBase\Registry\Data\FunctionRegister

$parameterRules = $subscribe->getParameter()
    ->getRules()
    ->expand();
// => Array of portable laravel validation rules:
// [
//     'bag_grams' => ['required', 'integer', 'min:100', 'max:1000'],
//     'grind' => ['required', 'string', 'in:whole,espresso,filter'],
//     'frequency' => ['required', 'string', 'in:weekly,monthly'],
//     'decaf' => ['nullable', 'boolean'],
// ]

$returnRules = $subscribe->getReturn()
    ->getRules()
    ->expand();
// => Array of portable laravel validation rules:
// [
//     'subscription_id' => ['required', 'string'],
//     'status' => ['required', 'string', 'in:active,paused'],
// ]
```

For the example provider above, this code gets the validation rules of the
configuration data set:

```php
<?php

$registry = Upmind\ProvisionBase\Registry\Registry::getInstance();

$foo = $registry->getCategory('coffee-subscription')
    ->getProvider('foo');
// => Instance of Upmind\ProvisionBase\Registry\Data\ProviderRegister

$configurationRules = $foo->getConstructor()
    ->getParameter()
    ->getRules()
    ->expand();
// => Array of portable laravel validation rules:
// [
//     'api_key' => ['required', 'string'],
//     'sandbox' => ['nullable', 'boolean'],
// ]
```

#### Caching the Provision Registry

Since the operations required to verify/enumerate each category and provider
are relatively expensive, its possible to cache the registry to reduce overhead.

If the registry is cached, attempts to register new categories/providers will
instead be transparently pushed to a buffer so that this doesnt impact the
performance of the laravel application.

When caching the registry, buffered registers will then be evaluated, verified
and enumerated before the serialized form of the registry is returned.

A bind error occurs at this time for a buffered register. The
`upmind:provision:cache` command then fails and the cache keeps the registry
that it has.

See the below example of how to cache the registry in a laravel application,
which could be implemented as an artisan command for example:

```php
use Illuminate\Support\Facades\Cache;
use Upmind\ProvisionBase\Registry\Registry;

$cacheKey = 'upmind-provision-registry';
$serializedRegistry = serialize(Registry::getInstance());

Cache::forever($cacheKey, $serializedRegistry);
```

See the below example of how to resolve the registry from cache and bind it
to the service container as a singleton in a laravel service provider:

```php
<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Cache;
use Upmind\ProvisionBase\Registry\Registry;

/**
 * Bind the Provision Registry to the container
 */
class ProvisionRegistryServiceProvider extends ServiceProvider
{
    /**
     * @var string
     */
    public const REGISTRY_CACHE_KEY = 'upmind-provision-registry';

    /**
     * Indicates if loading of the provider is deferred.
     *
     * @var bool
     */
    protected $defer = true;

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    /**
     * Load the Provision Registry from cache, or obtain a fresh instance and bind
     * the Registry to the container.
     *
     * @return void
     */
    public function register()
    {
        // Attempt to set the Registry instance from cache
        if ($cachedRegistry = Cache::get(self::REGISTRY_CACHE_KEY)) {
            $registry = unserialize($cachedRegistry);

            if ($registry instanceof Registry) {
                Registry::setInstance($registry);
            }
        }

        // Bind registry as singleton to container
        $this->app->singleton(Registry::class, function () {
            return Registry::getInstance();
        });
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [Registry::class];
    }
}
```

### Executing Provision Functions

Some convenience classes are provided to ease the instantiation of provider
objects, and execute provision functions in exchange for a normalized provision
[Result](./src/Result/Result.php) object.

A [Factory](./src/ProviderFactory.php) is available to create a [Provider](./src/Provider.php)
instance wrapper, which can then create a [ProviderJob](./src/ProviderJob.php)
object which encapsulates the execution of a provision function.

See the below example for the Roaster Foo provider:

```php
<?php

use Upmind\ProvisionBase\ProviderFactory;
use Upmind\ProvisionBase\Registry\Registry;

// $disk is an Illuminate\Contracts\Filesystem\Filesystem.
// $logger is a Psr\Log\LoggerInterface.
$factory = new ProviderFactory(Registry::getInstance(), $disk, $logger);

$foo = $factory->create('coffee-subscription', 'foo', [
    'api_key' => 'foo api key here',
]);
// => Instance of Upmind\ProvisionBase\Provider

$job = $foo->makeJob('subscribe', [
    'bag_grams' => 250,
    'grind' => 'espresso',
    'frequency' => 'monthly',
]);
// => Instance of Upmind\ProvisionBase\ProviderJob

$result = $job->execute();
// => Instance of Upmind\ProvisionBase\Result\Result

$result->getMessage();
// => 'Subscription started'

$result->getData();
// => [
//     'subscription_id' => 'SUB-1001',
//     'status' => 'active',
// ]
```

#### Results

A [Result](./src/Result/Result.php) is an immutable object with a status (`ok`
or `error`), a message, data and debug data. JSON-encode it to get the
provision result output.

Use [ResultFactory](./src/Result/ResultFactory.php) to create results. The
factory normalises the values and formats exceptions for debug data:

```php
<?php

use Upmind\ProvisionBase\Result\ResultFactory;

$result = ResultFactory::ok('Subscription started', ['subscription_id' => 'SUB-1001']);
$result = ResultFactory::error('Subscription failed', errorId: 'error-id');
$result = ResultFactory::fromException($exception);
$result = ResultFactory::fromJson($json);
```

## Data Sets

Data set objects hold the parameters and return values of provision functions,
and the configuration of a provider. A data set validates itself.

A data set is a class that extends [DataSet](./src/Provider/DataSet/DataSet.php).
Each field is a public typed property. The type gives the basic rules, and
attributes give the rest:

| Attribute | On | Purpose |
|---|---|---|
| [Validate](./src/Provider/DataSet/Validate.php) | Property | The validation rules that the type does not give. |
| [ValidateEach](./src/Provider/DataSet/ValidateEach.php) | Array property | The rules of each item, or the data set class of each item. |
| [FieldOptions](./src/Provider/DataSet/FieldOptions.php) | Property | The values that the field accepts, with a label for each value. |
| [Field](./src/Registry/Metadata/Field.php) | Property | Label and description of the field. `identifier: true` marks a value that identifies the service. `sensitive: true` marks a sensitive value. |
| [DataSetInfo](./src/Registry/Metadata/DataSetInfo.php) | Class | Label and description of the data set. |

A data set validates its data before it gives a value. If the data is invalid,
the first read of a property throws an
[InvalidDataSetException](./src/Exception/InvalidDataSetException.php) with the
validation errors. Provider code does not call `validate()`: ProviderFactory
and ProviderJob validate each data set before the provider receives it.

##### Example Parameter Data Set

```php
<?php

declare(strict_types=1);

namespace Upmind\ProvisionExample\Category\CoffeeSubscription\Data;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\FieldOptions;
use Upmind\ProvisionBase\Provider\DataSet\Option;
use Upmind\ProvisionBase\Provider\DataSet\Validate;
use Upmind\ProvisionBase\Registry\Metadata\DataSetInfo;
use Upmind\ProvisionBase\Registry\Metadata\Field;

#[DataSetInfo(description: 'The coffee to deliver, and how often.')]
class SubscribeParams extends DataSet
{
    #[Field(label: 'Bag size', description: 'Weight of each bag, in grams.')]
    #[Validate('min:100', 'max:1000')]
    public protected(set) int $bag_grams;

    #[Field(description: 'How the roaster grinds the beans.')]
    #[FieldOptions(
        new Option('whole', 'Whole bean'),
        new Option('espresso', 'Espresso'),
        new Option('filter', 'Filter'),
    )]
    public protected(set) string $grind;

    #[Field(description: 'How often the roaster sends a bag.')]
    #[FieldOptions('weekly', 'monthly')]
    public protected(set) string $frequency;

    #[Field(description: 'Send decaffeinated coffee.')]
    public protected(set) ?bool $decaf;
}
```

The rules of `bag_grams` are `required`, `integer`, `min:100` and `max:1000`.
The rules of `grind` are `required`, `string` and `in:whole,espresso,filter`.
The rules of `decaf` are `nullable` and `boolean`.

Declare each property as `public protected(set)`. Code can read a property. An
assignment to a property throws an `Error`. A label is optional: with no
label, `bag_grams` gives "Bag grams".

A plain `public` property also works. An IDE and static analysis then do not
report an assignment from outside the class.

`identifier: true` marks a value that identifies the service, e.g., in the
parameters of the `pause` and `cancel` functions:

```php
class SubscriptionId extends DataSet
{
    #[Field(description: 'ID of the subscription at the roaster.', identifier: true)]
    public protected(set) string $subscription_id;
}
```

`sensitive: true` marks a sensitive value, e.g., a password, key or auth
code, as `api_key` in the
[example configuration](#example-configuration-data-set) does. An application
can use it to mask the value.

### Types and Rules

The rules validate the value as sent. The property then gives the value in its
declared type:

| Type | Rule | Sent | Read from the property |
|---|---|---|---|
| `bool` | `boolean` | `true`, `1`, `"1"` | `true` |
| `bool` | `boolean` | `false`, `0`, `"0"` | `false` |
| `int` | `integer` | `"2083"`, `2083.0` | `2083` |
| `float` | `numeric` | `10`, `"10"` | `10.0` |
| Nullable, not `string`, e.g., `?int` | `nullable` | `""` | `null` |

A value of any other type stays as sent, also for a union type such as
`string|int|null`.

The validator does not apply the rules of an optional field to an empty
string. Thus an empty string is null for a nullable type that cannot hold a
string. For `?string` it stays an empty string.

PHP has no type for an array item, so the item rules give it. The first
`string`, `integer`, `numeric` or `boolean` rule of `ValidateEach` gives the
type of each item:

```php
/**
 * @var list<int>
 */
#[ValidateEach('integer', 'min:1')]
public protected(set) array $ports; // ["80", 443] gives [80, 443]

/**
 * @var list<string>
 */
#[ValidateEach('string', 'numeric')]
public protected(set) array $amounts; // ["1.50"] stays ["1.50"]
```

- `raw()` returns the values as sent.
- `toArray()` returns the converted values.

#### Rules From the Type

The type of a property gives rules. Add only the other rules with `Validate`.

| Type | Rules |
|---|---|
| Not nullable, e.g., `string` | `required` |
| Nullable, e.g., `?string` | `nullable` |
| `string` | `string` |
| `bool` | `boolean` |
| `int` | `integer` |
| `float` | `numeric` |
| `array` | `array` |
| A data set class | The nested data set |

A union type gives `required` or `nullable` only. A property with no type, or
with the `mixed` type, gives no rules.

`DataSet::rules()` returns the full rules, with the rules from the type first.

A rule of `Validate` that does the same job replaces the rule from the type:

- `list` replaces `array`. `decimal` or `integer` replaces `numeric`.
- A rule that says when a value must be present replaces `required`, e.g.,
  `present`, `sometimes` or `required_if`.

A `bool` property always has `boolean`. `accepted`, `declined`, `accepted_if`
and `declined_if` add to it: `accepted` then accepts `true`, `1` and `"1"`
only. For `"yes"` or `"on"`, use a property with no type.

`required` rejects an empty string and an empty array. For a `string` or
`array` property that accepts them, use `present`:

```php
#[Validate('present')]
public protected(set) array $tags;
```

The registry reports an error for a data set that breaks these rules:

- The type of a property is `string`, `bool`, `int`, `float`, `array`, `mixed`
  or a data set class, or a union of `string`, `bool`, `int`, `float`, `array`
  and `null`. A data set cannot hold any other type, e.g., an enum.
- A data set does not contain its own class, directly or through a nested
  data set.
- A property that is not nullable has rules that reject a null and an absent
  value: `required`, or `present` on a `string` or `array` property. A
  conditional rule such as `required_if` needs a nullable type.
- A property with a data set attribute is public and is not static.
- A public property is not `private(set)`, and has no property hook.
- A property has no default value other than `null`.
- A field does not have the name of a property of a parent class that is not
  public: `message` and `debug` of `ResultData`, and `values`, `rawValues`,
  `rules` and `validator` of `DataSet`.
- Each rule is a supported rule or a data set class. Each rule is its own
  argument: `'required', 'max:5'`, not `'required|max:5'`.
- `ValidateEach` has rules, and one data set class at most. A data set class
  in `Validate` is also the type of the property.
- A class with a `rules()` method has no data set attributes on its
  properties, and no public property with the name of a field.
- A property with `FieldOptions` has values, and has no `in` rule of its own.

The check also reads the rules of a data set with a `rules()` method, and
each data set that it nests.

[TypeCheck](./src/Provider/DataSet/TypeCheck.php) returns the problems of a
class, e.g., for a test.

### Options

For a field with a fixed list of values, use the `FieldOptions` attribute. It gives
the `in` rule, and a label for each value.

```php
#[FieldOptions(new Option('monthly', 'Per month'), new Option('4wd', '4-Wheel Drive'))]
public protected(set) string $plan;

#[FieldOptions('ssh', 'ftp')]
public protected(set) ?string $protocol;

/**
 * @var list<string>|null
 */
#[FieldOptions('read', 'write')]
public protected(set) ?array $permissions;
```

- Each argument is a value or an
  [Option](./src/Provider/DataSet/Option.php). An `Option` has a value and a
  label.
- A value, or an `Option` with no label, has the default label: `ssh` gives
  "SSH" and `per_month` gives "Per month". A value that is not a lower case
  identifier is its own label.
- On an `array` property, the options apply to each item.

`FieldRegister::getOptions()` returns the values and labels. For a field with
an `in` rule and no `FieldOptions` attribute, it returns the values with default
labels.

### Nested Data Sets

To nest one data set, use its class as the property type. To nest a list of
data sets, use an `array` property with the `ValidateEach` attribute. Add a `@var`
docblock so that an IDE and static analysis know the item type. Use `list<>`
with the `list` rule, and `array<>` with the `array` rule.

```php
<?php

class RegisterParams extends DataSet
{
    #[Validate('required_without:registrant_id')]
    public protected(set) ?Registrant $registrant;

    /**
     * @var list<NameServer>
     */
    #[Validate('list', 'max:5')]
    #[ValidateEach(NameServer::class)]
    public protected(set) array $nameservers;

    /**
     * @var list<string>|null
     */
    #[Validate('list')]
    #[ValidateEach('string', 'max:20')]
    public protected(set) ?array $tags;
}
```

### Return Data Sets

For the return data of a provision function, extend
[ResultData](./src/Provider/DataSet/ResultData.php). It can also set the
success message and debug data of the [Result](./src/Result/Result.php), as
the Roaster Foo provider [above](#example-provider) does.

A class sets its own values with `setValue()`. The data set validates again on
the next read.

##### Example Return Data Set

```php
<?php

declare(strict_types=1);

namespace Upmind\ProvisionExample\Category\CoffeeSubscription\Data;

use Upmind\ProvisionBase\Provider\DataSet\FieldOptions;
use Upmind\ProvisionBase\Provider\DataSet\ResultData;
use Upmind\ProvisionBase\Registry\Metadata\DataSetInfo;
use Upmind\ProvisionBase\Registry\Metadata\Field;

#[DataSetInfo(description: 'The current state of a subscription.')]
class Subscription extends ResultData
{
    #[Field(description: 'ID of the subscription at the roaster.', identifier: true)]
    public protected(set) string $subscription_id;

    #[FieldOptions('active', 'paused')]
    public protected(set) string $status;

    public function setSubscriptionId(string $subscriptionId): static
    {
        $this->setValue('subscription_id', $subscriptionId);

        return $this;
    }

    public function setStatus(string $status): static
    {
        $this->setValue('status', $status);

        return $this;
    }
}
```

A function with no return values returns
[EmptyResult](./src/Provider/DataSet/EmptyResult.php), as `cancel` does.

### Configuration Data Sets

A provider declares its configuration as the data set of its constructor.
[ProviderFactory](./src/ProviderFactory.php) validates the configuration
before it creates the provider.

##### Example Configuration Data Set

```php
<?php

declare(strict_types=1);

namespace Upmind\ProvisionExample\Category\CoffeeSubscription\Data;

use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Registry\Metadata\Field;

class FooConfiguration extends DataSet
{
    #[Field(label: 'API key', description: 'API key of the account at the roaster.', sensitive: true)]
    public protected(set) string $api_key;

    #[Field(description: 'Use the test environment of the roaster.')]
    public protected(set) ?bool $sandbox;
}
```

### Data Sets with a `rules()` Method

A data set can declare a public static `rules()` method in place of
properties. The method returns a [Rules](./src/Provider/DataSet/Rules.php)
object. Such a data set has no type conversion and no field metadata:
`toArray()` returns the values as sent. A nested data set with declared
properties gives its converted values.

```php
<?php

/**
 * @property-read string $subscription_id ID of the subscription at the roaster
 */
class SubscriptionId extends DataSet
{
    public static function rules(): Rules
    {
        return new Rules([
            'subscription_id' => ['required', 'string'],
        ]);
    }
}
```

### Migrate a Data Set to Properties

Migrate one class at a time. A class has a `rules()` method or declared
properties, not both. A data set of one style can nest a data set of the other
style.

1. For each key of `rules()`, declare a `public protected(set)` property with
   the same name. Take the type from the `@property-read` docblock.
2. Remove the rules that the type gives. Put each other rule in `Validate`.
3. Move the rules of a `key.*` entry to `ValidateEach`.
4. For a data set class in the rules, use the class as the property type. For
   a list of data sets, use `ValidateEach`.
5. Remove the `rules()` method and the `@property-read` docblocks.
6. Assert in a test that `TypeCheck::problems()` returns an empty array for the
   class.

| `rules()` | Property |
|---|---|
| `'name' => ['required', 'string', 'max:50']` | `#[Validate('max:50')]`<br>`public protected(set) string $name;` |
| `'port' => ['nullable', 'integer']` | `public protected(set) ?int $port;` |
| `'period' => ['required_if:renew,1', 'integer']` | `#[Validate('required_if:renew,1')]`<br>`public protected(set) ?int $period;` |
| `'tags' => ['present', 'array']`<br>`'tags.*' => ['string']` | `#[Validate('present')]`<br>`#[ValidateEach('string')]`<br>`public protected(set) array $tags;` |
| `'ns' => ['required', NameServer::class]` | `public protected(set) NameServer $ns;` |
| `'plan' => ['required', 'in:basic,pro']` | `#[FieldOptions('basic', 'pro')]`<br>`public protected(set) string $plan;` |

A key with a dot that is not `key.*`, e.g., `address.city` or `items.*.name`,
has no attribute. Make a data set class for the nested data.

The behaviour of a migrated class changes in these ways:

- A property gives the converted value, and so does `toArray()`: `"2083"`
  gives `2083` for an `int` property. `raw()` gives the values as sent.
- An empty string gives `null` for a nullable property that is not a `string`.
- An item rule converts each array item: `integer` gives `int` items,
  `numeric` gives `float` items and `boolean` gives `bool` items.
- The type adds its rule. A field with the rule `numeric` and the type
  `?string` now also has the rule `string`, and rejects the number `5`. Use
  the type that agrees with the rule, e.g., `?float`.
- A `bool` property with `accepted` or `declined` rejects `"yes"`, `"on"`,
  `"true"`, `"no"`, `"off"` and `"false"`, because it also has `boolean`.
- A property that is not nullable needs a rule that requires a value. A field
  with `sometimes` or `required_if` needs a nullable type.
- A field with the name of a property of a parent class cannot be a declared
  property, e.g., `message` on a `ResultData`. Keep the `rules()` method for
  such a class, or rename the field.

## Validation Conformance

Data sets can use:

- the Laravel rules which need only the input data;
- the rules that this package defines.

Data sets cannot use a rule which reads a database, the network, the
authenticated user or uploaded files. `RuleParser` rejects every rule which is
not supported. `SupportedRules::BLOCKED` lists the Laravel rules which are
never supported, with the reason. One supported rule can use the network:
`email` with the `dns` parameter does a DNS lookup.

The package
[upmind/provision-validation-conformance](https://github.com/upmind/provision-validation-conformance)
has the list of supported rules and error codes, `rules.json`, and defines the
expected behaviour of each rule. `SupportedRules` has the same list. A test
compares them. PHPUnit runs every case against the Laravel validator with this
package's rules:

```sh
vendor/bin/phpunit --filter ConformanceTest
```

Every case must conform.

`composer.json` requires an exact version of the package. A new version can add
rules and cases, so update the version and `SupportedRules` together.

### Error codes

Each failed rule has an error code. It is the rule name, or `rule.variant` for
a size rule, e.g. `min.string`. A field has each code once. The codes do not
depend on the message text.
An application can map a code to a message.

```php
use Upmind\ProvisionBase\Exception\InvalidDataSetException;
use Upmind\ProvisionBase\Laravel\Validation\ErrorCodes;

// From a validator, after it has run:
ErrorCodes::fromValidator($validator); // ['port' => ['between.numeric']]

// From a data set:
try {
    $dataSet->validate();
} catch (InvalidDataSetException $e) {
    $e->errorCodes(); // same keys as $e->errors()
}
```

## Changelog
Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.


## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Credits

 - [Harry Lewis](https://github.com/uphlewis)
 - [Nikolai Arsov](https://github.com/nikiarsov777)
 - [Ivaylo Georgiev](https://github.com/Georgiev-Ivaylo)
 - [Roussetos Karafyllakis](https://github.com/RoussKS)
 - [Adam Quaile](https://github.com/adamquaile)
 - [All Contributors](../../contributors)

## License

GNU General Public License version 3 (GPLv3). Please see [License File](LICENSE.md) for more information.

## Upmind

Sell, manage and support web hosting, domain names, ssl certificates, website builders and more with [Upmind.com](https://upmind.com/start) - the ultimate web hosting billing and management solution.
