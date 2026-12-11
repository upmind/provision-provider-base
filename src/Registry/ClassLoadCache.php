<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry;

use Throwable;

/**
 * File cache of the classes that passed the class load check.
 *
 * A child process gives one group: the classes it loaded and each file it
 * included. A group is valid while each of its files keeps its content. The
 * cache does not keep a class that failed.
 */
class ClassLoadCache
{
    /**
     * Hash algorithm for the content of a file. It is fast and not for security.
     */
    public const HASH = 'xxh3';

    /**
     * Each file of the groups, as path and hash of the content.
     *
     * @var list<array{string, string}>
     */
    protected array $files = [];

    /**
     * Each group, as lower-case class names and indexes of files.
     *
     * @var array<int, array{classes: list<string>, files: list<int>}>
     */
    protected array $groups = [];

    /**
     * Index of the group of each class.
     *
     * @var array<string, int>
     */
    protected array $groupOfClass = [];

    /**
     * Whether each file that the cache looked at is as the cache has it.
     *
     * @var array<int, bool>
     */
    protected array $fileUnchanged = [];

    /**
     * Index of each file, by path and hash.
     *
     * @var array<string, int>
     */
    protected array $fileIndexes = [];

    protected bool $loaded = false;

    protected bool $changed = false;

    public function __construct(protected readonly string $path)
    {
    }

    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Determine whether the cache file can be written.
     */
    public function isWritable(): bool
    {
        return is_file($this->path) ? is_writable($this->path) : is_writable(dirname($this->path));
    }

    /**
     * Get the classes of the valid group of the given class. Null if the
     * cache has no such group.
     *
     * @param string $class Lower-case class name
     *
     * @return list<string>|null Lower-case class names
     */
    public function get(string $class): ?array
    {
        $this->load();

        $index = $this->groupOfClass[$class] ?? null;

        if ($index === null) {
            return null;
        }

        if ($this->isValid($index)) {
            return $this->groups[$index]['classes'];
        }

        $this->forgetGroup($index);

        return null;
    }

    /**
     * Add the group of one child process.
     *
     * @param list<string> $classes Lower-case names of the classes it loaded
     * @param array<string, string> $files Hash of the content of each file it included, by path
     */
    public function put(array $classes, array $files): void
    {
        $this->load();

        // A class stays in the group that has it.
        $classes = array_values(array_filter(
            array_unique($classes),
            fn (string $class): bool => !isset($this->groupOfClass[$class])
        ));

        if ($classes === [] || $files === []) {
            return;
        }

        $indexes = [];

        foreach ($files as $path => $hash) {
            $key = $path . '|' . $hash;

            if (!isset($this->fileIndexes[$key])) {
                $this->files[] = [(string) $path, (string) $hash];
                $this->fileIndexes[$key] = array_key_last($this->files);
            }

            $indexes[] = $this->fileIndexes[$key];
        }

        $this->groups[] = ['classes' => $classes, 'files' => $indexes];
        $index = array_key_last($this->groups);

        foreach ($classes as $class) {
            $this->groupOfClass[$class] = $index;
        }

        $this->changed = true;
    }

    /**
     * Write the cache file if the cache changed. Keep the valid groups only.
     *
     * @return bool False if the file cannot be written
     */
    public function save(): bool
    {
        if (!$this->changed) {
            return true;
        }

        $files = [];
        $groups = [];
        $newIndexes = [];

        foreach (array_keys($this->groups) as $index) {
            if (!$this->isValid($index)) {
                continue;
            }

            $group = $this->groups[$index];

            foreach ($group['files'] as $position => $file) {
                if (!isset($newIndexes[$file])) {
                    $files[] = $this->files[$file];
                    $newIndexes[$file] = array_key_last($files);
                }

                $group['files'][$position] = $newIndexes[$file];
            }

            $groups[] = $group;
        }

        try {
            $json = json_encode(['php' => PHP_VERSION, 'files' => $files, 'groups' => $groups], JSON_THROW_ON_ERROR);
            $temporary = $this->path . '.' . bin2hex(random_bytes(6)) . '.tmp';

            // Another process can read the file at the same time. Replace it in one step.
            if (@file_put_contents($temporary, $json, LOCK_EX) === false || !@rename($temporary, $this->path)) {
                @unlink($temporary);

                return false;
            }
        } catch (Throwable) {
            return false;
        }

        $this->changed = false;

        return true;
    }

    /**
     * Delete the cache file and forget each group.
     */
    public function clear(): void
    {
        if (is_file($this->path)) {
            @unlink($this->path);
        }

        $this->files = $this->groups = $this->groupOfClass = $this->fileUnchanged = $this->fileIndexes = [];
        $this->loaded = true;
        $this->changed = false;
    }

    /**
     * Read the cache file one time. A file that is not there, is not valid or
     * is from another PHP version gives an empty cache.
     */
    protected function load(): void
    {
        if ($this->loaded) {
            return;
        }

        $this->loaded = true;

        $json = is_file($this->path) ? @file_get_contents($this->path) : false;
        $data = is_string($json) ? json_decode($json, true) : null;

        if (
            !is_array($data)
            || ($data['php'] ?? null) !== PHP_VERSION
            || !is_array($data['files'] ?? null)
            || !is_array($data['groups'] ?? null)
        ) {
            return;
        }

        foreach ($data['files'] as $file) {
            if (!is_array($file) || !is_string($file[0] ?? null) || !is_string($file[1] ?? null)) {
                return;
            }
        }

        $this->files = array_values($data['files']);

        foreach ($this->files as $index => [$path, $hash]) {
            $this->fileIndexes[$path . '|' . $hash] = $index;
        }

        foreach (array_values($data['groups']) as $index => $group) {
            if (!is_array($group['classes'] ?? null) || !is_array($group['files'] ?? null)) {
                continue;
            }

            $this->groups[$index] = ['classes' => $group['classes'], 'files' => $group['files']];

            foreach ($group['classes'] as $class) {
                if (is_string($class)) {
                    $this->groupOfClass[$class] = $index;
                }
            }
        }
    }

    /**
     * Determine whether each file of the group is as the cache has it.
     */
    protected function isValid(int $group): bool
    {
        foreach ($this->groups[$group]['files'] as $file) {
            if (!is_int($file) || !($this->fileUnchanged[$file] ??= $this->isUnchanged($file))) {
                return false;
            }
        }

        return true;
    }

    protected function isUnchanged(int $file): bool
    {
        if (!isset($this->files[$file])) {
            return false;
        }

        [$path, $hash] = $this->files[$file];

        return is_file($path) && @hash_file(self::HASH, $path) === $hash;
    }

    protected function forgetGroup(int $group): void
    {
        foreach ($this->groups[$group]['classes'] as $class) {
            if (($this->groupOfClass[$class] ?? null) === $group) {
                unset($this->groupOfClass[$class]);
            }
        }

        unset($this->groups[$group]);

        $this->changed = true;
    }
}
