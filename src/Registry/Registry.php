<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Throwable;
use Upmind\ProvisionBase\Exception\RegistryError;
use Upmind\ProvisionBase\Registry\Data\BufferedRegister;
use Upmind\ProvisionBase\Registry\Data\CategoryRegister;
use Upmind\ProvisionBase\Registry\Data\Contract\CategoryRegisterInterface;
use Upmind\ProvisionBase\Registry\Data\Contract\ProviderRegisterInterface;
use Upmind\ProvisionBase\Registry\Data\FailedBind;

/**
 * Registry of available provision categories, providers and functions.
 */
class Registry
{
    /**
     * The environment variable that says what a bind error does. The value
     * `skip` logs the problems and does not register the class. Each other
     * value throws.
     */
    public const BIND_ERRORS_VARIABLE = 'PROVISION_BIND_ERRORS';

    public const BIND_ERRORS_SKIP = 'skip';

    /**
     * Logger for bind problems and warnings, if any.
     */
    protected static ?LoggerInterface $logger = null;

    /**
     * Check of each class in a child process, for the skip mode.
     */
    protected static ?ClassLoadCheck $classLoadCheck = null;

    /**
     * The bind that is in progress, if any.
     */
    protected static ?FailedBind $bindInProgress = null;

    protected static bool $hintsAtShutdown = false;

    /**
     * Categories and providers that the registry did not register.
     *
     * @var list<FailedBind>
     */
    protected $skipped = [];

    /**
     * Registered Categories.
     *
     * @var Collection<CategoryRegisterInterface>|CategoryRegisterInterface[]
     */
    protected $categories;

    /**
     * Buffered "register" calls. If the registry was loaded from cache, attempts
     * to register Categories and Providers are stored in this buffer instead.
     *
     * @var Collection<BufferedRegister>|BufferedRegister[]
     */
    protected $buffer;

    /**
     * Whether or not this instance came from cache.
     *
     * @var bool
     */
    protected $wasCached = false;

    /**
     * Whether or not provision data has yet been enumerated.
     *
     * @var bool
     */
    protected $dataEnumerated = false;

    /**
     * Singleton instance.
     *
     * @var self
     */
    protected static $instance;

    /**
     * Get the singleton Registry instance.
     *
     * @return self
     */
    public static function getInstance(): self
    {
        if (!self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Set the singleton Registry instance.
     *
     * @return void
     */
    public static function setInstance(self $registry): void
    {
        self::$instance = $registry;
    }

    /**
     * Set the logger for bind problems and warnings.
     */
    public static function setLogger(?LoggerInterface $logger): void
    {
        self::$logger = $logger;
    }

    public static function getLogger(): ?LoggerInterface
    {
        return self::$logger;
    }

    /**
     * Determine whether a bind error skips the class. The default is to throw.
     */
    public static function skipsBindErrors(): bool
    {
        $value = $_SERVER[self::BIND_ERRORS_VARIABLE]
            ?? $_ENV[self::BIND_ERRORS_VARIABLE]
            ?? getenv(self::BIND_ERRORS_VARIABLE);

        return $value === self::BIND_ERRORS_SKIP;
    }

    /**
     * Get the check that loads each class of a bind in a child process. The
     * registry uses it only when a bind error skips the class.
     */
    public static function getClassLoadCheck(): ClassLoadCheck
    {
        return self::$classLoadCheck ??= new ClassLoadCheck();
    }

    public static function setClassLoadCheck(?ClassLoadCheck $check): void
    {
        self::$classLoadCheck = $check;
    }

    /**
     * Get the categories and providers that the registry skipped because of
     * a bind error.
     *
     * @return list<FailedBind>
     */
    public function getSkippedBinds(): array
    {
        return $this->skipped;
    }

    /**
     * Determine whether or not the registry was cached.
     */
    public function wasCached(): bool
    {
        return $this->wasCached;
    }

    /**
     * Register a provision category. If registry was loaded from cache, this
     * method will call will be buffered instead, and will return null.
     *
     * @param string $identifier Unique category identifier
     * @param string $class Fully-namespaced category class
     *
     * @throws RegistryError If the category has a problem
     *
     * @return CategoryRegisterInterface|null Registered category, if successful
     */
    public function registerCategory(string $identifier, string $class): ?CategoryRegisterInterface
    {
        if ($this->wasCached()) {
            $this->getBuffer()->push(new BufferedRegister($this, __METHOD__, func_get_args()));
            return null;
        }

        $check = self::skipsBindErrors() ? self::getClassLoadCheck() : null;

        try {
            self::startBind(new FailedBind(FailedBind::TYPE_CATEGORY, $identifier, $class, null, []));
            $check?->watch();

            if ($this->hasCategory($identifier) || $this->hasCategory($class)) {
                throw new InvalidArgumentException(
                    sprintf('Provision category %s already registered in the application', $identifier)
                );
            }

            // The check of the class and its data sets is part of the bind.
            $category = new CategoryRegister($identifier, $class);
            $category->enumerateData();
        } catch (Throwable $e) {
            return $this->failBind(FailedBind::TYPE_CATEGORY, $identifier, $class, null, $e);
        } finally {
            $check?->unwatch();
            self::$bindInProgress = null;
        }

        $this->dataEnumerated = false;

        $this->getCategories()->push($category);

        return $category;
    }

    /**
     * Register a provision provider. If registry was loaded from cache, this
     * method will call will be buffered instead, and will return null.
     *
     * @param string|CategoryRegisterInterface $category Category identifier, class or register instance
     * @param string $identifier Unique provider identifier
     * @param string $class Fully-namespaced provider class
     *
     * @throws RegistryError If the provider has a problem
     *
     * @return ProviderRegisterInterface|null Registered provider, if successful
     */
    public function registerProvider($category, string $identifier, string $class): ?ProviderRegisterInterface
    {
        if ($this->wasCached()) {
            $this->getBuffer()->push(new BufferedRegister($this, __METHOD__, func_get_args()));
            return null;
        }

        $categoryName = $category instanceof CategoryRegisterInterface
            ? $category->getIdentifier()
            : (string) $category;

        $check = self::skipsBindErrors() ? self::getClassLoadCheck() : null;

        try {
            self::startBind(new FailedBind(FailedBind::TYPE_PROVIDER, $identifier, $class, $categoryName, []));
            $check?->watch();

            if (!$this->hasCategory($category)) {
                throw new InvalidArgumentException(sprintf(
                    $this->skippedCategory($categoryName)
                        ? 'Provision category %s has a bind error'
                        : 'Provision category %s is not yet registered in the application',
                    $categoryName
                ));
            }

            $category = $this->getCategory($category);
            $categoryName = $category->getIdentifier();

            if ($category->hasProvider($identifier) || $category->hasProvider($class)) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Provision category %s already has provider %s registered',
                        $category->getIdentifier(),
                        $identifier
                    )
                );
            }

            $provider = $category->addProvider($identifier, $class);

            // The check of the class and its data sets is part of the bind.
            try {
                $provider->enumerateData();
            } catch (Throwable $e) {
                $category->removeProvider($provider);

                throw $e;
            }
        } catch (Throwable $e) {
            return $this->failBind(FailedBind::TYPE_PROVIDER, $identifier, $class, $categoryName, $e);
        } finally {
            $check?->unwatch();
            self::$bindInProgress = null;
        }

        $this->dataEnumerated = false;

        return $provider;
    }

    /**
     * Record the bind in progress. PHP code cannot catch a fatal error, but a
     * shutdown function can say which bind had it.
     */
    protected static function startBind(FailedBind $bind): void
    {
        self::$bindInProgress = $bind;

        if (!self::$hintsAtShutdown) {
            self::$hintsAtShutdown = true;

            register_shutdown_function(static function (): void {
                self::reportFatalBindError();
            });
        }
    }

    /**
     * If a fatal error ended the process during a bind, log the bind and how
     * to continue. In a console, also print it to the error output.
     */
    protected static function reportFatalBindError(): void
    {
        $bind = self::$bindInProgress;

        if ($bind === null) {
            return;
        }

        // An error here must not stop the other shutdown functions.
        try {
            $error = error_get_last();

            if ($error === null || !in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
                return;
            }

            if (!self::skipsBindErrors()) {
                $advice = sprintf(
                    'To start without the broken classes and list them, run: %s=%s php artisan upmind:provision:summary',
                    self::BIND_ERRORS_VARIABLE,
                    self::BIND_ERRORS_SKIP
                );
            } elseif (($reason = self::getClassLoadCheck()->getUnavailableReason()) !== null) {
                $advice = sprintf('The registry cannot check classes in a child process: %s.', $reason);
            } else {
                $advice = 'The check of the class in a child process did not find this error.'
                    . ' Correct the class or remove the bind.';
            }

            if (in_array(PHP_SAPI, ['cli', 'phpdbg'], true) && defined('STDERR')) {
                fwrite(STDERR, sprintf(
                    "\nProvision %s (%s): PHP ended the process during this bind.\n%s\n",
                    $bind->name(),
                    $bind->class,
                    $advice
                ));
            }

            self::$logger?->error(
                sprintf(
                    'Provision %s: PHP ended the process during this bind: %s. %s',
                    $bind->name(),
                    rtrim($error['message'], '.'),
                    $advice
                ),
                [
                    'type' => $bind->type,
                    'identifier' => $bind->identifier,
                    'category' => $bind->category,
                    'class' => $bind->class,
                    'skipped' => false,
                ]
            );
        } catch (Throwable) {
            // The hint is not worth a second error.
        }
    }

    /**
     * Log the problems of a bind. Then throw, or skip the bind if the
     * environment says so.
     *
     * @throws RegistryError
     *
     * @return null
     */
    protected function failBind(string $type, string $identifier, string $class, ?string $category, Throwable $cause)
    {
        $problems = $cause instanceof RegistryError ? $cause->getProblems() : [$cause->getMessage()];
        $bind = new FailedBind($type, $identifier, $class, $category, $problems);
        $skip = self::skipsBindErrors();

        foreach ($problems as $problem) {
            self::$logger?->error(sprintf('Provision %s: %s', $bind->name(), $problem), [
                'type' => $type,
                'identifier' => $identifier,
                'category' => $category,
                'class' => $class,
                'skipped' => $skip,
            ]);
        }

        if (!$skip) {
            throw RegistryError::forBind($bind, $cause);
        }

        $this->skipped[] = $bind;

        return null;
    }

    /**
     * Determine whether the registry skipped the given category.
     */
    protected function skippedCategory(string $category): bool
    {
        foreach ($this->skipped as $bind) {
            if (
                $bind->type === FailedBind::TYPE_CATEGORY
                && in_array($category, [$bind->identifier, $bind->class], true)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether the given category has been registered.
     *
     * @param string|CategoryRegisterInterface $category Category identifier, class or register instance
     *
     * @return bool
     */
    public function hasCategory($category): bool
    {
        $this->enumerateData();

        return $this->getCategories()
            ->contains(function (CategoryRegisterInterface $register) use ($category) {
                return $register->is($category);
            });
    }

    /**
     * Get the given category from the registry.
     *
     * @param string|CategoryRegisterInterface $category Category identifier, class or register instance
     *
     * @return CategoryRegisterInterface|null Registered category, if found
     */
    public function getCategory($category): ?CategoryRegisterInterface
    {
        $this->enumerateData();

        return $this->getCategories()
            ->first(function (CategoryRegisterInterface $register) use ($category) {
                return $register->is($category);
            });
    }

    /**
     * Determine whether the given provider has been registered.
     *
     * @param string|CategoryRegisterInterface $category Category identifier, class or register instance
     * @param string|ProviderRegisterInterface $provider Provider identifier, class or register instance
     *
     * @return bool
     */
    public function hasProvider($category, $provider): bool
    {
        $this->enumerateData();

        if (!$category = $this->getCategory($category)) {
            return false;
        }

        return $category->hasProvider($provider);
    }

    /**
     * Get the given provider from the registry.
     *
     * @param string|CategoryRegisterInterface $category Category identifier, class or register instance
     * @param string|ProviderRegisterInterface $provider Provider identifier, class or register instance
     *
     * @return ProviderRegisterInterface|null Registered provider, if found
     */
    public function getProvider($category, $provider): ?ProviderRegisterInterface
    {
        $this->enumerateData();

        if (!$category = $this->getCategory($category)) {
            return null;
        }

        return $category->getProvider($provider);
    }

    /**
     * Get all categories from the registry.
     *
     * @return Collection<array-key, CategoryRegisterInterface>
     */
    public function getCategories(): Collection
    {
        $this->enumerateData();

        if (!isset($this->categories)) {
            $this->categories = new Collection();
        }

        return $this->categories;
    }

    /**
     * Enumerate all category register and sub-register data.
     */
    public function enumerateData(): void
    {
        if ($this->dataEnumerated) {
            return;
        }

        $this->dataEnumerated = true;

        $this->getCategories()->each(function (CategoryRegisterInterface $category) {
            $category->enumerateData();
        });
    }

    /**
     * Get all buffered register calls.
     *
     * @return Collection<array-key, BufferedRegister>
     */
    public function getBuffer(): Collection
    {
        if (!isset($this->buffer)) {
            $this->buffer = new Collection();
        }

        return $this->buffer;
    }

    /**
     * Rebuild the registry from buffered register calls.
     */
    protected function rebuildFromBuffer()
    {
        $this->wasCached = false;
        $this->categories = null;
        $this->skipped = [];

        $this->getBuffer()
            ->each(function (BufferedRegister $buffer) {
                $buffer->execute();
            });

        $this->buffer = null;
    }

    public function __sleep(): array
    {
        if ($this->wasCached()) {
            $this->rebuildFromBuffer();
        }

        $this->enumerateData();

        return [
            'categories',
            'skipped',
        ];
    }

    public function __wakeup()
    {
        $this->wasCached = true;
    }

    public function __debugInfo()
    {
        $return = [
            'categories' => $this->categories ? $this->categories->all() : null,
            'cached' => $this->wasCached,
            'skipped' => $this->skipped,
        ];

        if ($this->wasCached) {
            $return['buffer'] = $this->buffer ? $this->buffer->all() : null;
        }

        return $return;
    }
}
