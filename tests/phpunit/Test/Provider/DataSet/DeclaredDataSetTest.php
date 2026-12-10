<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Provider\DataSet;

use Error;
use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\Factory as FactoryContract;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use LogicException;
use PHPUnit\Framework\TestCase;
use TypeError;
use Upmind\ProvisionBase\Exception\InvalidDataSetException;
use Upmind\ProvisionBase\Laravel\ValidationServiceProvider;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\FieldOptions;
use Upmind\ProvisionBase\Provider\DataSet\Option;
use Upmind\ProvisionBase\Provider\DataSet\ResultData;
use Upmind\ProvisionBase\Provider\DataSet\Schema;
use Upmind\ProvisionBase\Provider\DataSet\TypeCheck;
use Upmind\ProvisionBase\Provider\DataSet\Validate;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\BadDeclarations;
use Upmind\ProvisionBase\TestStub\Declared\BadRules;
use Upmind\ProvisionBase\TestStub\Declared\BadTypes;
use Upmind\ProvisionBase\TestStub\Declared\Inferred;
use Upmind\ProvisionBase\TestStub\Declared\Mismatched;
use Upmind\ProvisionBase\TestStub\Declared\NameServer;
use Upmind\ProvisionBase\TestStub\Declared\PlainProperties;
use Upmind\ProvisionBase\TestStub\Declared\Protocol;
use Upmind\ProvisionBase\TestStub\Declared\ResellerAccount;
use Upmind\ProvisionBase\TestStub\Declared\ReservedName;
use Upmind\ProvisionBase\TestStub\Declared\RulesAndAttributes;
use Upmind\ProvisionBase\TestStub\Declared\RulesAndProperty;
use Upmind\ProvisionBase\TestStub\Declared\RulesLoop;
use Upmind\ProvisionBase\TestStub\Declared\RulesWithDeclaredChild;
use Upmind\ProvisionBase\TestStub\Declared\Terms;
use Upmind\ProvisionBase\TestStub\TestDataSet;

class DeclaredDataSetTest extends TestCase
{
    private const VALID = [
        'username' => 'bob',
        'domain' => 'example.com',
        'suspended' => '1',
        'marketing' => '0',
        'port' => '2083',
        'disk_gb' => '10',
        'customer_id' => '0042',
        'big_number' => '99999999999999999999',
        'primary_ns' => ['host' => 'ns1.example.com', 'priority' => '10'],
        'nameservers' => [
            ['host' => 'ns1.example.com', 'ip' => '192.0.2.1'],
            ['host' => 'ns2.example.com'],
        ],
        'tags' => ['a', 'b'],
    ];

    public static function setUpBeforeClass(): void
    {
        $app = new Container();
        Container::setInstance($app);
        $app->singleton('validator', function (Container $app) {
            return new Factory(new Translator(new ArrayLoader(), 'en'), $app);
        });
        $app->alias('validator', FactoryContract::class);

        (new ValidationServiceProvider($app))->boot();

        DataSet::setValidatorFactory($app->make('validator'));
    }

    public static function tearDownAfterClass(): void
    {
        DataSet::setValidatorFactory(null);
        Container::setInstance(null);
    }

    public function testRulesComeFromTheAttributes(): void
    {
        $rules = Account::rules()->raw();

        $this->assertSame(['required', 'string'], $rules['username']);
        $this->assertSame(['required', 'integer', 'min:1'], $rules['port']);
        $this->assertSame(['nullable', 'type:string,integer'], $rules['customer_id']);
    }

    public function testNestedDataSetTypeGivesTheNestedRule(): void
    {
        $rules = Account::rules()->raw();

        $this->assertSame(['nullable', 'required_without:username', NameServer::class], $rules['primary_ns']);
        $this->assertSame(['nullable', 'array', 'max:5'], $rules['nameservers']);
        $this->assertSame([NameServer::class], $rules['nameservers.*']);
        $this->assertSame(['string', 'max:20'], $rules['tags.*']);
    }

    public function testRulesExpandLikeADataSetWithARulesMethod(): void
    {
        $expanded = Account::rules()->expand();

        $this->assertSame(['required', 'string'], $expanded['primary_ns.host']);
        $this->assertSame(['required', 'string'], $expanded['nameservers.*.host']);
        $this->assertSame(['nullable', 'string', 'ip'], $expanded['nameservers.*.ip']);
    }

    public function testPropertiesReadConvertedValues(): void
    {
        $account = new Account(self::VALID);

        $this->assertSame('bob', $account->username);
        $this->assertTrue($account->suspended);
        $this->assertFalse($account->marketing);
        $this->assertSame(2083, $account->port);
        $this->assertSame(10.0, $account->disk_gb);
    }

    public function testUnionAndStringTypesStayAsSent(): void
    {
        $account = new Account(self::VALID);

        $this->assertSame('0042', $account->customer_id);
        $this->assertSame('99999999999999999999', $account->big_number);
    }

    public function testAbsentNullablePropertyIsNull(): void
    {
        $account = new Account(['username' => 'bob', 'port' => 1]);

        $this->assertNull($account->domain);
        $this->assertNull($account->suspended);
        $this->assertNull($account->nameservers);
        $this->assertFalse(isset($account->domain));
        $this->assertTrue(isset($account->username));
    }

    public function testNestedDataSetsAreDataSetObjects(): void
    {
        $account = new Account(self::VALID);

        $this->assertInstanceOf(NameServer::class, $account->primary_ns);
        $this->assertSame('ns1.example.com', $account->primary_ns->host);
        $this->assertSame(10, $account->primary_ns->priority);
        $this->assertCount(2, $account->nameservers);
        $this->assertInstanceOf(NameServer::class, $account->nameservers[1]);
        $this->assertSame('192.0.2.1', $account->nameservers[0]->ip);
        $this->assertNull($account->nameservers[1]->ip);
    }

    public function testRawIsAsSentAndToArrayIsConverted(): void
    {
        $account = new Account(self::VALID);

        $this->assertSame(self::VALID, $account->raw());

        $array = $account->toArray();

        $this->assertTrue($array['suspended']);
        $this->assertFalse($array['marketing']);
        $this->assertSame(2083, $array['port']);
        $this->assertSame(10.0, $array['disk_gb']);
        $this->assertSame('0042', $array['customer_id']);
        $this->assertSame(['host' => 'ns1.example.com', 'priority' => 10], $array['primary_ns']);
        $this->assertSame(['host' => 'ns2.example.com'], $array['nameservers'][1]);
    }

    public function testValidationRunsOnTheFirstRead(): void
    {
        $account = new Account(['domain' => 'example.com']);

        $this->assertFalse($account->isValidated());

        try {
            $account->domain;
            $this->fail('Expected an invalid data set exception');
        } catch (InvalidDataSetException $e) {
            $this->assertArrayHasKey('username', $e->errors());
            $this->assertArrayHasKey('port', $e->errors());
            $this->assertArrayHasKey('primary_ns', $e->errors());
        }
    }

    public function testValidationUsesTheValuesAsSent(): void
    {
        // The value 1.5 does not pass the integer rule, although a cast gives 1.
        $account = new Account(['username' => 'bob', 'port' => 1.5]);

        $this->assertArrayHasKey('port', $account->errors());
    }

    public function testNestedErrorsHaveTheParentKey(): void
    {
        $account = new Account([
            'username' => 'bob',
            'port' => 1,
            'nameservers' => [['host' => 'ns1.example.com'], ['ip' => 'not an ip']],
        ]);

        $errors = $account->errors();

        $this->assertArrayHasKey('nameservers.1.host', $errors);
        $this->assertArrayHasKey('nameservers.1.ip', $errors);
    }

    public function testPropertiesOfAParentClassReadTheirValues(): void
    {
        $account = new ResellerAccount(self::VALID + ['account_limit' => '25']);

        $this->assertSame('bob', $account->username);
        $this->assertSame(25, $account->account_limit);
    }

    public function testSubclassMakesNestedDataSetsWithItsOwnMethod(): void
    {
        $account = new class (self::VALID) extends Account {
            /** @var string[] */
            private array $made = [];

            protected function castToDataSet($data, string $dataSetClass): DataSet
            {
                $this->made[] = $dataSetClass;

                return parent::castToDataSet($data, $dataSetClass);
            }

            public function replaceNameServers(array $nameServers): int
            {
                $this->setValue('nameservers', $nameServers);

                return count($this->made);
            }
        };

        $this->assertSame(4, $account->replaceNameServers([['host' => 'ns3.example.com']]));
        $this->assertInstanceOf(NameServer::class, $account->nameservers[0]);
        $this->assertSame('ns3.example.com', $account->nameservers[0]->host);
    }

    public function testClassCanSetItsOwnValue(): void
    {
        $account = (new Account(self::VALID))->setDomain('example.org');

        $this->assertSame('example.org', $account->domain);
        $this->assertSame('example.org', $account->raw()['domain']);
    }

    public function testSetValueConvertsTheValue(): void
    {
        $account = (new Account(self::VALID))->setPort('8443');

        $this->assertSame(8443, $account->port);
        $this->assertSame('8443', $account->raw()['port']);
    }

    public function testSetterResetsValidation(): void
    {
        $account = new Account(self::VALID);
        $account->validate();
        $account->setPort('0');

        $this->assertFalse($account->isValidated());
        $this->assertArrayHasKey('port', $account->errors());
    }

    public function testOutsideCodeCannotSetAProperty(): void
    {
        $account = new Account(self::VALID);

        $this->expectException(Error::class);
        $this->expectExceptionMessage('Cannot assign data set property');

        $account->username = 'alice'; // @phpstan-ignore assign.propertyProtectedSet
    }

    public function testIssetReadsTheValues(): void
    {
        $account = new Account(['username' => 'bob', 'port' => 1, 'domain' => null, 'tags' => []]);

        $this->assertTrue(isset($account->username));
        $this->assertFalse(isset($account->domain), 'A null value is not set, as for a PHP property');
        $this->assertTrue($account->has('domain'));
        $this->assertFalse(isset($account->disk_gb));
        $this->assertFalse(isset($account->primary_ns->host));
        $this->assertTrue(empty($account->tags));
        $this->assertFalse(empty($account->username));
        $this->assertSame('none', $account->disk_gb ?? 'none');
        $this->assertSame('none', $account->domain ?? 'none');
    }

    public function testIssetWithArrayAccessReadsTheValues(): void
    {
        $account = new Account(['username' => 'bob', 'port' => 1, 'domain' => null, 'tags' => []]);

        $this->assertTrue(isset($account['username']));
        $this->assertFalse(isset($account['domain']), 'A null value is not set, as for a PHP array');
        $this->assertFalse(isset($account['disk_gb']));
        $this->assertTrue(empty($account['tags']));
        $this->assertSame('none', $account['domain'] ?? 'none');
    }

    public function testOutsideCodeCannotUnsetAProperty(): void
    {
        $account = new Account(self::VALID);

        try {
            unset($account->username);
            $this->fail('unset() did not throw');
        } catch (Error $e) {
            $this->assertSame('bob', $account->username);
        }
    }

    public function testPlainPublicPropertiesWorkAsFields(): void
    {
        $data = new PlainProperties(['port' => '2083', 'note' => 'hello']);

        $this->assertSame([], TypeCheck::problems(PlainProperties::class));
        $this->assertSame(2083, $data->port);
        $this->assertSame('hello', $data->note);

        $this->expectException(Error::class);

        $data->port = 1;
    }

    public function testSerializedDataSetReadsItsProperties(): void
    {
        /** @var Account $account */
        $account = unserialize(serialize(new Account(self::VALID)));

        $this->assertSame('bob', $account->username);
        $this->assertSame(2083, $account->port);
        $this->assertSame('ns1.example.com', $account->primary_ns->host);
    }

    public function testClonedDataSetReadsItsProperties(): void
    {
        $account = clone new Account(self::VALID);

        $this->assertSame('bob', $account->username);
    }

    public function testArrayAccessAndGetReadTheSameValues(): void
    {
        $account = new Account(self::VALID);

        $this->assertSame(2083, $account['port']);
        $this->assertSame(2083, $account->get('port'));
        $this->assertTrue($account->has('port'));
    }

    public function testDataSetWithARulesMethodHasNoDeclaredProperties(): void
    {
        $this->assertFalse(Schema::of(TestDataSet::class)->isDeclared());
        $this->assertTrue(Schema::of(Account::class)->isDeclared());
        $this->assertSame([], TypeCheck::problems(TestDataSet::class));
    }

    public function testTypeGivesThePresenceRuleAndTheTypeRule(): void
    {
        $rules = Inferred::rules()->raw();

        $this->assertSame(['required', 'string'], $rules['username']);
        $this->assertSame(['nullable', 'string'], $rules['domain']);
        $this->assertSame(['nullable', 'numeric'], $rules['disk_gb']);
        $this->assertSame(['required', 'boolean'], $rules['sandbox']);
        $this->assertSame(['required', NameServer::class], $rules['primary_ns']);
        $this->assertSame(['nullable', NameServer::class], $rules['secondary_ns']);
    }

    public function testInferredRulesGoBeforeTheRulesOfTheAttribute(): void
    {
        $rules = Inferred::rules()->raw();

        $this->assertSame(['required', 'integer', 'min:1', 'max:65535'], $rules['port']);
        $this->assertSame(['nullable', 'required_with:domain', 'string', 'max:10'], $rules['zone']);
    }

    public function testRuleOfTheAttributeStopsTheInferredRule(): void
    {
        $rules = Inferred::rules()->raw();

        $this->assertSame(['present', 'array'], $rules['tags'], 'present does the job of required');
        $this->assertSame(['required', 'string'], Account::rules()->raw()['username'], 'No rule is added twice');
    }

    public function testBoolPropertyAlwaysHasTheBooleanRule(): void
    {
        $this->assertSame(['required', 'boolean', 'accepted'], Inferred::rules()->raw()['terms']);
        $this->assertSame(
            ['nullable', 'sometimes', 'boolean', 'declined'],
            Account::rules()->raw()['marketing']
        );
        $this->assertSame(
            ['nullable', 'boolean', 'accepted_if:plan,paid'],
            Terms::rules()->raw()['terms']
        );
    }

    public function testAcceptedRulesAddNoValuesToABoolProperty(): void
    {
        $paid = static fn ($value): Terms => new Terms(['plan' => 'paid', 'terms' => $value, 'always' => $value]);
        $free = static fn ($value): Terms => new Terms(['plan' => 'free', 'terms' => $value, 'always' => true]);

        foreach ([true, 1, '1'] as $value) {
            $this->assertSame([], $this->errorsOf($paid($value)));
            $this->assertTrue($paid($value)->terms);
        }

        foreach (['yes', 'on', 'true'] as $value) {
            $this->assertSame(['always', 'terms'], $this->errorsOf($paid($value)));
        }

        $this->assertSame(['always', 'terms'], $this->errorsOf($paid(false)));
        $this->assertSame([], $this->errorsOf($free(false)), 'accepted_if does not apply');
        $this->assertSame(['terms'], $this->errorsOf($free('yes')), 'boolean applies with no condition');
    }

    public function testUnionTypeGivesTheTypeRule(): void
    {
        $rules = Inferred::rules()->raw();

        $this->assertSame(['required', 'type:string,integer'], $rules['customer_id']);
        $this->assertSame(['nullable', 'type:string,integer'], $rules['reference']);
    }

    public function testUnionTypeRejectsAValueOfAnotherType(): void
    {
        $valid = [
            'username' => 'bob',
            'port' => 2083,
            'sandbox' => false,
            'terms' => true,
            'tags' => [],
            'primary_ns' => ['host' => 'ns1.example.com'],
            'plan' => '4wd',
        ];

        foreach ([5, '0042'] as $id) {
            $data = new Inferred($valid + ['customer_id' => $id]);

            $this->assertSame([], $this->errorsOf($data));
            $this->assertSame($id, $data->customer_id);
        }

        foreach ([[1], 5.5, false] as $id) {
            $this->assertSame(['customer_id'], $this->errorsOf(new Inferred($valid + ['customer_id' => $id])));
        }
    }

    public function testPropertyWithoutATypeGivesNoRules(): void
    {
        $this->assertSame([], Inferred::rules()->raw()['note']);
        $this->assertSame(['nullable', 'string'], PlainProperties::rules()->raw()['note']);
    }

    public function testInferredRulesValidateTheValues(): void
    {
        $errors = $this->errorsOf(new Inferred([
            'username' => 123,
            'domain' => null,
            'port' => '0',
            'sandbox' => 'maybe',
            'terms' => '1',
            'tags' => [],
            'customer_id' => 5,
            'primary_ns' => ['host' => 'ns1.example.com'],
            'plan' => 'monthly',
        ]));

        $this->assertSame(['port', 'sandbox', 'username'], $errors);
    }

    public function testInferredRequiredRejectsAnAbsentValue(): void
    {
        $errors = $this->errorsOf(new Inferred([]));

        $this->assertSame(
            ['customer_id', 'plan', 'port', 'primary_ns', 'sandbox', 'tags', 'terms', 'username'],
            $errors
        );
    }

    public function testPresentAcceptsAnEmptyValueAndRejectsNull(): void
    {
        $valid = [
            'username' => 'bob',
            'port' => 1,
            'sandbox' => true,
            'terms' => true,
            'customer_id' => 5,
            'primary_ns' => ['host' => 'ns1.example.com'],
            'plan' => '4wd',
        ];

        $this->assertSame([], $this->errorsOf(new Inferred($valid + ['tags' => []])));
        $this->assertSame(['tags'], $this->errorsOf(new Inferred($valid + ['tags' => null])));
        $this->assertSame(['tags'], $this->errorsOf(new Inferred($valid)));
        $this->assertSame(['username'], $this->errorsOf(new Inferred(['username' => ''] + $valid + ['tags' => []])));
    }

    public function testPropertiesWithInferredRulesReadConvertedValues(): void
    {
        $data = new Inferred([
            'username' => 'bob',
            'port' => '2083',
            'disk_gb' => '1.5',
            'sandbox' => '0',
            'terms' => '1',
            'tags' => [],
            'customer_id' => 5,
            'primary_ns' => ['host' => 'ns1.example.com'],
            'plan' => '4wd',
            'level' => '2',
        ]);

        $this->assertSame(2083, $data->port);
        $this->assertSame(1.5, $data->disk_gb);
        $this->assertFalse($data->sandbox);
        $this->assertSame([], $data->tags);
        $this->assertSame('ns1.example.com', $data->primary_ns->host);
        $this->assertSame(2, $data->level);
        $this->assertNull($data->domain);
    }

    public function testEmptyStringOfANullableTypeIsNull(): void
    {
        $data = new Inferred([
            'username' => 'bob',
            'domain' => '',
            'port' => 2083,
            'disk_gb' => '',
            'sandbox' => false,
            'terms' => true,
            'tags' => [],
            'customer_id' => 5,
            'reference' => '',
            'primary_ns' => ['host' => 'ns1.example.com'],
            'secondary_ns' => '',
            'plan' => '4wd',
            'permissions' => '',
            'level' => '',
        ]);

        $this->assertSame([], $this->errorsOf($data));
        $this->assertNull($data->disk_gb);
        $this->assertNull($data->secondary_ns);
        $this->assertNull($data->permissions);
        $this->assertNull($data->level);
        $this->assertNull($data['level']);
        $this->assertNull($data->toArray()['level']);
        $this->assertSame('', $data->raw()['level']);
        $this->assertSame('', $data->domain);
        $this->assertSame('', $data->reference);
    }

    public function testIntegerPropertyReadsEachValueThatTheRuleAccepts(): void
    {
        $valid = [
            'username' => 'bob',
            'sandbox' => false,
            'terms' => true,
            'tags' => [],
            'customer_id' => 5,
            'primary_ns' => ['host' => 'ns1.example.com'],
            'plan' => '4wd',
        ];

        foreach ([2083, '2083', 2083.0] as $port) {
            $data = new Inferred($valid + ['port' => $port]);

            $this->assertSame([], $this->errorsOf($data));
            $this->assertSame(2083, $data->port);
        }

        $this->assertSame(['port'], $this->errorsOf(new Inferred($valid + ['port' => 2083.5])));
    }

    public function testItemRuleGivesTheTypeOfEachArrayItem(): void
    {
        $data = new Inferred([
            'username' => 'bob',
            'port' => 2083,
            'sandbox' => false,
            'terms' => true,
            'tags' => ['1', 'a'],
            'customer_id' => 5,
            'primary_ns' => ['host' => 'ns1.example.com'],
            'plan' => '4wd',
            'ports' => ['80', 443, '443'],
            'amounts' => ['1.50', '2'],
            'flags' => ['1', 0, '', null],
        ]);

        $this->assertSame([], $this->errorsOf($data));
        $this->assertSame([80, 443, 443], $data->ports);
        $this->assertSame(['1.50', '2'], $data->amounts);
        $this->assertSame([true, false, null, null], $data->flags);
        $this->assertSame(['1', 'a'], $data->tags);
        $this->assertSame([80, 443, 443], $data->toArray()['ports']);
        $this->assertSame(['80', 443, '443'], $data->raw()['ports']);
    }

    public function testItemsOfAnArrayAreValidatedAsSent(): void
    {
        $data = new Inferred([
            'username' => 'bob',
            'port' => 2083,
            'sandbox' => false,
            'terms' => true,
            'tags' => [],
            'customer_id' => 5,
            'primary_ns' => ['host' => 'ns1.example.com'],
            'plan' => '4wd',
            'ports' => ['80', 'http', 0],
            'amounts' => [5],
        ]);

        $this->assertSame(['amounts.0', 'ports.1', 'ports.2'], $this->errorsOf($data));
    }

    public function testOptionsGiveTheInRule(): void
    {
        $rules = Inferred::rules()->raw();

        $this->assertSame(['required', 'string', 'in:monthly,4wd'], $rules['plan']);
        $this->assertSame(['nullable', 'string', 'in:ssh,ftp,TLSv1.2'], $rules['protocol']);
        $this->assertSame(['nullable', 'integer', 'in:1,2'], $rules['level']);
    }

    public function testOptionsOfAnArrayPropertyApplyToEachItem(): void
    {
        $rules = Inferred::rules()->raw();

        $this->assertSame(['nullable', 'array', 'max:2'], $rules['permissions']);
        $this->assertSame(['in:read,write'], $rules['permissions.*']);
    }

    public function testOptionsRejectAnyOtherValue(): void
    {
        $valid = [
            'username' => 'bob',
            'port' => 1,
            'sandbox' => true,
            'terms' => true,
            'tags' => [],
            'customer_id' => 5,
            'primary_ns' => ['host' => 'ns1.example.com'],
        ];

        $this->assertSame([], $this->errorsOf(new Inferred($valid + ['plan' => '4wd', 'permissions' => ['read']])));
        $this->assertSame(
            ['permissions.1', 'plan'],
            $this->errorsOf(new Inferred($valid + ['plan' => 'weekly', 'permissions' => ['read', 'delete']]))
        );
    }

    public function testOptionsHaveLabels(): void
    {
        $this->assertSame(
            [['value' => 'monthly', 'label' => 'Per month'], ['value' => '4wd', 'label' => '4-Wheel Drive']],
            (new FieldOptions(new Option('monthly', 'Per month'), new Option('4wd', label: '4-Wheel Drive')))->options
        );
        $this->assertSame(
            [['value' => 'ssh', 'label' => 'SSH'], ['value' => 'per_month', 'label' => 'Per month']],
            (new FieldOptions('ssh', new Option('per_month')))->options,
            'A value and an option with no label have the default label'
        );
        $this->assertSame(
            [['value' => '0', 'label' => 'No'], ['value' => '1', 'label' => 'Yes']],
            (new FieldOptions(new Option(0, 'No'), new Option(1, 'Yes')))->options
        );
    }

    public function testOptionsDoNotAcceptAnArray(): void
    {
        $this->expectException(TypeError::class);

        new FieldOptions(...[['ssh', 'ftp']]);
    }

    public function testOptionRuleQuotesAValueThatNeedsIt(): void
    {
        $options = new FieldOptions('a', 'b,c', 'say "hi"', '');

        $this->assertSame('in:a,"b,c","say ""hi""",""', $options->rule());
        $this->assertSame(
            ['a', 'b,c', 'say "hi"', ''],
            array_column(FieldOptions::fromRules([$options->rule()]), 'value')
        );
    }

    public function testTypeCheckAcceptsTypesThatAgreeWithTheRules(): void
    {
        $this->assertSame([], TypeCheck::problems(Account::class));
        $this->assertSame([], TypeCheck::problems(NameServer::class));
        $this->assertSame([], TypeCheck::problems(Inferred::class));
    }

    public function testTypeCheckReportsRulesThatDoNotAgreeWithTheTypes(): void
    {
        $this->assertSame(
            [
                Mismatched::class . '::$port is not nullable but its rules do not require a value.',
                Mismatched::class . '::$sandbox is not nullable but its rules do not require a value.',
                Mismatched::class . '::$note is not nullable but its rules do not require a value.',
                Mismatched::class . '::$tags has item rules but its type is not array.',
                Mismatched::class . '::$plan has options and an in rule. Use one of them.',
                Mismatched::class . '::$protocol has a FieldOptions attribute with no values.',
            ],
            TypeCheck::problems(Mismatched::class)
        );
    }

    public function testTypeCheckReportsDeclarationsThatAreNotFields(): void
    {
        $this->assertSame(
            [
                BadDeclarations::class . '::$port has a data set attribute but is not a public instance property.',
                BadDeclarations::class . '::$domain is private(set). Use protected(set).',
                BadDeclarations::class . '::$retries has a default value. A data set ignores it.',
            ],
            TypeCheck::problems(BadDeclarations::class)
        );
    }

    public function testTypeCheckReportsTypesThatADataSetCannotHold(): void
    {
        $this->assertSame(
            [
                BadTypes::class . '::$protocol has the type ' . Protocol::class
                    . '. Use string, bool, int, float, array, mixed or a data set class.',
                BadTypes::class . '::$created_at has the type DateTimeImmutable'
                    . '. Use string, bool, int, float, array, mixed or a data set class.',
                BadTypes::class . '::$items has the type iterable'
                    . '. Use string, bool, int, float, array, mixed or a data set class.',
                BadTypes::class . '::$port has the type ' . Protocol::class . '|int|null'
                    . '. A union type can hold string, bool, int, float, array and null.',
                BadTypes::class . '::$parent nests its own class. A data set cannot contain itself.',
            ],
            TypeCheck::problems(BadTypes::class)
        );
    }

    public function testTypeCheckReportsRulesThatADataSetCannotUse(): void
    {
        $this->assertSame(
            [
                BadRules::class . '::$upper has a property hook. Use a method.',
                BadRules::class . '::$tags has a ValidateEach attribute with no rules.',
                BadRules::class . '::$servers has more than one data set class in ValidateEach. Give one.',
                BadRules::class . '::$primary_ns has the data set rule ' . NameServer::class
                    . ' but its type is array. Use the class as the type, or ValidateEach for a list.',
                BadRules::class . '::$username has the rule required|max:5.'
                    . ' Give each rule as its own value, not with | between the rules.',
                BadRules::class . '::$domain has the rule requird. Validation rule requird is not supported.',
                BadRules::class . '::$owner has the rule exists:users.'
                    . ' Validation rule exists is blocked because it queries a database.',
            ],
            TypeCheck::problems(BadRules::class)
        );
    }

    public function testTypeCheckReportsAFieldWithTheNameOfAParentProperty(): void
    {
        $this->assertSame(
            [
                ReservedName::class . '::$message has the name of a property of ' . ResultData::class
                    . '. Use another name.',
            ],
            TypeCheck::problems(ReservedName::class)
        );
    }

    public function testTypeCheckReadsADataSetWithARulesMethodAndItsNestedDataSets(): void
    {
        $this->assertSame(
            [
                RulesAndProperty::class . '::$username hides the value of the field in rules().'
                    . ' Remove the property or the rules() method.',
                ReservedName::class . '::$message has the name of a property of ' . ResultData::class
                    . '. Use another name.',
            ],
            TypeCheck::problems(RulesAndProperty::class)
        );
        $this->assertSame(
            [RulesLoop::class . '::$parent nests its own class. A data set cannot contain itself.'],
            TypeCheck::problems(RulesLoop::class)
        );
    }

    public function testAttributeThatPhpCannotMakeNamesTheProperty(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('::$username: Attribute');

        // Static analysis rejects this class, so the test makes it at run time.
        eval(sprintf(
            'new class extends %s { #[\\%2$s("nullable")] #[\\%2$s("max:5")] public ?string $username; };',
            DataSet::class,
            Validate::class
        ));
    }

    public function testDataSetWithARulesMethodGivesTheArrayOfEachNestedDataSet(): void
    {
        $data = new RulesWithDeclaredChild([
            'priority' => '5',
            'server' => ['host' => 'ns1.example.com', 'priority' => '10'],
        ]);

        $this->assertSame(
            ['priority' => '5', 'server' => ['host' => 'ns1.example.com', 'priority' => 10]],
            $data->toArray()
        );
        $this->assertSame(
            ['priority' => '5', 'server' => ['host' => 'ns1.example.com', 'priority' => '10']],
            $data->raw()
        );
    }

    public function testTypeCheckReportsAttributesOnAClassWithARulesMethod(): void
    {
        $this->assertSame(
            [RulesAndAttributes::class . '::$username has a data set attribute but the class has a rules() method.'],
            TypeCheck::problems(RulesAndAttributes::class)
        );
    }

    public function testTypeCheckAcceptsADataSetWithARulesMethod(): void
    {
        $this->assertSame([], TypeCheck::problems(TestDataSet::class));
    }

    /**
     * Get the keys of the validation errors of the given data set, in order.
     *
     * @return string[]
     */
    private function errorsOf(DataSet $data): array
    {
        try {
            $data->validate();
        } catch (InvalidDataSetException $e) {
            $keys = array_keys($e->errors());
            sort($keys);

            return $keys;
        }

        return [];
    }
}
