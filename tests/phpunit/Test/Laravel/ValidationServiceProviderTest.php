<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Laravel;

use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\Factory as FactoryContract;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Upmind\ProvisionBase\Laravel\ValidationServiceProvider;
use Upmind\ProvisionBase\Provider\DataSet\DataSet;

class ValidationServiceProviderTest extends TestCase
{
    private Container $app;

    protected function setUp(): void
    {
        $this->app = new Container();
        $this->app->singleton('validator', function (Container $app) {
            return new Factory(new Translator(new ArrayLoader(), 'en'), $app);
        });
        $this->app->alias('validator', FactoryContract::class);
    }

    protected function tearDown(): void
    {
        DataSet::setValidatorFactory(null);
    }

    public function testRegistersRulesWhenValidatorResolvedBeforeBoot(): void
    {
        $this->app->make('validator');

        (new ValidationServiceProvider($this->app))->boot();

        $this->assertCustomRulesRegistered();
    }

    public function testRegistersRulesWhenValidatorResolvedAfterBoot(): void
    {
        (new ValidationServiceProvider($this->app))->boot();

        $this->assertCustomRulesRegistered();
    }

    public function testInternationalPhoneFailureKeepsItsMessage(): void
    {
        (new ValidationServiceProvider($this->app))->boot();

        /** @var Factory $factory */
        $factory = $this->app->make('validator');
        $validator = $factory->make(['phone' => '07400123456'], ['phone' => 'international_phone']);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('InternationalPhone', $validator->failed()['phone']);
        $this->assertSame(['The phone number must begin with +{dialing code}'], $validator->errors()->get('phone'));
    }

    public function testInternationalPhoneReadsAStringOrAnInteger(): void
    {
        (new ValidationServiceProvider($this->app))->boot();

        /** @var Factory $factory */
        $factory = $this->app->make('validator');
        $rules = ['phone' => 'international_phone:country'];

        $this->assertTrue($factory->make(['phone' => '07400123456', 'country' => 'GB'], $rules)->passes());
        $this->assertTrue($factory->make(['phone' => 7400123456, 'country' => 'GB'], $rules)->passes());

        foreach ([7400123456.0, true, null, ['07400123456']] as $value) {
            $this->assertFalse($factory->make(['phone' => $value, 'country' => 'GB'], $rules)->passes());
            $this->assertFalse($factory->make(['phone' => $value], ['phone' => 'international_phone'])->passes());
        }
    }

    public function testCountryCodeReadsAString(): void
    {
        (new ValidationServiceProvider($this->app))->boot();

        /** @var Factory $factory */
        $factory = $this->app->make('validator');

        foreach ([826, 1.5, true, null, ['GB']] as $value) {
            $this->assertFalse($factory->make(['v' => $value], ['v' => 'country_code'])->passes());
        }
    }

    public function testTypePassesForAValueThatPassesOneOfTheTypeRules(): void
    {
        (new ValidationServiceProvider($this->app))->boot();

        /** @var Factory $factory */
        $factory = $this->app->make('validator');

        foreach (['a', 5, '5'] as $value) {
            $this->assertTrue($factory->make(['v' => $value], ['v' => 'type:string,integer'])->passes());
        }

        foreach ([5.5, [1], null] as $value) {
            $validator = $factory->make(['v' => $value], ['v' => 'type:string,integer']);

            $this->assertFalse($validator->passes());
            $this->assertSame(['v' => ['Type' => ['string', 'integer']]], $validator->failed());
        }
    }

    public function testTypeRejectsAParameterThatIsNotATypeRule(): void
    {
        (new ValidationServiceProvider($this->app))->boot();

        /** @var Factory $factory */
        $factory = $this->app->make('validator');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The type rule does not accept int. Use string, integer, numeric,');

        $factory->make(['v' => 5], ['v' => 'type:string,int'])->passes();
    }

    private function assertCustomRulesRegistered(): void
    {
        /** @var Factory $factory */
        $factory = $this->app->make('validator');

        $this->assertTrue($factory->make(['v' => 'example.com'], ['v' => 'domain_name'])->passes());
        $this->assertFalse($factory->make(['v' => 'not a domain'], ['v' => 'domain-name'])->passes());
        $this->assertTrue($factory->make(['v' => 'a-b.c_d'], ['v' => 'alpha_dash_dot'])->passes());
        $this->assertFalse($factory->make(['v' => 'a b'], ['v' => 'alpha-dash-dot'])->passes());
        $this->assertTrue($factory->make(['v' => 'a_b'], ['v' => 'alpha_score'])->passes());
        $this->assertFalse($factory->make(['v' => 'a-b'], ['v' => 'alpha-score'])->passes());
        $this->assertTrue($factory->make(['v' => 'GB'], ['v' => 'country_code'])->passes());
        $this->assertFalse($factory->make(['v' => 'XX'], ['v' => 'country_code'])->passes());
        $this->assertTrue($factory->make(['v' => 4], ['v' => 'step:2'])->passes());
        $this->assertFalse($factory->make(['v' => 3], ['v' => 'step:2'])->passes());
    }
}
