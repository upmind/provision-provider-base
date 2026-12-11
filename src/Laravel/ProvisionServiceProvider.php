<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Laravel;

use Illuminate\Contracts\Cache\Repository as CacheInterface;
use Illuminate\Support\ServiceProvider as BaseProvider;
use Psr\Log\LoggerInterface;
use Throwable;
use Upmind\ProvisionBase\Registry\Registry;
use Upmind\ProvisionBase\Exception\RegistryError;

/**
 * A laravel service provider with methods for binding Upmind Provisioning
 * Categories and Providers to the Provision Registry.
 */
class ProvisionServiceProvider extends BaseProvider
{
    /**
     * @var string
     */
    public const REGISTRY_CACHE_KEY = 'Upmind/Provision/Registry';

    /**
     * Binds a Category to the provision registry.
     *
     * @param string $identifier Unique category identifier
     * @param string $class Fully namespaced category class name
     *
     * @throws RegistryError If the category has a problem, unless the environment says to skip it
     *
     * @return void
     */
    final protected function bindCategory(string $identifier, string $class): void
    {
        $this->provisionRegistry()->registerCategory($identifier, $class);
    }

    /**
     * Binds a Provider to the provision registry.
     *
     * @param string $category Category identifier or class name
     * @param string $identifier Unique provider identifier
     * @param string $class Fully namespaced provider class name
     *
     * @throws RegistryError If the provider has a problem, unless the environment says to skip it
     *
     * @return void
     */
    final protected function bindProvider(string $category, string $identifier, string $class): void
    {
        $this->provisionRegistry()->registerProvider($category, $identifier, $class);
    }

    /**
     * Obtain singleton instance of the provision registry.
     */
    protected function provisionRegistry(): Registry
    {
        if (!$this->app->has(Registry::class)) {
            $this->bootRegistry();
        }

        return $this->app->make(Registry::class);
    }

    protected function cache(): CacheInterface
    {
        return $this->app->make(CacheInterface::class);
    }

    public function boot()
    {
        if (!$this->app->has(Registry::class)) {
            $this->bootRegistry();
        }
    }

    protected function bootRegistry(): void
    {
        $cache = $this->cache();

        // Attempt to set the Registry instance from cache
        if ($cachedRegistry = $cache->get(self::REGISTRY_CACHE_KEY)) {
            try {
                $registry = unserialize($cachedRegistry, ['allowed_classes' => true]);
            } catch (Throwable) {
                $registry = null;

                $cache->forget(self::REGISTRY_CACHE_KEY);
            }

            if ($registry instanceof Registry) {
                Registry::setInstance($registry);
            }
        }

        try {
            if ($this->app->bound(LoggerInterface::class)) {
                Registry::setLogger($this->app->make(LoggerInterface::class));
            }
        } catch (Throwable) {
            // The registry works with no logger.
        }

        // Bind registry as singleton to container
        $this->app->singleton(Registry::class, function () {
            return Registry::getInstance();
        });
    }
}
