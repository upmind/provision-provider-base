<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Registry;

use Illuminate\Container\Container;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Console\Tester\CommandTester;
use Upmind\ProvisionBase\Exception\RegistryError;
use Upmind\ProvisionBase\Laravel\Console\SummarizeRegistry;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Registry\Data\FailedBind;
use Upmind\ProvisionBase\Registry\Registry;
use Upmind\ProvisionBase\TestStub\Declared\BadRules;
use Upmind\ProvisionBase\TestStub\Declared\BrokenCategory;
use Upmind\ProvisionBase\TestStub\Declared\BrokenProvider;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredCategory;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredProvider;
use Upmind\ProvisionBase\TestStub\Declared\Mismatched;

class BindErrorTest extends TestCase
{
    private Registry $registry;

    /**
     * @var AbstractLogger&object{records: list<array{string, string, array<string, mixed>}>}
     */
    private AbstractLogger $logger;

    protected function setUp(): void
    {
        DataSet::setValidatorFactory(new Factory(new Translator(new ArrayLoader(), 'en')));

        $this->registry = new Registry();
        $this->logger = new class extends AbstractLogger {
            /**
             * @var list<array{string, string, array<string, mixed>}>
             */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [(string) $level, (string) $message, $context];
            }
        };

        Registry::setLogger($this->logger);
    }

    protected function tearDown(): void
    {
        Registry::setLogger(null);
        DataSet::setValidatorFactory(null);
        $this->setMode(null);
    }

    public function testCategoryWithABadDataSetFailsAtItsOwnBind(): void
    {
        try {
            $this->registry->registerCategory('broken', BrokenCategory::class);
            $this->fail('The bind must throw');
        } catch (RegistryError $e) {
            $this->assertStringStartsWith(
                'Provision category broken (' . BrokenCategory::class . ') has 13 problems:',
                $e->getMessage()
            );
            $this->assertStringContainsString('PROVISION_BIND_ERRORS=skip', $e->getMessage());
            $this->assertSame(FailedBind::TYPE_CATEGORY, $e->getBind()?->type);
        }

        $this->assertFalse($this->registry->hasCategory('broken'));
    }

    public function testBindErrorHasTheProblemsOfEachDataSetOnce(): void
    {
        $problems = $this->problemsOf(fn () => $this->registry->registerCategory('broken', BrokenCategory::class));

        // Two functions use BadRules. Its problems are in the list once.
        $this->assertCount(13, $problems);
        $this->assertCount(7, preg_grep('/^' . preg_quote(BadRules::class, '/') . '::/', $problems));
        $this->assertCount(6, preg_grep('/^' . preg_quote(Mismatched::class, '/') . '::/', $problems));
    }

    public function testGoodCategoryBindsAfterABindError(): void
    {
        $this->problemsOf(fn () => $this->registry->registerCategory('broken', BrokenCategory::class));

        $this->assertNotNull($this->registry->registerCategory('declared', DeclaredCategory::class));
        $this->assertSame(['declared'], $this->categories());
    }

    public function testProviderWithABadConfigurationFailsAtItsOwnBind(): void
    {
        $this->registry->registerCategory('declared', DeclaredCategory::class);

        try {
            $this->registry->registerProvider('declared', 'broken', BrokenProvider::class);
            $this->fail('The bind must throw');
        } catch (RegistryError $e) {
            $this->assertStringStartsWith(
                'Provision provider declared/broken (' . BrokenProvider::class . ') has 7 problems:',
                $e->getMessage()
            );
            $this->assertSame('declared', $e->getBind()?->category);
        }

        $this->assertFalse($this->registry->hasProvider('declared', 'broken'));
        $this->assertNotNull($this->registry->registerProvider('declared', 'good', DeclaredProvider::class));
    }

    public function testBindErrorOfAnotherKindIsOneProblem(): void
    {
        $this->assertSame(
            ['CategoryRegister missing class not found'],
            $this->problemsOf(fn () => $this->registry->registerCategory('missing', 'No\\Such\\Category'))
        );

        $this->assertSame(
            ['Provision category nowhere is not yet registered in the application'],
            $this->problemsOf(fn () => $this->registry->registerProvider('nowhere', 'good', DeclaredProvider::class))
        );
    }

    public function testEachProblemIsLogged(): void
    {
        $problems = $this->problemsOf(fn () => $this->registry->registerCategory('broken', BrokenCategory::class));

        $this->assertCount(13, $this->logger->records);

        [$level, $message, $context] = $this->logger->records[0];

        $this->assertSame('error', $level);
        $this->assertSame('Provision category broken: ' . $problems[0], $message);
        $this->assertSame(
            [
                'type' => 'category',
                'identifier' => 'broken',
                'category' => null,
                'class' => BrokenCategory::class,
                'skipped' => false,
            ],
            $context
        );
    }

    public function testSkipModeDoesNotRegisterTheClass(): void
    {
        $this->setMode('skip');

        $this->assertNull($this->registry->registerCategory('broken', BrokenCategory::class));
        $this->assertNotNull($this->registry->registerCategory('declared', DeclaredCategory::class));
        $this->assertNull($this->registry->registerProvider('declared', 'broken', BrokenProvider::class));
        $this->assertNotNull($this->registry->registerProvider('declared', 'good', DeclaredProvider::class));

        $this->assertSame(['declared'], $this->categories());
        $this->assertFalse($this->registry->hasProvider('declared', 'broken'));
        $this->assertTrue($this->registry->hasProvider('declared', 'good'));

        $skipped = $this->registry->getSkippedBinds();

        $this->assertSame(['category broken', 'provider declared/broken'], $this->names($skipped));
        $this->assertCount(13, $skipped[0]->problems);
        $this->assertCount(7, $skipped[1]->problems);
        $this->assertCount(20, $this->logger->records);
        $this->assertTrue($this->logger->records[0][2]['skipped']);
    }

    public function testSkipModeSkipsTheProvidersOfASkippedCategory(): void
    {
        $this->setMode('skip');

        $this->registry->registerCategory('broken', BrokenCategory::class);

        $this->assertNull($this->registry->registerProvider('broken', 'any', DeclaredProvider::class));
        $this->assertNull($this->registry->registerProvider(BrokenCategory::class, 'other', DeclaredProvider::class));

        $skipped = $this->registry->getSkippedBinds();

        $this->assertCount(3, $skipped);
        $this->assertSame(['Provision category broken has a bind error'], $skipped[1]->problems);
        $this->assertSame(
            ['Provision category ' . BrokenCategory::class . ' has a bind error'],
            $skipped[2]->problems
        );
    }

    public function testOtherValueOfTheVariableThrows(): void
    {
        foreach (['', '1', 'true', 'SKIP', 'throw'] as $value) {
            $this->setMode($value);

            $this->assertFalse(Registry::skipsBindErrors(), $value);
        }

        $this->expectException(RegistryError::class);

        $this->registry->registerCategory('broken', BrokenCategory::class);
    }

    public function testCachedRegistryKeepsTheSkippedBinds(): void
    {
        $this->setMode('skip');

        $this->registry->registerCategory('declared', DeclaredCategory::class);
        $this->registry->registerCategory('broken', BrokenCategory::class);

        /** @var Registry $cached */
        $cached = unserialize(serialize($this->registry));

        $this->assertTrue($cached->wasCached());
        $this->assertSame(['category broken'], $this->names($cached->getSkippedBinds()));
        $this->assertCount(13, $cached->getSkippedBinds()[0]->problems);
    }

    public function testBufferedBindFailsWhenTheRegistryIsBuilt(): void
    {
        $this->registry->registerCategory('declared', DeclaredCategory::class);

        /** @var Registry $cached */
        $cached = unserialize(serialize($this->registry));

        // A registry from the cache keeps the bind for the next build.
        $this->assertNull($cached->registerCategory('declared', DeclaredCategory::class));
        $this->assertNull($cached->registerCategory('broken', BrokenCategory::class));
        $this->assertSame([], $this->logger->records);

        $this->assertCount(13, $this->problemsOf(fn () => serialize($cached)));
    }

    public function testBufferedBindIsSkippedInSkipMode(): void
    {
        $this->registry->registerCategory('declared', DeclaredCategory::class);

        /** @var Registry $cached */
        $cached = unserialize(serialize($this->registry));
        $cached->registerCategory('declared', DeclaredCategory::class);
        $cached->registerCategory('broken', BrokenCategory::class);

        $this->setMode('skip');

        /** @var Registry $rebuilt */
        $rebuilt = unserialize(serialize($cached));

        $this->assertTrue($rebuilt->hasCategory('declared'));
        $this->assertFalse($rebuilt->hasCategory('broken'));
        $this->assertSame(['category broken'], $this->names($rebuilt->getSkippedBinds()));
    }

    public function testSummaryCommandShowsTheSkippedBinds(): void
    {
        $this->setMode('skip');

        $this->registry->registerCategory('declared', DeclaredCategory::class);
        $this->registry->registerProvider('declared', 'broken', BrokenProvider::class);

        [$code, $output] = $this->runSummary();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Provision registry contains 1 Categories and 0 Providers.', $output);
        $this->assertStringContainsString('Provision registry skipped 1 class with bind errors:', $output);
        $this->assertStringContainsString('Provider declared/broken (' . BrokenProvider::class . ')', $output);
        $this->assertStringContainsString(
            '  - ' . BadRules::class . '::$username has the rule required|max:5.',
            $output
        );
    }

    public function testSummaryCommandOfAnEmptyRegistryShowsTheSkippedBinds(): void
    {
        $this->setMode('skip');

        $this->registry->registerCategory('broken', BrokenCategory::class);

        [$code, $output] = $this->runSummary();

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Category broken (' . BrokenCategory::class . ')', $output);
    }

    public function testSummaryCommandSucceedsWithNoSkippedBinds(): void
    {
        $this->registry->registerCategory('declared', DeclaredCategory::class);

        [$code, $output] = $this->runSummary();

        $this->assertSame(0, $code);
        $this->assertStringNotContainsString('skipped', $output);
    }

    /**
     * @return array{int, string}
     */
    private function runSummary(): array
    {
        // The command asks the application if a test runs.
        $container = new class extends Container {
            public function runningUnitTests(): bool
            {
                return true;
            }
        };
        $container->instance(Registry::class, $this->registry);

        $command = new SummarizeRegistry();
        $command->setLaravel($container);

        $tester = new CommandTester($command);
        $code = $tester->execute([]);

        return [$code, $tester->getDisplay()];
    }

    /**
     * @param list<FailedBind> $binds
     *
     * @return list<string>
     */
    private function names(array $binds): array
    {
        return array_map(static fn (FailedBind $bind): string => $bind->name(), $binds);
    }

    /**
     * @return list<string>
     */
    private function problemsOf(callable $bind): array
    {
        try {
            $bind();
        } catch (RegistryError $e) {
            return $e->getProblems();
        }

        $this->fail('The bind must throw');
    }

    /**
     * @return list<string>
     */
    private function categories(): array
    {
        $identifiers = [];

        foreach ($this->registry->getCategories() as $category) {
            $identifiers[] = $category->getIdentifier();
        }

        return $identifiers;
    }

    private function setMode(?string $mode): void
    {
        if ($mode === null) {
            unset($_SERVER[Registry::BIND_ERRORS_VARIABLE]);

            return;
        }

        $_SERVER[Registry::BIND_ERRORS_VARIABLE] = $mode;
    }
}
