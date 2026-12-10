<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Provider\DataSet;

use Error;
use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\Factory as FactoryContract;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use Upmind\ProvisionBase\Exception\InvalidDataSetException;
use Upmind\ProvisionBase\Laravel\ValidationServiceProvider;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Schema;
use Upmind\ProvisionBase\Provider\DataSet\TypeCheck;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\BadDeclarations;
use Upmind\ProvisionBase\TestStub\Declared\Mismatched;
use Upmind\ProvisionBase\TestStub\Declared\NameServer;
use Upmind\ProvisionBase\TestStub\Declared\PlainProperties;
use Upmind\ProvisionBase\TestStub\Declared\ResellerAccount;
use Upmind\ProvisionBase\TestStub\Declared\RulesAndAttributes;
use Upmind\ProvisionBase\TestStub\TestDataSet;

class DeclaredDataSetTest extends TestCase
{
    private const VALID = [
        'username' => 'bob',
        'domain' => 'example.com',
        'suspended' => '1',
        'marketing' => 'false',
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
        $this->assertSame(['nullable'], $rules['customer_id']);
    }

    public function testNestedDataSetTypeGivesTheNestedRule(): void
    {
        $rules = Account::rules()->raw();

        $this->assertSame(['required_without:username', NameServer::class], $rules['primary_ns']);
        $this->assertSame(['nullable', 'array', 'max:5'], $rules['nameservers']);
        $this->assertSame([NameServer::class], $rules['nameservers.*']);
        $this->assertSame(['string', 'max:20'], $rules['tags.*']);
    }

    public function testRulesExpandLikeADataSetWithARulesMethod(): void
    {
        $expanded = Account::rules()->expand();

        $this->assertSame(['required', 'string'], $expanded['primary_ns.host']);
        $this->assertSame(['required', 'string'], $expanded['nameservers.*.host']);
        $this->assertSame(['nullable', 'ip'], $expanded['nameservers.*.ip']);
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
        // "yes" does not pass the boolean rule, although it converts to true.
        $account = new Account(['username' => 'bob', 'port' => 1, 'suspended' => 'yes']);

        $this->assertArrayHasKey('suspended', $account->errors());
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

    public function testTypeCheckAcceptsTypesThatAgreeWithTheRules(): void
    {
        $this->assertSame([], TypeCheck::problems(Account::class));
        $this->assertSame([], TypeCheck::problems(NameServer::class));
    }

    public function testTypeCheckReportsTypesThatDoNotAgreeWithTheRules(): void
    {
        $this->assertSame(
            [
                Mismatched::class . '::$port has type int but no rule that guarantees it. Add one of: integer.',
                Mismatched::class . '::$sandbox is not nullable but has no required rule.',
                Mismatched::class . '::$tags has item rules but its type is not array.',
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
}
