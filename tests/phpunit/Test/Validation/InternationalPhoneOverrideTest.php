<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Validation;

use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\Factory as FactoryContract;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use libphonenumber\PhoneNumberUtil;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Propaganistas\LaravelPhone\PhoneServiceProvider;
use Upmind\ProvisionBase\Laravel\ValidationServiceProvider;

/**
 * Checks that `international_phone` accepts assigned ranges which the 8.x
 * phone number metadata rejects.
 */
class InternationalPhoneOverrideTest extends TestCase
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
        Facade::setFacadeApplication($app);

        (new PhoneServiceProvider($app))->boot();
        (new ValidationServiceProvider($app))->boot();

        self::$factory = $app->make('validator');
    }

    public static function tearDownAfterClass(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
    }

    public static function overrideNumbers(): iterable
    {
        yield 'AU 0454' => ['+61454000000'];
        yield 'AU 0483 6' => ['+61483600000'];
        yield 'AU 0494 5' => ['+61494500000'];
        yield 'AU 0495 0' => ['+61495000000'];
        yield 'AU 0495 3 upper bound' => ['+61495399999'];
        yield 'AU 0496 4 upper bound' => ['+61496499999'];
        yield 'AU with spaces' => ['+61 495 000 000'];
        yield 'SG 8965' => ['+6589650000'];
        yield 'SG 8999' => ['+6589990000'];
    }

    /**
     * The override must be the reason these numbers pass.
     *
     * @dataProvider overrideNumbers
     */
    #[DataProvider('overrideNumbers')]
    public function testMetadataRejectsOverrideNumber(string $phone): void
    {
        $util = PhoneNumberUtil::getInstance();

        $this->assertFalse($util->isValidNumber($util->parse($phone, null)));
    }

    /**
     * @dataProvider overrideNumbers
     */
    #[DataProvider('overrideNumbers')]
    public function testAcceptsOverrideNumber(string $phone): void
    {
        $this->assertTrue(self::passes(['phone' => $phone], 'international_phone'));
    }

    public static function unassignedNumbers(): iterable
    {
        yield 'AU 0495 4' => ['+61495400000'];
        yield 'AU 0495 9' => ['+61495999999'];
        yield 'AU 0496 5' => ['+61496500000'];
        yield 'AU too short' => ['+6149500000'];
        yield 'AU too long' => ['+614950000000'];
        yield 'SG 99' => ['+6599000000'];
        yield 'SG 800' => ['+6580000000'];
        yield 'SG too short' => ['+658965000'];
    }

    /**
     * @dataProvider unassignedNumbers
     */
    #[DataProvider('unassignedNumbers')]
    public function testRejectsUnassignedNumber(string $phone): void
    {
        $this->assertFalse(self::passes(['phone' => $phone], 'international_phone'));
    }

    public static function countryCases(): iterable
    {
        yield 'AU international format with country AU' => ['+61495000000', 'AU', true];
        yield 'AU international format with lower case country' => ['+61495000000', 'au', true];
        yield 'SG international format with country SG' => ['+6589650000', 'SG', true];
        yield 'SG national format with country SG' => ['89650000', 'SG', true];
        yield 'SG national format with spaces' => ['8965 0000', 'SG', true];
        yield 'SG national format with lower case country' => ['89650000', 'sg', true];
        yield 'AU number with country GB' => ['+61495000000', 'GB', false];
        yield 'SG number with country AU' => ['+6589650000', 'AU', false];
        yield 'SG national format with country AU' => ['89650000', 'AU', false];
        yield 'AU unassigned range with country AU' => ['+61495400000', 'AU', false];
        yield 'SG unassigned range with country SG' => ['99000000', 'SG', false];
        yield 'AU number with unknown country' => ['+61495000000', 'ZZ', false];
    }

    /**
     * National format cases use Singapore. The older fallback patterns accept
     * a 0 and 9 digits for any country, which matches every Australian
     * national format mobile number.
     *
     * @dataProvider countryCases
     */
    #[DataProvider('countryCases')]
    public function testOverrideWithCountry(string $phone, string $country, bool $expected): void
    {
        $data = ['phone' => $phone, 'country' => $country];

        $this->assertSame($expected, self::passes($data, 'international_phone:country'));
    }

    public function testNationalFormatWithoutCountryFails(): void
    {
        $this->assertFalse(self::passes(['phone' => '89650000'], 'international_phone'));
    }

    /**
     * @param array<string,mixed> $data
     */
    private static function passes(array $data, string $rule): bool
    {
        return self::$factory->make($data, ['phone' => [$rule]])->passes();
    }
}
