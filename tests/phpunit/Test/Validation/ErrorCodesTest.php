<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Validation;

use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\Factory as FactoryContract;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use LogicException;
use PHPUnit\Framework\TestCase;
use Upmind\ProvisionBase\Exception\InvalidDataSetException;
use Upmind\ProvisionBase\Laravel\Validation\ErrorCodes;
use Upmind\ProvisionBase\Laravel\ValidationServiceProvider;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;
use Upmind\ProvisionBase\Provider\DataSet\Validator as DataSetValidator;

class ErrorCodesTest extends TestCase
{
    private static Factory $factory;

    public static function setUpBeforeClass(): void
    {
        $app = new Container();
        Container::setInstance($app);
        $app->singleton('validator', function (Container $app) {
            return new Factory(new Translator(new ArrayLoader(), 'en'), $app);
        });
        $app->alias('validator', FactoryContract::class);

        (new ValidationServiceProvider($app))->boot();

        self::$factory = $app->make('validator');
    }

    public static function tearDownAfterClass(): void
    {
        DataSet::setValidatorFactory(null);
        Container::setInstance(null);
    }

    public function testRuleWithoutVariant(): void
    {
        $this->assertSame('required_if', ErrorCodes::code('RequiredIf', ['required_if:a,b', 'integer']));
        $this->assertSame(['required_if'], ErrorCodes::ofRule('required-if:a,b'));
    }

    public function testRulesOfTheFieldGiveTheVariant(): void
    {
        $this->assertSame('min.numeric', ErrorCodes::code('Min', ['int', 'min:3']));
        $this->assertSame('min.numeric', ErrorCodes::code('Min', ['array', 'decimal:2', 'min:3']));
        $this->assertSame('min.array', ErrorCodes::code('Min', ['list', 'min:3']));
        $this->assertSame('min.string', ErrorCodes::code('Min', ['min:3']));
        $this->assertSame(['max.array', 'max.numeric', 'max.string'], ErrorCodes::ofRule('max:3'));
    }

    public function testNumericValueGivesComparisonRulesTheNumericVariant(): void
    {
        $this->assertSame('gt.numeric', ErrorCodes::code('Gt', ['gt:5'], 3));
        $this->assertSame('gt.numeric', ErrorCodes::code('Gt', ['gt:5'], '3'));
        $this->assertSame('gt.string', ErrorCodes::code('Gt', ['gt:5'], 'abc'));
        $this->assertSame('min.string', ErrorCodes::code('Min', ['min:5'], 3));
    }

    public function testNestedDataSetFieldsHaveTheirOwnVariant(): void
    {
        $validator = $this->validator(
            ['name' => 'ab', 'limits' => ['count' => 1, 'tags' => ['a']]],
            [
                'name' => ['string', 'min:3'],
                'limits' => ['upmind_nested_data_set'],
                'limits.count' => ['integer', 'min:5'],
                'limits.tags' => ['array', 'min:2'],
            ]
        );

        $this->assertInstanceOf(DataSetValidator::class, $validator);
        $this->assertFalse($validator->passes());
        $this->assertSame(
            ['limits.count' => ['min.numeric'], 'limits.tags' => ['min.array'], 'name' => ['min.string']],
            self::sorted(ErrorCodes::fromValidator($validator))
        );
    }

    public function testFieldHasEachCodeOnce(): void
    {
        // The step rule fails as numeric for a value which is not numeric.
        $validator = $this->validator(['value' => 'abc'], ['value' => ['numeric', 'step:2']]);

        $this->assertFalse($validator->passes());
        $this->assertCount(2, $validator->failed()['value']);
        $this->assertSame(['value' => ['numeric']], ErrorCodes::fromValidator($validator));
    }

    public function testValidDataHasNoErrorCodes(): void
    {
        $validator = $this->validator(['name' => 'abc'], ['name' => ['string', 'min:3']]);

        $this->assertTrue($validator->passes());
        $this->assertSame([], ErrorCodes::fromValidator($validator));
    }

    public function testExceptionHasErrorCodesWithPrefix(): void
    {
        $validator = $this->validator(
            ['port' => 0],
            ['host' => ['required'], 'port' => ['integer', 'between:1,65535']]
        );
        $this->assertFalse($validator->passes());

        $exception = new InvalidDataSetException(new ValidationException($validator));

        $this->assertSame(
            ['host' => ['required'], 'port' => ['between.numeric']],
            self::sorted($exception->errorCodes())
        );
        $this->assertSame(
            ['parameters.host' => ['required'], 'parameters.port' => ['between.numeric']],
            self::sorted($exception->setErrorPrefix('parameters')->errorCodes())
        );
        $this->assertSame(
            array_keys($exception->errors()),
            array_keys($exception->errorCodes())
        );
    }

    public function testExceptionThrowsForAValidatorWhichIsNotALaravelValidator(): void
    {
        $validationException = (new \ReflectionClass(ValidationException::class))->newInstanceWithoutConstructor();
        $validationException->validator = $this->createStub(ValidatorContract::class);

        $exception = new InvalidDataSetException($validationException);

        $this->expectException(LogicException::class);

        $exception->errorCodes();
    }

    private function validator(array $data, array $rules): Validator
    {
        return self::$factory->make($data, $rules);
    }

    /**
     * @param array<string,string[]> $codes
     *
     * @return array<string,string[]>
     */
    private static function sorted(array $codes): array
    {
        ksort($codes);

        return $codes;
    }
}
