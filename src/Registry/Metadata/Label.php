<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Registry\Metadata;

/**
 * Makes a display label from an identifier.
 */
final class Label
{
    /**
     * Words that a label shows in upper case.
     *
     * @var string[]
     */
    private const ACRONYMS = [
        'api', 'cpu', 'csr', 'dns', 'dnssec', 'epp', 'ftp', 'id', 'ip', 'ips', 'iso',
        'php', 'ram', 'sld', 'ssh', 'ssl', 'sso', 'tld', 'url', 'vat',
    ];

    /**
     * Make a label from a camel case, snake case or kebab case identifier,
     * e.g., `changePackage` gives "Change package" and `customer_id` gives
     * "Customer ID".
     */
    public static function fromIdentifier(string $identifier): string
    {
        $spaced = preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', ' ', $identifier);
        $words = preg_split('/[\s_\-.]+/', strtolower((string) $spaced), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $index => $word) {
            if (in_array($word, self::ACRONYMS, true)) {
                $words[$index] = strtoupper($word);
            } elseif ($index === 0) {
                $words[$index] = ucfirst($word);
            }
        }

        return implode(' ', $words);
    }

    /**
     * Make the default label of an option value. A lower case identifier gives
     * a label as in `fromIdentifier()`. Any other value is its own label.
     */
    public static function fromOptionValue(string $value): string
    {
        return preg_match('/^[a-z][a-z0-9]*(?:[_-][a-z0-9]+)*$/', $value) === 1
            ? self::fromIdentifier($value)
            : $value;
    }
}
