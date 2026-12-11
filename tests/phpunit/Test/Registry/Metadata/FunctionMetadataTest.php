<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Registry\Metadata;

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use Upmind\ProvisionBase\Provider;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Registry\Data\CategoryRegister;
use Upmind\ProvisionBase\Registry\Data\ProviderRegister;
use Upmind\ProvisionBase\Registry\Metadata\Effect;
use Upmind\ProvisionBase\Registry\Metadata\Lifecycle;
use Upmind\ProvisionBase\Registry\Metadata\ProvisionFunction;
use Upmind\ProvisionBase\TestStub\Metadata\MetadataCategory;
use Upmind\ProvisionBase\TestStub\Metadata\MetadataProvider;
use Upmind\ProvisionBase\TestStub\TestDataSet;

class FunctionMetadataTest extends TestCase
{
    private CategoryRegister $category;
    private ProviderRegister $provider;

    protected function setUp(): void
    {
        DataSet::setValidatorFactory(new Factory(new Translator(new ArrayLoader(), 'en')));

        $this->category = new CategoryRegister('metadata', MetadataCategory::class);
        $this->provider = $this->category->addProvider('metadata-provider', MetadataProvider::class);
    }

    protected function tearDown(): void
    {
        DataSet::setValidatorFactory(null);
    }

    public function testFunctionHasTheMetadataOfTheCategoryMethod(): void
    {
        $function = $this->category->getFunction('create');

        $this->assertInstanceOf(ProvisionFunction::class, $function->getMetadata());
        $this->assertSame(Effect::Write, $function->getEffect());
        $this->assertSame(Lifecycle::Setup, $function->getLifecycle());
        $this->assertSame('Create a service for a new order.', $function->getDescription());
    }

    public function testFunctionNameGivesTheDefaultLabel(): void
    {
        $this->assertSame('Create', $this->category->getFunction('create')->getLabel());
        $this->assertSame('Get information', $this->category->getFunction('getInfo')->getLabel());
        $this->assertSame('Change package', $this->category->getFunction('changePackage')->getLabel());
    }

    public function testFunctionWithoutTheAttributeHasNoMetadata(): void
    {
        $function = $this->category->getFunction('changePackage');

        $this->assertNull($function->getMetadata());
        $this->assertNull($function->getEffect());
        $this->assertNull($function->getLifecycle());
        $this->assertNull($function->getDescription());
    }

    public function testFunctionWithoutALifecycleStage(): void
    {
        $function = $this->category->getFunction('getInfo');

        $this->assertSame(Effect::Read, $function->getEffect());
        $this->assertNull($function->getLifecycle());
    }

    public function testProviderListsItsUnsupportedFunctions(): void
    {
        $this->assertSame(
            ['changePackage' => null, 'grantReseller' => 'This provider has no reseller accounts.'],
            $this->provider->getUnsupportedFunctions()
        );
    }

    public function testProviderSupportsTheOtherFunctions(): void
    {
        $this->assertTrue($this->provider->supportsFunction('create'));
        $this->assertFalse($this->provider->supportsFunction('changePackage'));
        $this->assertFalse($this->provider->supportsFunction('grantReseller'));
        $this->assertFalse($this->provider->supportsFunction('notAFunction'));
        $this->assertTrue($this->provider->hasFunction('changePackage'));
    }

    public function testMetadataSurvivesSerialization(): void
    {
        $this->category->enumerateData();

        /** @var CategoryRegister $category */
        $category = unserialize(serialize($this->category));
        $function = $category->getFunction('terminate');

        $this->assertSame(Effect::Destructive, $function->getEffect());
        $this->assertSame(Lifecycle::Terminate, $function->getLifecycle());
        $this->assertSame(
            ['changePackage' => null, 'grantReseller' => 'This provider has no reseller accounts.'],
            $category->getProvider('metadata-provider')->getUnsupportedFunctions()
        );
    }

    public function testJobDoesNotCallAnUnsupportedFunction(): void
    {
        $provider = new Provider($this->provider, new MetadataProvider(new TestDataSet()));

        $result = $provider->makeJob('grantReseller', [])->execute();

        $this->assertTrue($result->isError());
        $this->assertSame('Operation not supported', $result->getMessage());
        $this->assertSame(
            ['code' => 'provider_error', 'data' => ['reason' => 'This provider has no reseller accounts.']],
            $result->getError()
        );
    }

    public function testJobForAnUnsupportedFunctionWithoutAReason(): void
    {
        $provider = new Provider($this->provider, new MetadataProvider(new TestDataSet()));

        $result = $provider->makeJob('changePackage', [])->execute();

        $this->assertTrue($result->isError());
        $this->assertSame('Operation not supported', $result->getMessage());
        $this->assertSame(['code' => 'provider_error', 'data' => null], $result->getError());
    }

    public function testJobCallsASupportedFunction(): void
    {
        $provider = new Provider($this->provider, new MetadataProvider(new TestDataSet()));

        $result = $provider->makeJob('create', [])->execute();

        $this->assertTrue($result->isOk());
        $this->assertSame('Created', $result->getMessage());
    }
}
