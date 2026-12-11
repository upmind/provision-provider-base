<?php

declare(strict_types=1);

/**
 * Child process of `ClassLoadCheck`. Loads the given class, the classes that
 * its methods and properties name, and the data sets below them. Prints the
 * marker and then the result as JSON: the classes it loaded, the class and
 * the PHP message of a fatal error, the PHP version and each included file.
 *
 * Arguments: the marker, the hash algorithm for the files, the class, then
 * each Composer autoload file.
 */

(static function (array $arguments): void {
    [, $marker, $hash, $class] = $arguments;

    $state = new stdClass();
    $state->known = [];
    $state->current = null;
    $state->passed = [];

    $declared = static fn (): array => array_merge(
        get_declared_classes(),
        get_declared_interfaces(),
        get_declared_traits()
    );

    register_shutdown_function(static function () use ($state, $marker, $hash, $declared): void {
        $error = error_get_last();
        $fatal = $state->current !== null
            && $error !== null
            && in_array($error['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true);

        echo "\n", $marker, json_encode([
            'passed' => array_values(array_merge($state->passed, array_diff($declared(), $state->known))),
            'failed' => $fatal ? $state->current : null,
            'error' => $fatal ? $error['message'] : null,
            'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'files' => array_map(
                static fn (string $file): string => (string) @hash_file($hash, $file),
                array_combine(get_included_files(), get_included_files())
            ),
        ], JSON_INVALID_UTF8_SUBSTITUTE);
    });

    foreach (array_slice($arguments, 4) as $file) {
        require $file;
    }

    $state->known = $declared();

    $load = static function (string $name) use ($state): bool {
        $state->current = $name;

        try {
            $exists = class_exists($name) || interface_exists($name, false) || trait_exists($name, false);
        } catch (Throwable) {
            // The parent process can catch this error itself.
            $exists = false;
        }

        $state->current = null;

        if ($exists) {
            $state->passed[] = $name;
        }

        return $exists;
    };

    $names = static function (?ReflectionType $type) use (&$names): array {
        if ($type instanceof ReflectionNamedType) {
            return $type->isBuiltin() || in_array($type->getName(), ['self', 'static', 'parent'], true)
                ? []
                : [$type->getName()];
        }

        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            return array_merge([], ...array_map($names, $type->getTypes()));
        }

        return [];
    };

    $queue = [$class];
    $seen = [];

    while ($queue !== []) {
        $name = array_shift($queue);

        if (isset($seen[strtolower($name)])) {
            continue;
        }

        $seen[strtolower($name)] = true;

        if (!$load($name)) {
            continue;
        }

        // The registry reads the types of the given class and of data sets.
        if ($name !== $class && !is_subclass_of($name, 'Upmind\ProvisionBase\Provider\DataSet\DataSet')) {
            continue;
        }

        $reflection = new ReflectionClass($name);

        foreach ($reflection->getMethods() as $method) {
            array_push($queue, ...$names($method->getReturnType()));

            foreach ($method->getParameters() as $parameter) {
                array_push($queue, ...$names($parameter->getType()));
            }
        }

        foreach ($reflection->getProperties() as $property) {
            array_push($queue, ...$names($property->getType()));
        }
    }
})($argv);
