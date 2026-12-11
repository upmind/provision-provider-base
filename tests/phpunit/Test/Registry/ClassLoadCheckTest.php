<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Registry;

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Upmind\ProvisionBase\Exception\RegistryError;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Registry\ClassLoadCache;
use Upmind\ProvisionBase\Registry\ClassLoadCheck;
use Upmind\ProvisionBase\Registry\Registry;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredCategory;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredProvider;
use Upmind\ProvisionBase\TestStub\Fatal\BadDataSet;
use Upmind\ProvisionBase\TestStub\Fatal\BadDataSetProvider;
use Upmind\ProvisionBase\TestStub\Fatal\BadSignatureProvider;
use Upmind\ProvisionBase\TestStub\Fatal\MissingMethodProvider;

/**
 * The classes of `TestStub\Fatal` end the PHP process that loads them. Do
 * not load them in a test.
 */
class ClassLoadCheckTest extends TestCase
{
    private Registry $registry;

    private ClassLoadCheck $check;

    /**
     * @var list<ClassLoadCache>
     */
    private array $caches = [];

    private string $cacheFile;

    /**
     * @var AbstractLogger&object{records: list<array{string, string}>}
     */
    private AbstractLogger $logger;

    protected function setUp(): void
    {
        DataSet::setValidatorFactory(new Factory(new Translator(new ArrayLoader(), 'en')));

        $this->registry = new Registry();
        $this->check = new ClassLoadCheck();
        $this->cacheFile = sys_get_temp_dir() . '/provision-class-check-test-' . bin2hex(random_bytes(6)) . '.json';
        $this->logger = new class extends AbstractLogger {
            /**
             * @var list<array{string, string}>
             */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [(string) $level, (string) $message];
            }
        };

        Registry::setClassLoadCheck($this->check);
        Registry::setLogger($this->logger);
    }

    protected function tearDown(): void
    {
        $this->check->unwatch();

        foreach ($this->caches as $cache) {
            $cache->clear();
        }

        Registry::setClassLoadCheck(null);
        Registry::setLogger(null);
        DataSet::setValidatorFactory(null);
        $this->setMode(null);
    }

    public function testCheckThrowsForAClassWithoutAnAbstractMethod(): void
    {
        try {
            $this->check->check(MissingMethodProvider::class);
            $this->fail('The check must throw');
        } catch (RegistryError $e) {
            $this->assertStringStartsWith(
                'PHP cannot load ' . MissingMethodProvider::class . ': Class ' . MissingMethodProvider::class
                    . ' contains 1 abstract method',
                $e->getMessage()
            );
            $this->assertStringContainsString(DeclaredCategory::class . '::getInfo', $e->getMessage());
        }

        $this->assertFalse(class_exists(MissingMethodProvider::class, false));
    }

    public function testCheckThrowsForAClassWithAnIncompatibleSignature(): void
    {
        $this->expectException(RegistryError::class);
        $this->expectExceptionMessage(
            'PHP cannot load ' . BadSignatureProvider::class . ': Declaration of ' . BadSignatureProvider::class
                . '::create('
        );

        $this->check->check(BadSignatureProvider::class);
    }

    public function testCheckOfAClassFindsABrokenDataSetOfItsSignatures(): void
    {
        // The provider class loads. The data set of its constructor does not.
        $this->check->check(BadDataSetProvider::class);

        $this->assertSame(1, $this->check->getRuns());

        try {
            $this->check->check(BadDataSet::class);
            $this->fail('The check must throw');
        } catch (RegistryError $e) {
            $this->assertStringContainsString('Type of ' . BadDataSet::class . '::$username must be string', $e->getMessage());
        }

        // The first child process gave the result.
        $this->assertSame(1, $this->check->getRuns());
    }

    public function testCheckRunsOneTimeForAClass(): void
    {
        foreach ([1, 2] as $ignored) {
            try {
                $this->check->check(MissingMethodProvider::class);
                $this->fail('The check must throw');
            } catch (RegistryError) {
                // Expected.
            }
        }

        $this->check->check(DeclaredProvider::class);
        $this->check->check('\\' . strtoupper(DeclaredProvider::class));
        // The child process of the provider loads its category and data sets.
        $this->check->check(DeclaredCategory::class);
        $this->check->check(Account::class);

        $this->assertSame(2, $this->check->getRuns());
    }

    public function testCheckStartsNoProcessForARuleNameOrALibraryClass(): void
    {
        $this->check->check('required');
        $this->check->check('No\\Such\\Provider');
        $this->check->check(Registry::class);

        $this->assertSame(0, $this->check->getRuns());
    }

    public function testSkipModeSkipsAClassThatPhpCannotLoad(): void
    {
        $this->requireChildProcess($this->check);
        $this->setMode('skip');

        $this->assertNotNull($this->registry->registerCategory('declared', DeclaredCategory::class));
        $this->assertNull($this->registry->registerProvider('declared', 'missing', MissingMethodProvider::class));
        $this->assertNull($this->registry->registerProvider('declared', 'signature', BadSignatureProvider::class));
        $this->assertNull($this->registry->registerProvider('declared', 'data-set', BadDataSetProvider::class));
        $this->assertNotNull($this->registry->registerProvider('declared', 'good', DeclaredProvider::class));

        $skipped = $this->registry->getSkippedBinds();

        $this->assertCount(3, $skipped);
        $this->assertSame('provider declared/missing', $skipped[0]->name());
        $this->assertCount(1, $skipped[0]->problems);
        $this->assertStringStartsWith('PHP cannot load ' . MissingMethodProvider::class, $skipped[0]->problems[0]);
        $this->assertStringStartsWith('PHP cannot load ' . BadSignatureProvider::class, $skipped[1]->problems[0]);
        $this->assertStringContainsString('PHP cannot load ' . BadDataSet::class, implode("\n", $skipped[2]->problems));

        $this->assertSame(['good'], array_keys($this->providers()));
        $this->assertSame(
            ['error', 'Provision provider declared/missing: ' . $skipped[0]->problems[0]],
            $this->logger->records[0]
        );
    }

    public function testCheckDoesNotStayActiveAfterABind(): void
    {
        $this->requireChildProcess($this->check);
        $this->setMode('skip');

        $this->registry->registerCategory('declared', DeclaredCategory::class);
        $this->registry->registerProvider('declared', 'missing', MissingMethodProvider::class);

        $runs = $this->check->getRuns();

        $this->assertFalse(class_exists('Upmind\\ProvisionBase\\TestStub\\Fatal\\NoSuchClass'));
        $this->assertSame($runs, $this->check->getRuns());
    }

    public function testDefaultModeThrowsABindErrorForAClassThatPhpCannotLoad(): void
    {
        $check = $this->checkWithCache();
        $this->requireChildProcess($check);

        Registry::setClassLoadCheck($check);

        $this->registry->registerCategory('declared', DeclaredCategory::class);

        try {
            $this->registry->registerProvider('declared', 'missing', MissingMethodProvider::class);
            $this->fail('The bind must throw');
        } catch (RegistryError $e) {
            $this->assertStringStartsWith(
                'Provision provider declared/missing (' . MissingMethodProvider::class . ') has 1 problem:'
                    . "\n- PHP cannot load " . MissingMethodProvider::class . ': ',
                $e->getMessage()
            );
            $this->assertStringEndsWith('set the environment variable PROVISION_BIND_ERRORS=skip.', $e->getMessage());
        }

        $this->assertNotNull($this->registry->registerProvider('declared', 'good', DeclaredProvider::class));
    }

    public function testDefaultModeStartsNoProcessWithoutACacheFile(): void
    {
        $this->registry->registerCategory('declared', DeclaredCategory::class);
        $this->registry->registerProvider('declared', 'good', DeclaredProvider::class);

        $this->check->check(MissingMethodProvider::class, false);

        $this->assertSame(0, $this->check->getRuns());
    }

    public function testDefaultModeStartsNoProcessIfTheCacheFileCannotBeWritten(): void
    {
        $this->cacheFile = sys_get_temp_dir() . '/no-such-directory-' . bin2hex(random_bytes(6)) . '/check.json';

        $check = $this->checkWithCache();
        $check->check(MissingMethodProvider::class, false);
        $check->saveCache();

        $this->assertSame(0, $check->getRuns());
        $this->assertSame([], $this->logger->records);
    }

    public function testDefaultModeUsesACacheFileThatCannotBeWritten(): void
    {
        $first = $this->checkWithCache();
        $first->check(DeclaredProvider::class);
        $first->saveCache();

        chmod($this->cacheFile, 0444);

        if (is_writable($this->cacheFile)) {
            $this->markTestSkipped('This user can write a read-only file');
        }

        $second = $this->checkWithCache();
        $second->check(DeclaredProvider::class, false);
        $second->check(MissingMethodProvider::class, false);

        $this->assertSame(0, $second->getRuns());
    }

    public function testCheckThatCannotRunLogsOneWarningAndPasses(): void
    {
        $check = new class extends ClassLoadCheck {
            protected function command(string $class, string $marker): ?array
            {
                return $this->setUnavailable('The function proc_open is not available');
            }
        };

        $check->check(MissingMethodProvider::class);
        $check->check(BadSignatureProvider::class);

        $this->assertSame('The function proc_open is not available', $check->getUnavailableReason());
        $this->assertSame(0, $check->getRuns());
        $this->assertSame(
            [['warning', 'Provision registry cannot check classes in a child process: The function proc_open is not available']],
            $this->logger->records
        );
    }

    public function testCheckThatCannotRunLogsAtTheDebugLevelWithoutTheSkipMode(): void
    {
        $check = new class (new ClassLoadCache($this->cacheFile)) extends ClassLoadCheck {
            protected function command(string $class, string $marker): ?array
            {
                return $this->setUnavailable('The function proc_open is not available');
            }
        };

        $check->check(DeclaredProvider::class, false);

        $this->assertSame('debug', $this->logger->records[0][0] ?? null);
    }

    public function testCheckDoesNotUseAChildProcessOfAnotherPhpVersion(): void
    {
        $check = new class extends ClassLoadCheck {
            protected function version(): string
            {
                return '0.0';
            }
        };

        $check->check(MissingMethodProvider::class);
        $check->check(BadSignatureProvider::class);

        $this->assertSame(1, $check->getRuns());
        $this->assertStringEndsWith(
            sprintf('has the version %d.%d, not 0.0', PHP_MAJOR_VERSION, PHP_MINOR_VERSION),
            (string) $check->getUnavailableReason()
        );
        $this->assertCount(1, $this->logger->records);
    }

    public function testCacheFileKeepsTheClassesThatPassed(): void
    {
        $first = $this->checkWithCache();
        $first->check(DeclaredProvider::class);
        $first->saveCache();

        $this->assertSame(1, $first->getRuns());
        $this->assertFileExists($this->cacheFile);

        $second = $this->checkWithCache();
        $second->check(DeclaredProvider::class);
        $second->check(DeclaredCategory::class);
        $second->check(Account::class);

        $this->assertSame(0, $second->getRuns());
    }

    public function testCacheDoesNotUseAGroupWithAChangedFile(): void
    {
        $first = $this->checkWithCache();
        $first->check(DeclaredProvider::class);
        $first->saveCache();

        // Give the file of the provider class another content hash.
        $this->editCacheFile(function (array $data): array {
            foreach ($data['files'] as $index => [$path]) {
                if (str_ends_with($path, 'DeclaredProvider.php')) {
                    $data['files'][$index][1] = 'changed';
                }
            }

            return $data;
        });

        $second = $this->checkWithCache();
        $second->check(DeclaredProvider::class);
        $second->saveCache();

        $this->assertSame(1, $second->getRuns());

        $third = $this->checkWithCache();
        $third->check(DeclaredProvider::class);

        $this->assertSame(0, $third->getRuns());
    }

    public function testCacheDoesNotKeepAClassThatFailed(): void
    {
        foreach ([1, 2] as $ignored) {
            $check = $this->checkWithCache();

            try {
                $check->check(MissingMethodProvider::class);
                $this->fail('The check must throw');
            } catch (RegistryError) {
                // Expected.
            }

            // The child process of this class ends at the data set of its constructor.
            $check->check(BadDataSetProvider::class);
            $check->saveCache();

            $this->assertSame(2, $check->getRuns());
        }
    }

    public function testCacheOfAnotherPhpVersionIsEmpty(): void
    {
        $first = $this->checkWithCache();
        $first->check(DeclaredProvider::class);
        $first->saveCache();

        $this->editCacheFile(fn (array $data): array => ['php' => '0.0.0'] + $data);

        $second = $this->checkWithCache();
        $second->check(DeclaredProvider::class);

        $this->assertSame(1, $second->getRuns());
    }

    public function testCacheFileThatIsNotValidIsEmpty(): void
    {
        file_put_contents($this->cacheFile, '{"php": ');

        $first = $this->checkWithCache();
        $first->check(DeclaredProvider::class);
        $first->saveCache();

        $this->assertSame(1, $first->getRuns());

        $second = $this->checkWithCache();
        $second->check(DeclaredProvider::class);

        $this->assertSame(0, $second->getRuns());
    }

    public function testCacheFileThatCannotBeWrittenLogsAWarning(): void
    {
        $this->cacheFile = sys_get_temp_dir() . '/no-such-directory-' . bin2hex(random_bytes(6)) . '/check.json';

        $check = $this->checkWithCache();
        $check->check(DeclaredProvider::class);
        $check->saveCache();

        $this->assertSame(
            [['warning', 'Provision registry cannot write the class check cache file ' . $this->cacheFile]],
            $this->logger->records
        );
    }

    public function testClearDeletesTheCacheFile(): void
    {
        $check = $this->checkWithCache();
        $check->check(DeclaredProvider::class);
        $check->saveCache();
        $check->getCache()?->clear();

        $this->assertFileDoesNotExist($this->cacheFile);

        $second = $this->checkWithCache();
        $second->check(DeclaredProvider::class);

        $this->assertSame(1, $second->getRuns());
    }

    /**
     * A test that loads a `TestStub\Fatal` class through the registry ends
     * the test run if no child process can check the class first.
     */
    private function requireChildProcess(ClassLoadCheck $check): void
    {
        $check->check(DeclaredProvider::class);

        if ($check->getUnavailableReason() !== null) {
            $this->markTestSkipped($check->getUnavailableReason());
        }
    }

    private function checkWithCache(): ClassLoadCheck
    {
        return new ClassLoadCheck($this->caches[] = new ClassLoadCache($this->cacheFile));
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $edit
     */
    private function editCacheFile(callable $edit): void
    {
        $data = json_decode((string) file_get_contents($this->cacheFile), true);

        file_put_contents($this->cacheFile, json_encode($edit($data)));
    }

    /**
     * @return array<string, string> Class of each provider of the category, by identifier
     */
    private function providers(): array
    {
        $providers = [];

        foreach ($this->registry->getCategory('declared')?->getProviders() ?? [] as $provider) {
            $providers[$provider->getIdentifier()] = $provider->getClass();
        }

        return $providers;
    }

    private function setMode(?string $mode): void
    {
        if ($mode === null) {
            unset($_SERVER[Registry::BIND_ERRORS_VARIABLE]);
        } else {
            $_SERVER[Registry::BIND_ERRORS_VARIABLE] = $mode;
        }
    }
}
