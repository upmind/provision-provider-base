<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Registry\Metadata;

use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use Upmind\ProvisionBase\Exception\RegistryError;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Rules;
use Upmind\ProvisionBase\Registry\Data\DataSetRegister;
use Upmind\ProvisionBase\Registry\Data\FunctionRegister;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\BadTypes;
use Upmind\ProvisionBase\TestStub\Declared\Inferred;
use Upmind\ProvisionBase\TestStub\Declared\Mismatched;
use Upmind\ProvisionBase\TestStub\Declared\NameServer;
use Upmind\ProvisionBase\TestStub\Declared\RulesLoop;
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

        $this->assertSame('Account information', $register->getLabel());
        $this->assertSame('Current state of an account.', $register->getDescription());
    }

    public function testClassNameGivesTheDefaultLabel(): void
    {
        $register = $this->register(NameServer::class);

        $this->assertSame('Name server', $register->getLabel());
    }

    public function testDataSetWithoutTheAttributeHasNoMetadata(): void
    {
        $register = $this->register(TestParentDataSet::class);

        $this->assertNull($register->getMetadata());
        $this->assertNull($register->getDescription());
        $this->assertSame('Test parent data set', $register->getLabel());
    }

    public function testFieldsHaveTheMetadataOfTheProperties(): void
    {
        $register = $this->register(Account::class);

        $username = $register->getField('username');
        $this->assertSame('Username', $username->getLabel());
        $this->assertSame('Username of the account.', $username->getDescription());
        $this->assertTrue($username->isIdentifier());
        $this->assertFalse($username->isSensitive());

        $domain = $register->getField('domain');
        $this->assertSame('Primary domain', $domain->getLabel());
        $this->assertNull($domain->getDescription());
        $this->assertFalse($domain->isIdentifier());

        $customerId = $register->getField('customer_id');
        $this->assertTrue($customerId->isSensitive());
        $this->assertFalse($customerId->isIdentifier());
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

    public function testFieldHasTheOptionsOfTheProperty(): void
    {
        $register = $this->register(Inferred::class);

        $this->assertSame(
            [['value' => 'monthly', 'label' => 'Monthly'], ['value' => '4wd', 'label' => '4-Wheel Drive']],
            $register->getField('plan')->getOptions()
        );
        $this->assertSame(
            [['value' => '1', 'label' => 'One'], ['value' => '2', 'label' => 'Two']],
            $register->getField('level')->getOptions()
        );
    }

    public function testOptionValueGivesTheDefaultOptionLabel(): void
    {
        $this->assertSame(
            [
                ['value' => 'ssh', 'label' => 'SSH'],
                ['value' => 'ftp', 'label' => 'FTP'],
                ['value' => 'TLSv1.2', 'label' => 'TLSv1.2'],
            ],
            $this->register(Inferred::class)->getField('protocol')->getOptions()
        );
    }

    public function testArrayFieldHasTheOptionsOfItsItems(): void
    {
        $this->assertSame(
            [['value' => 'read', 'label' => 'Read'], ['value' => 'write', 'label' => 'Write']],
            $this->register(Inferred::class)->getField('permissions')->getOptions()
        );
    }

    public function testInRuleGivesOptionsWithDefaultLabels(): void
    {
        $this->assertSame(
            [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']],
            $this->register(Inferred::class)->getField('letter')->getOptions()
        );
    }

    public function testFieldWithoutAFixedListHasNoOptions(): void
    {
        $this->assertNull($this->register(Inferred::class)->getField('username')->getOptions());
        $this->assertNull($this->register(Account::class)->getField('tags')->getOptions());
    }

    public function testDataSetWithARulesMethodHasOptionsFromItsInRules(): void
    {
        $dataSet = new class () extends DataSet {
            public static function rules(): Rules
            {
                return new Rules([
                    'period' => 'required|in:per_month,per_year',
                    'methods' => ['nullable', 'array'],
                    'methods.*' => ['in:GET,POST'],
                    'name' => ['required', 'string'],
                ]);
            }
        };

        $register = $this->register($dataSet::class);

        $this->assertSame(
            [['value' => 'per_month', 'label' => 'Per month'], ['value' => 'per_year', 'label' => 'Per year']],
            $register->getField('period')->getOptions()
        );
        $this->assertSame(
            [['value' => 'GET', 'label' => 'GET'], ['value' => 'POST', 'label' => 'POST']],
            $register->getField('methods')->getOptions()
        );
        $this->assertNull($register->getField('name')->getOptions());
    }

    public function testEnumerationRejectsRulesThatDoNotAgreeWithTheTypes(): void
    {
        $this->expectException(RegistryError::class);
        $this->expectExceptionMessage('::$port is not nullable but its rules do not require a value');

        $this->register(Mismatched::class)->enumerateData();
    }

    public function testEnumerationRejectsADataSetThatContainsItself(): void
    {
        $this->expectException(RegistryError::class);
        $this->expectExceptionMessage('::$parent nests its own class. A data set cannot contain itself.');

        $this->register(BadTypes::class)->enumerateData();
    }

    public function testEnumerationRejectsADataSetWithARulesMethodThatContainsItself(): void
    {
        $this->expectException(RegistryError::class);
        $this->expectExceptionMessage('::$parent nests its own class. A data set cannot contain itself.');

        $this->register(RulesLoop::class)->enumerateData();
    }

    public function testMetadataSurvivesSerialization(): void
    {
        $register = $this->register(Account::class);
        $register->enumerateData();

        /** @var DataSetRegister $register */
        $register = unserialize(serialize($register));

        $this->assertSame('Account information', $register->getLabel());
        $this->assertTrue($register->getField('username')->isIdentifier());
        $this->assertTrue($register->getField('customer_id')->isSensitive());
    }

    public function testOptionsAndRulesSurviveSerialization(): void
    {
        $register = $this->register(Inferred::class);
        $register->enumerateData();
        $rules = $register->getRules()->expand();

        /** @var DataSetRegister $register */
        $register = unserialize(serialize($register));

        $this->assertSame(
            [['value' => 'monthly', 'label' => 'Monthly'], ['value' => '4wd', 'label' => '4-Wheel Drive']],
            $register->getField('plan')->getOptions()
        );
        $this->assertNull($register->getField('username')->getOptions());
        $this->assertSame($rules, $register->getRules()->expand());
        $this->assertSame(['required', 'string', 'in:monthly,4wd'], $register->getRules()->expand()['plan']);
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
