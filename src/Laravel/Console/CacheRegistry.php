<?php

namespace Upmind\ProvisionBase\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as CacheInterface;
use Illuminate\Contracts\Events\Dispatcher as EventDispatcherInterface;
use Upmind\ProvisionBase\Laravel\Events\RegistryUpdatedEvent;
use Upmind\ProvisionBase\Laravel\ProvisionServiceProvider;
use Upmind\ProvisionBase\Registry\Registry;

/**
 * Clear, re-read + cache the provision registry.
 */
class CacheRegistry extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'upmind:provision:cache {--without-summary : Don\'t output a registry summary}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache the provision registry';

    /**
     * Execute the console command.
     */
    public function handle(Registry $registry, CacheInterface $cache, EventDispatcherInterface $eventDispatcher): int
    {
        $result = $this->cacheRegistry($registry, $cache);

        // Dispatch event to notify listeners that the registry has been updated.
        if ($result === true) {
            $eventDispatcher->dispatch(new RegistryUpdatedEvent());
        }

        if (!$this->option('without-summary')) {
            $this->call('upmind:provision:summary');
        }

        return 0;
    }

    /**
     * Whether, or not, new registry data was written to cache.
     */
    protected function cacheRegistry(Registry $registry, CacheInterface $cache): bool
    {
        if ($registry->wasCached()) {
            $oldHash = sha1((string) $cache->get(ProvisionServiceProvider::REGISTRY_CACHE_KEY));
        }

        if ($registry->getCategories()->isEmpty()) {
            if ($registry->wasCached()) {
                $this->call('upmind:provision:clear', ['--without-summary' => true]);
            }

            return false;
        }

        $this->info('Storing provision registry in cache...');

        // A bind error throws here. The cache then keeps the registry that it has.
        $serializedRegistry = serialize($registry);
        $newHash = sha1($serializedRegistry);

        $cache->forever(ProvisionServiceProvider::REGISTRY_CACHE_KEY, $serializedRegistry);

        $this->info('Done.');

        return !isset($oldHash) || $oldHash !== $newHash;
    }
}
