<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Registry;

use Composer\Autoload\ClassLoader;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Registry\Registry;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredCategory;
use Upmind\ProvisionBase\TestStub\Declared\DeclaredProvider;
use Upmind\ProvisionBase\TestStub\Declared\Inferred;

/**
 * A registry from the cache must give all of its data without the category,
 * provider and data set classes. The test reads a serialized registry in a
 * process that cannot load those classes.
 */
class CachedRegistryTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private static array $result;

    public static function setUpBeforeClass(): void
    {
        DataSet::setValidatorFactory(new Factory(new Translator(new ArrayLoader(), 'en')));

        $registry = new Registry();
        $registry->registerCategory('declared', DeclaredCategory::class);
        $registry->registerProvider('declared', 'declared-provider', DeclaredProvider::class);

        $file = (string) tempnam(sys_get_temp_dir(), 'registry');
        file_put_contents($file, serialize($registry));

        try {
            self::$result = self::readWithoutTheClasses($file);
        } finally {
            unlink($file);
            DataSet::setValidatorFactory(null);
        }
    }

    public function testCachedRegistryDoesNotLoadAClass(): void
    {
        $this->assertArrayNotHasKey('error', self::$result);
        $this->assertSame([], self::$result['loaded']);
        $this->assertTrue(self::$result['was_cached']);
        $this->assertGreaterThan(100, self::$result['calls']);
    }

    public function testCachedRegistryHasTheCategoryAndProviderData(): void
    {
        $category = self::$result['categories']['declared'];
        $provider = $category['providers']['declared-provider'];

        $this->assertSame('Declared Category', $category['name']);
        $this->assertSame('Declared Provider', $provider['name']);
        $this->assertSame(['getInfo' => 'This provider cannot read an account.'], $provider['unsupported']);
        $this->assertSame(['create' => true, 'getInfo' => false], $provider['supported']);
        $this->assertSame(Inferred::class, $provider['constructor']['parameter']['class']);
    }

    public function testCachedRegistryHasTheFunctionMetadata(): void
    {
        $create = self::$result['categories']['declared']['functions']['create'];

        $this->assertSame('Create', $create['label']);
        $this->assertSame('Create an account.', $create['description']);
        $this->assertSame('Write', $create['effect']);
    }

    public function testCachedRegistryHasTheDataSetRulesAndMetadata(): void
    {
        $create = self::$result['categories']['declared']['functions']['create'];
        $parameter = $create['parameter'];
        $return = $create['return'];

        $this->assertSame(Inferred::rules()->expand(), $parameter['rules']);
        $this->assertSame(Account::rules()->expand(), $return['rules']);
        $this->assertSame('Account information', $return['label']);
        $this->assertSame('Primary domain', $return['fields']['domain']['label']);
        $this->assertTrue($return['fields']['username']['identifier']);
        $this->assertFalse($return['fields']['username']['sensitive']);
        $this->assertTrue($return['fields']['customer_id']['sensitive']);
        $this->assertSame(
            [['value' => 'monthly', 'label' => 'Monthly'], ['value' => '4wd', 'label' => '4-Wheel Drive']],
            $parameter['fields']['plan']['options']
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function readWithoutTheClasses(string $file): array
    {
        $autoload = dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName(), 2) . '/autoload.php';
        $script = dirname(__DIR__, 2) . '/Fixture/read_cached_registry.php';

        $process = proc_open([PHP_BINARY, $script, $autoload, $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            self::fail('The process did not start');
        }

        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        proc_close($process);

        $result = json_decode($output, true);

        if (!is_array($result)) {
            self::fail(sprintf("The process did not return JSON.\n%s\n%s", $output, $errors));
        }

        return $result;
    }
}
