<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Registry\Metadata;

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use Upmind\ProvisionBase\Exception\RegistryError;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Registry\Data\DataSetRegister;
use Upmind\ProvisionBase\Registry\Data\FunctionRegister;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\Mismatched;
use Upmind\ProvisionBase\TestStub\Declared\NameServer;
use Upmind\ProvisionBase\TestStub\TestParentDataSet;

class DataSetMetadataTest extends TestCase
{
    protected function setUp(): void
    {
        DataSet::setValidatorFactory(new Factory(new Translator(new ArrayLoader(), 'en')));
    }

    protected function tearDown(): void
    {
        DataSet::setValidatorFactory(null);
    }

    public function testDataSetHasTheMetadataOfTheClass(): void
    {
        $register = $this->register(Account::class);

        $this->assertSame('account', $register->getIdentifier());
        $this->assertSame('Account information', $register->getLabel());
        $this->assertSame('Current state of an account.', $register->getDescription());
    }

    public function testClassNameGivesTheDefaultIdentifierAndLabel(): void
    {
        $register = $this->register(NameServer::class);

        $this->assertSame('NameServer', $register->getIdentifier());
        $this->assertSame('Name server', $register->getLabel());
    }

    public function testDataSetWithoutTheAttributeHasNoMetadata(): void
    {
        $register = $this->register(TestParentDataSet::class);

        $this->assertNull($register->getMetadata());
        $this->assertNull($register->getDescription());
        $this->assertSame('TestParentDataSet', $register->getIdentifier());
        $this->assertSame('Test parent data set', $register->getLabel());
    }

    public function testFieldsHaveTheMetadataOfTheProperties(): void
    {
        $register = $this->register(Account::class);

        $username = $register->getField('username');
        $this->assertSame('Username', $username->getLabel());
        $this->assertSame('Username of the account.', $username->getDescription());
        $this->assertTrue($username->isIdentifier());

        $domain = $register->getField('domain');
        $this->assertSame('Primary domain', $domain->getLabel());
        $this->assertNull($domain->getDescription());
        $this->assertFalse($domain->isIdentifier());
    }

    public function testPropertyNameGivesTheDefaultFieldLabel(): void
    {
        $register = $this->register(Account::class);

        $this->assertSame('Customer ID', $register->getField('customer_id')->getLabel());
        $this->assertSame('Disk gb', $register->getField('disk_gb')->getLabel());
    }

    public function testNestedDataSetIsOneField(): void
    {
        $fields = $this->register(Account::class)->getFields();

        $this->assertArrayHasKey('nameservers', $fields);
        $this->assertArrayNotHasKey('nameservers.*', $fields);
        $this->assertNull($this->register(Account::class)->getField('host'));
    }

    public function testDataSetWithARulesMethodHasFieldsFromItsRules(): void
    {
        $register = $this->register(TestParentDataSet::class);
        $names = array_keys(TestParentDataSet::rules()->raw());

        $this->assertNotEmpty($names);

        foreach ($names as $name) {
            $name = explode('.', $name, 2)[0];
            $this->assertNull($register->getField($name)->getMetadata());
        }
    }

    public function testEnumerationRejectsTypesThatDoNotAgreeWithTheRules(): void
    {
        $this->expectException(RegistryError::class);
        $this->expectExceptionMessage('::$port has type int but no rule that guarantees it');

        $this->register(Mismatched::class)->enumerateData();
    }

    public function testMetadataSurvivesSerialization(): void
    {
        $register = $this->register(Account::class);
        $register->enumerateData();

        /** @var DataSetRegister $register */
        $register = unserialize(serialize($register));

        $this->assertSame('Account information', $register->getLabel());
        $this->assertTrue($register->getField('username')->isIdentifier());
    }

    /**
     * @param class-string<DataSet> $class
     */
    private function register(string $class): DataSetRegister
    {
        return new DataSetRegister(
            DataSetRegister::TYPE_RETURN,
            $class,
            $this->createStub(FunctionRegister::class)
        );
    }
}
