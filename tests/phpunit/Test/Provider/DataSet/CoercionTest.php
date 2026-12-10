<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Provider\DataSet;

use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\Factory as FactoryContract;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\TestCase;
use Upmind\ProvisionBase\Laravel\ValidationServiceProvider;
use Upmind\ProvisionBase\Provider\DataSet\Coercion;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Schema;
use Upmind\ProvisionBase\TestStub\Declared\Account;
use Upmind\ProvisionBase\TestStub\Declared\Inferred;
use Upmind\ProvisionBase\TestStub\Declared\NameServer;
use Upmind\ProvisionBase\TestStub\TestNameDataSet;
use Upmind\ProvisionBase\TestStub\TestParentDataSet;

class CoercionTest extends TestCase
{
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

    public function testDeclaredConvertsTheValuesOfDeclaredProperties(): void
    {
        $values = Coercion::declared(
            ['port' => '2083', 'suspended' => '1', 'disk_gb' => 10, 'username' => 7, 'other' => '5'],
            Schema::of(Account::class)
        );

        $this->assertSame(
            ['port' => 2083, 'suspended' => true, 'disk_gb' => 10.0, 'username' => 7, 'other' => '5'],
            $values
        );
    }

    public function testCoerceConvertsToAnIntegerEachValueThatTheIntegerRuleAccepts(): void
    {
        $this->assertSame(5, Coercion::coerce('5', 'int'));
        $this->assertSame(5, Coercion::coerce(5.0, 'int'));
        $this->assertSame(1, Coercion::coerce(true, 'int'));
        $this->assertSame('5.5', Coercion::coerce('5.5', 'int'));
        $this->assertSame(5.5, Coercion::coerce(5.5, 'int'));
        $this->assertFalse(Coercion::coerce(false, 'int'));
        $this->assertSame([], Coercion::coerce([], 'int'));
    }

    public function testCoerceConvertsAnEmptyStringToNullForANullableTypeThatIsNotString(): void
    {
        $this->assertNull(Coercion::coerce('', 'int', true));
        $this->assertNull(Coercion::coerce('', 'bool', true));
        $this->assertNull(Coercion::coerce('', 'array', true));
        $this->assertNull(Coercion::coerce('', NameServer::class, true));
        $this->assertSame('', Coercion::coerce('', 'int'));
        $this->assertSame('', Coercion::coerce('', 'string', true));
        $this->assertSame('', Coercion::coerce('', null, true));
    }

    public function testFieldConvertsEachItemOfAnArrayToTheTypeOfTheItemRule(): void
    {
        $fields = Schema::of(Inferred::class)->fields;

        $this->assertSame('int', $fields['ports']->itemType);
        $this->assertSame('string', $fields['amounts']->itemType);
        $this->assertSame('bool', $fields['flags']->itemType);
        $this->assertSame('string', $fields['tags']->itemType);
        $this->assertNull($fields['permissions']->itemType);
        $this->assertNull($fields['port']->itemType);

        $this->assertSame(['a' => 1, 'b' => 2], Coercion::field(['a' => '1', 'b' => 2], $fields['ports']));
        $this->assertSame(['x', 5.5], Coercion::field(['x', 5.5], $fields['ports']));
        $this->assertNull(Coercion::field(null, $fields['ports']));
        $this->assertNull(Coercion::field('', $fields['ports']));
        $this->assertSame([true, null], Coercion::field([1, ''], $fields['flags']));
    }

    public function testUnionKeepsAValueOfOneOfItsTypes(): void
    {
        $this->assertSame('5', Coercion::union('5', ['string', 'int']));
        $this->assertSame(5, Coercion::union(5, ['string', 'int']));
        $this->assertSame([1], Coercion::union([1], ['string', 'array']));
        $this->assertNull(Coercion::union(null, ['string', 'int'], true));
    }

    public function testUnionConvertsAnyOtherValueThatItsRulesAccept(): void
    {
        $this->assertSame(5, Coercion::union('5', ['int', 'float']));
        $this->assertSame(5.5, Coercion::union('5.5', ['int', 'float']));
        $this->assertSame(1000.0, Coercion::union('1e3', ['int', 'float']));
        $this->assertSame(5.0, Coercion::union(5, ['string', 'float']));
        $this->assertSame(1, Coercion::union('1', ['int', 'bool']));
        $this->assertTrue(Coercion::union(1, ['string', 'bool']));
    }

    public function testUnionLeavesAValueThatHasNoConversion(): void
    {
        $this->assertSame([1], Coercion::union([1], ['string', 'int']));
        $this->assertSame('abc', Coercion::union('abc', ['int', 'float']));
    }

    public function testUnionConvertsAnEmptyStringToNullIfItCannotHoldAString(): void
    {
        $this->assertNull(Coercion::union('', ['int', 'float'], true));
        $this->assertSame('', Coercion::union('', ['int', 'float']));
        $this->assertSame('', Coercion::union('', ['string', 'int'], true));
    }

    public function testNestMakesDataSetsFromNestedData(): void
    {
        $values = Coercion::nest([
            'username' => 'bob',
            'primary_ns' => ['host' => 'ns1.example.com'],
            'nameservers' => [['host' => 'ns1.example.com'], ['host' => 'ns2.example.com']],
        ], Account::rules());

        $this->assertSame('bob', $values['username']);
        $this->assertInstanceOf(NameServer::class, $values['primary_ns']);
        $this->assertCount(2, $values['nameservers']);
        $this->assertContainsOnlyInstancesOf(NameServer::class, $values['nameservers']);
        $this->assertSame(['host' => 'ns2.example.com'], $values['nameservers'][1]->raw());
    }

    public function testNestReadsTheRulesOfADataSetWithARulesMethod(): void
    {
        $values = Coercion::nest(
            ['child' => ['name' => 'a'], 'children' => [['name' => 'b']]],
            TestParentDataSet::rules()
        );

        $this->assertInstanceOf(TestNameDataSet::class, $values['child']);
        $this->assertContainsOnlyInstancesOf(TestNameDataSet::class, $values['children']);
    }

    public function testNestLeavesAValueThatIsNotAnArray(): void
    {
        $values = Coercion::nest(['primary_ns' => null, 'nameservers' => 'none'], Account::rules());

        $this->assertSame(['primary_ns' => null, 'nameservers' => 'none'], $values);
    }

    public function testNestValueConvertsOneValue(): void
    {
        $rules = Account::rules();

        $this->assertInstanceOf(
            NameServer::class,
            Coercion::nestValue('primary_ns', ['host' => 'ns1.example.com'], $rules)
        );
        $this->assertContainsOnlyInstancesOf(
            NameServer::class,
            Coercion::nestValue('nameservers', [['host' => 'ns1.example.com']], $rules)
        );
        $this->assertSame(['a'], Coercion::nestValue('tags', ['a'], $rules));
        $this->assertSame('bob', Coercion::nestValue('username', 'bob', $rules));
    }

    public function testNestedDataSetDoesNotValidateItself(): void
    {
        $nameServer = Coercion::toDataSet(['host' => 'ns1.example.com'], NameServer::class);

        $this->assertInstanceOf(NameServer::class, $nameServer);
        $this->assertFalse($nameServer->autoValidation());
    }

    public function testNestUsesTheGivenFactory(): void
    {
        $made = [];
        $make = static function ($data, string $class) use (&$made) {
            $made[] = [$data, $class];

            return Coercion::toDataSet($data, $class);
        };

        Coercion::nest(['primary_ns' => ['host' => 'ns1.example.com']], Account::rules(), $make);
        Coercion::nestValue('nameservers', [['host' => 'ns2.example.com']], Account::rules(), $make);

        $this->assertSame([
            [['host' => 'ns1.example.com'], NameServer::class],
            [['host' => 'ns2.example.com'], NameServer::class],
        ], $made);
    }
}
