<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry;

use Closure;
use Composer\Autoload\ClassLoader;
use Psr\Log\LogLevel;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;
use Upmind\ProvisionBase\Exception\RegistryError;

/**
 * Loads a class in a child PHP process before this process loads it.
 *
 * PHP cannot catch the fatal error of a class declaration, for example an
 * abstract method that the class does not declare. The child process fails
 * instead, and the check throws an error that the bind can catch.
 */
class ClassLoadCheck
{
    /**
     * Seconds that one child process can run.
     */
    public const TIMEOUT = 30;

    protected const SCRIPT = __DIR__ . '/class-load-check.php';

    /**
     * Lower-case names of the classes that a child process loaded.
     *
     * @var array<string, true>
     */
    protected array $passed = [];

    /**
     * PHP's message for each class that ended a child process, by lower-case
     * class name.
     *
     * @var array<string, string>
     */
    protected array $failed = [];

    /**
     * Why the check cannot run, if it cannot.
     */
    protected ?string $unavailable = null;

    /**
     * Number of child processes that the check started.
     */
    protected int $runs = 0;

    protected bool $checking = false;

    protected ?Closure $autoloader = null;

    protected bool $savesAtShutdown = false;

    /**
     * Whether the watch checks a class that the file cache cannot keep.
     */
    protected bool $always = true;

    /**
     * @param ClassLoadCache|null $cache File cache of the classes that passed, if any
     */
    public function __construct(protected ?ClassLoadCache $cache = null)
    {
        $this->setCache($cache);
    }

    public function getCache(): ?ClassLoadCache
    {
        return $this->cache;
    }

    /**
     * Set the file cache of the classes that passed. The check writes it
     * when the process ends.
     */
    public function setCache(?ClassLoadCache $cache): void
    {
        $this->saveCache();
        $this->cache = $cache;

        if ($cache !== null && !$this->savesAtShutdown) {
            $this->savesAtShutdown = true;

            register_shutdown_function(function (): void {
                $this->saveCache();
            });
        }
    }

    /**
     * Write the file cache, if there is one and it changed.
     */
    public function saveCache(): void
    {
        if ($this->cache !== null && !$this->cache->save()) {
            Registry::getLogger()?->warning(sprintf(
                'Provision registry cannot write the class check cache file %s',
                $this->cache->getPath()
            ));
        }
    }

    /**
     * Check each class that PHP loads from now on.
     *
     * @param bool $always False to check a class only if the file cache can keep the result
     */
    public function watch(bool $always = true): void
    {
        $this->always = $always;

        if ($this->autoloader !== null) {
            return;
        }

        $this->autoloader = function (string $class): void {
            $this->check($class, $this->always);
        };

        spl_autoload_register($this->autoloader, true, true);
    }

    public function unwatch(): void
    {
        if ($this->autoloader !== null) {
            spl_autoload_unregister($this->autoloader);
            $this->autoloader = null;
        }
    }

    /**
     * Check that PHP can load the given class.
     *
     * @param bool $always False to check the class only if the file cache can keep the result.
     *                     Without the cache, each start pays for each child process again.
     *
     * @throws RegistryError If the class ends the child process
     */
    public function check(string $class, bool $always = true): void
    {
        $key = strtolower(ltrim($class, '\\'));

        if (!isset($this->failed[$key])) {
            // The check itself loads classes. Do not check those.
            if (isset($this->passed[$key]) || $this->checking || $this->unavailable !== null) {
                return;
            }

            if (!$this->needsCheck($class)) {
                $this->passed[$key] = true;

                return;
            }

            $cached = $this->cache?->get($key);

            if ($cached !== null) {
                $this->passed += array_fill_keys($cached, true);

                return;
            }

            if (!$always && !$this->cache?->isWritable()) {
                return;
            }

            $this->always = $always;

            $this->checking = true;

            try {
                $result = $this->run($class);
            } finally {
                $this->checking = false;
            }

            // Check a class one time only, with or without a result.
            $this->passed[$key] = true;

            $loaded = array_map('strtolower', $result['passed'] ?? []);
            $this->passed += array_fill_keys($loaded, true);

            if (isset($result['failed'], $result['error'])) {
                $this->failed[strtolower($result['failed'])] = $result['error'];
            } elseif ($result !== null && in_array($key, $loaded, true)) {
                // The cache keeps only a child process that ran to its end.
                $this->cache?->put($loaded, $result['files']);
            }
        }

        if (isset($this->failed[$key])) {
            throw new RegistryError(sprintf('PHP cannot load %s: %s', $class, $this->failed[$key]));
        }
    }

    /**
     * Get the reason that the check cannot run, if it cannot.
     */
    public function getUnavailableReason(): ?string
    {
        return $this->unavailable;
    }

    /**
     * Get the number of child processes that the check started.
     */
    public function getRuns(): int
    {
        return $this->runs;
    }

    /**
     * Determine whether a child process must load the given class. It must
     * not for a name that Composer has no file for, for example a rule name,
     * or for a class of this library.
     */
    protected function needsCheck(string $class): bool
    {
        foreach (ClassLoader::getRegisteredLoaders() as $loader) {
            $file = $loader->findFile($class);

            if ($file !== false) {
                $path = realpath($file);

                return $path === false || !str_starts_with($path, dirname(__DIR__) . DIRECTORY_SEPARATOR);
            }
        }

        return false;
    }

    /**
     * Load the given class in a child process.
     *
     * @return array{passed: list<string>, failed: string|null, error: string|null, php: string, files: array<string, string>}|null Null with no result
     */
    protected function run(string $class): ?array
    {
        try {
            $command = $this->command($class, $marker = bin2hex(random_bytes(8)));

            if ($command === null) {
                return null;
            }

            $this->runs++;

            $process = new Process($command);
            $process->setTimeout(self::TIMEOUT);
            $process->run();

            $output = $process->getOutput();
        } catch (Throwable $e) {
            if (!isset($process)) {
                $this->setUnavailable($e->getMessage());
            }

            return null;
        }

        $position = strrpos($output, $marker);
        $result = $position === false ? null : json_decode(substr($output, $position + strlen($marker)), true);

        if (!is_array($result) || !is_array($result['passed'] ?? null) || !is_array($result['files'] ?? null)) {
            return null;
        }

        // Another PHP version can give another result for the same class.
        if (($result['php'] ?? null) !== $this->version()) {
            return $this->setUnavailable(sprintf(
                'The PHP command line binary %s has the version %s, not %s',
                $command[0],
                is_string($result['php'] ?? null) ? $result['php'] : 'unknown',
                $this->version()
            ));
        }

        return $result;
    }

    /**
     * Get the major and minor PHP version of this process.
     */
    protected function version(): string
    {
        return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    }

    /**
     * Get the command of the child process. Null if the check cannot run.
     *
     * @return list<string>|null
     */
    protected function command(string $class, string $marker): ?array
    {
        if (!function_exists('proc_open')) {
            return $this->setUnavailable('The function proc_open is not available');
        }

        $autoloadFiles = array_values(array_filter(
            array_map(
                static fn (string $vendorDir): string => $vendorDir . '/autoload.php',
                array_keys(ClassLoader::getRegisteredLoaders())
            ),
            'is_file'
        ));

        if ($autoloadFiles === []) {
            return $this->setUnavailable('No Composer autoload file found');
        }

        $php = (new PhpExecutableFinder())->find(false);

        if ($php === false) {
            return $this->setUnavailable('No PHP command line binary found');
        }

        return [
            $php,
            '-d',
            'display_errors=0',
            '-d',
            'log_errors=0',
            self::SCRIPT,
            $marker,
            ClassLoadCache::HASH,
            $class,
            ...$autoloadFiles,
        ];
    }

    /**
     * @return null
     */
    protected function setUnavailable(string $reason)
    {
        $this->unavailable = $reason;

        // Without the skip mode, each start can come here. Do not fill the log.
        Registry::getLogger()?->log(
            $this->always ? LogLevel::WARNING : LogLevel::DEBUG,
            sprintf('Provision registry cannot check classes in a child process: %s', $reason)
        );

        return null;
    }
}
