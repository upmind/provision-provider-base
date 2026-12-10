<?php

declare(strict_types=1);

/**
 * Reads a serialized registry in a process that cannot load the test stubs:
 * the category, provider and data set classes. It calls the methods of every
 * register and prints, as JSON, the classes that the registry tried to load.
 *
 * Arguments: the Composer autoload file, then the file of the serialized registry.
 */

use Composer\Autoload\ClassLoader;
use Upmind\ProvisionBase\Registry\Data\DataSetRegister;
use Upmind\ProvisionBase\Registry\Data\FunctionRegister;
use Upmind\ProvisionBase\Registry\Registry;

$arguments = $_SERVER['argv'] ?? null;
$autoload = is_array($arguments) ? ($arguments[1] ?? null) : null;
$file = is_array($arguments) ? ($arguments[2] ?? null) : null;

if (!is_string($autoload) || !is_string($file)) {
    fwrite(STDERR, 'Give the autoload file and the registry file.');
    exit(1);
}

/** @var ClassLoader $loader */
$loader = require $autoload;
$loader->unregister();

$loaded = [];
spl_autoload_register(static function (string $class) use ($loader, &$loaded): void {
    if (str_starts_with($class, 'Upmind\\ProvisionBase\\TestStub\\')) {
        $loaded[] = $class;

        return;
    }

    $loader->loadClass($class);
});

$calls = 0;

$readDataSet = static function (DataSetRegister $dataSet) use (&$calls): array {
    $fields = [];
    foreach ($dataSet->getFields() as $name => $field) {
        $fields[$name] = [
            'label' => $field->getLabel(),
            'description' => $field->getDescription(),
            'identifier' => $field->isIdentifier(),
            'options' => $field->getOptions(),
        ];
        $calls += 4;
    }

    $calls += 6;

    return [
        'class' => $dataSet->getClass(),
        'identifier' => $dataSet->getIdentifier(),
        'label' => $dataSet->getLabel(),
        'description' => $dataSet->getDescription(),
        'rules' => $dataSet->getRules()->expand(),
        'fields' => $fields,
    ];
};

$readFunction = static function (FunctionRegister $function) use (&$calls, $readDataSet): array {
    $calls += 4;

    return [
        'label' => $function->getLabel(),
        'description' => $function->getDescription(),
        'effect' => $function->getEffect()?->name,
        'lifecycle' => $function->getLifecycle()?->name,
        'parameter' => $readDataSet($function->getParameter()),
        'return' => $readDataSet($function->getReturn()),
    ];
};

$result = ['categories' => []];

try {
    $registry = unserialize((string) file_get_contents($file));

    if (!$registry instanceof Registry) {
        throw new RuntimeException('The file does not hold a registry');
    }

    foreach ($registry->getCategories() as $category) {
        $functions = [];
        foreach ($category->getFunctions() as $function) {
            $functions[$function->getName()] = $readFunction($function);
        }

        $providers = [];
        foreach ($category->getProviders() as $provider) {
            $supported = [];
            foreach ($provider->getFunctions() as $function) {
                $supported[$function->getName()] = $provider->supportsFunction($function);
            }

            $calls += 3;
            $providers[$provider->getIdentifier()] = [
                'name' => $provider->getAbout()->name,
                'constructor' => $readFunction($provider->getConstructor()),
                'unsupported' => $provider->getUnsupportedFunctions(),
                'supported' => $supported,
            ];
        }

        $calls++;
        $result['categories'][$category->getIdentifier()] = [
            'name' => $category->getAbout()->name,
            'functions' => $functions,
            'providers' => $providers,
        ];
    }
} catch (Throwable $e) {
    $result['error'] = sprintf('%s: %s', get_class($e), $e->getMessage());
}

$result['was_cached'] = isset($registry) && $registry instanceof Registry && $registry->wasCached();
$result['calls'] = $calls;
$result['loaded'] = $loaded;

echo json_encode($result, JSON_THROW_ON_ERROR);
