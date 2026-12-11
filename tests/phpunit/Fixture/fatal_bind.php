<?php

declare(strict_types=1);

/**
 * Binds a category and a provider in a process that a fatal error can end.
 * Writes each log record to the log file, as one JSON line.
 *
 * Arguments: the Composer autoload file, the log file, then the case:
 * - `bind`: bind a provider class that PHP cannot load.
 * - `skip-no-check`: the same, in the skip mode, with a check that cannot run.
 * - `after`: bind a good provider, then load the class outside a bind.
 * - `none`: bind a good provider.
 */

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Psr\Log\AbstractLogger;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Registry\ClassLoadCheck;
use Upmind\ProvisionBase\Registry\Registry;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredCategory;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredProvider;
use Upmind\ProvisionBase\TestStub\Fatal\MissingMethodProvider;

[, $autoload, $logFile, $case] = $_SERVER['argv'];

require $autoload;

ini_set('display_errors', '0');
unset($_SERVER[Registry::BIND_ERRORS_VARIABLE], $_ENV[Registry::BIND_ERRORS_VARIABLE]);
putenv(Registry::BIND_ERRORS_VARIABLE);

DataSet::setValidatorFactory(new Factory(new Translator(new ArrayLoader(), 'en')));

Registry::setLogger(new class ($logFile) extends AbstractLogger {
    public function __construct(private string $file)
    {
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        file_put_contents(
            $this->file,
            json_encode(['level' => $level, 'message' => (string) $message, 'context' => $context]) . "\n",
            FILE_APPEND
        );
    }
});

if ($case === 'skip-no-check') {
    $_SERVER[Registry::BIND_ERRORS_VARIABLE] = Registry::BIND_ERRORS_SKIP;

    Registry::setClassLoadCheck(new class extends ClassLoadCheck {
        protected function command(string $class, string $marker): ?array
        {
            return $this->setUnavailable('The function proc_open is not available');
        }
    });
}

$registry = new Registry();
$registry->registerCategory('declared', DeclaredCategory::class);
$registry->registerProvider('declared', 'good', DeclaredProvider::class);

if ($case === 'bind' || $case === 'skip-no-check') {
    $registry->registerProvider('declared', 'missing', MissingMethodProvider::class);
}

if ($case === 'after') {
    class_exists(MissingMethodProvider::class);
}

echo 'done';
