<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test\Registry\Metadata;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Upmind\ProvisionBase\Registry\Metadata\Label;

class LabelTest extends TestCase
{
    /**
     * @dataProvider identifiers
     */
    #[DataProvider('identifiers')]
    public function testFromIdentifier(string $identifier, string $label): void
    {
        $this->assertSame($label, Label::fromIdentifier($identifier));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function identifiers(): array
    {
        return [
            'one word' => ['create', 'Create'],
            'camel case' => ['changePackage', 'Change package'],
            'camel case with an acronym' => ['getEppCode', 'Get EPP code'],
            'acronym first' => ['ipAddress', 'IP address'],
            'upper case run' => ['getURLInfo', 'Get URL info'],
            'snake case' => ['package_name', 'Package name'],
            'snake case with an acronym' => ['customer_id', 'Customer ID'],
            'kebab case' => ['example-host', 'Example host'],
            'class name' => ['AccountUsername', 'Account username'],
            'digits' => ['ns1', 'Ns1'],
        ];
    }

    /**
     * @dataProvider optionValues
     */
    #[DataProvider('optionValues')]
    public function testFromOptionValue(string $value, string $label): void
    {
        $this->assertSame($label, Label::fromOptionValue($value));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function optionValues(): array
    {
        return [
            'lower case word' => ['monthly', 'Monthly'],
            'snake case' => ['per_month', 'Per month'],
            'kebab case' => ['pay-as-you-go', 'Pay as you go'],
            'acronym' => ['ssh', 'SSH'],
            'upper case' => ['POST', 'POST'],
            'mixed case' => ['TLSv1.2', 'TLSv1.2'],
            'digit first' => ['4wd', '4wd'],
            'number' => ['10', '10'],
            'host name' => ['example.com', 'example.com'],
            'empty' => ['', ''],
        ];
    }}
