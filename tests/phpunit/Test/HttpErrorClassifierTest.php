<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test;

use DateTimeImmutable;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SoapFault;
use Upmind\ProvisionBase\HttpErrorClassifier;
use Upmind\ProvisionBase\Result\ErrorCode;

class HttpErrorClassifierTest extends TestCase
{
    private const NOW = '2030-01-01T00:00:00Z';

    /**
     * @return array<string, array{int, ErrorCode|null}>
     */
    public static function statusProvider(): array
    {
        return [
            '400' => [400, null],
            '401' => [401, ErrorCode::AuthenticationFailed],
            '403' => [403, null],
            '404' => [404, null],
            '429' => [429, ErrorCode::RateLimited],
            '500' => [500, null],
            '502' => [502, ErrorCode::ProviderUnavailable],
            '503' => [503, ErrorCode::ProviderUnavailable],
            '504' => [504, ErrorCode::ProviderUnavailable],
        ];
    }

    #[DataProvider('statusProvider')]
    public function testGetErrorCode(int $status, ?ErrorCode $code): void
    {
        $this->assertSame($code, HttpErrorClassifier::getErrorCode(self::exception($status)));
    }

    public function testRequestExceptionWithoutResponseHasNoErrorCode(): void
    {
        $e = RequestException::create(new Request('GET', 'https://example.com'));

        $this->assertNull(HttpErrorClassifier::getStatus($e));
        $this->assertNull(HttpErrorClassifier::getErrorCode($e));
    }

    public function testConnectExceptionHasNoErrorCode(): void
    {
        $e = new ConnectException('Connection refused', new Request('GET', 'https://example.com'));

        $this->assertNull(HttpErrorClassifier::getErrorCode($e));
    }

    public function testFindReturnsFirstHttpErrorInChain(): void
    {
        $httpError = self::exception(429);
        $e = new RuntimeException('outer', 0, new RuntimeException('inner', 0, $httpError));

        $this->assertSame($httpError, HttpErrorClassifier::find($e));
        $this->assertNull(HttpErrorClassifier::find(new RuntimeException('x', 0, self::exception(404))));
    }

    /**
     * @return array<string, array{string, int|null}>
     */
    public static function soapFaultProvider(): array
    {
        return [
            'unauthorized' => ['Unauthorized', 401],
            'rate limit' => ['Too Many Requests', 429],
            'bad gateway' => ['Bad Gateway', 502],
            'unavailable' => ['Service Unavailable', 503],
            'gateway timeout' => ['Gateway Timeout', 504],
            'other' => ['Not Found', null],
        ];
    }

    #[RequiresPhpExtension('soap')]
    #[DataProvider('soapFaultProvider')]
    public function testSoapFaultStatus(string $faultString, ?int $status): void
    {
        $this->assertSame($status, HttpErrorClassifier::getStatus(new SoapFault('HTTP', $faultString)));
    }

    #[RequiresPhpExtension('soap')]
    public function testSoapFaultWithOtherCodeHasNoStatus(): void
    {
        $this->assertNull(HttpErrorClassifier::getStatus(new SoapFault('Server', 'Too Many Requests')));
    }

    public function testGetFields(): void
    {
        $now = new DateTimeImmutable(self::NOW);

        $this->assertSame(
            ['retry_after' => '2030-01-01T00:01:00Z', 'host' => 'example.com'],
            HttpErrorClassifier::getFields(self::exception(429, ['Retry-After' => '60']), $now)
        );
        $this->assertSame(
            ['retry_after' => null, 'host' => 'example.com'],
            HttpErrorClassifier::getFields(self::exception(503), $now)
        );
        $this->assertSame(['host' => 'example.com'], HttpErrorClassifier::getFields(self::exception(401), $now));
    }

    public function testGetDebugDataHasNoCredentialsOrQueryString(): void
    {
        $debug = HttpErrorClassifier::getDebugData(self::exception(429));

        $this->assertSame(429, $debug['status']);
        $this->assertSame('https://example.com/api', $debug['url']);
        $this->assertStringNotContainsString('secret', json_encode($debug));
    }

    /**
     * @return array<string, array{array<string,string>, string|null}>
     */
    public static function retryAfterProvider(): array
    {
        return [
            'no headers' => [[], null],
            'retry-after seconds' => [['Retry-After' => '120'], '2030-01-01T00:02:00Z'],
            'retry-after zero' => [['Retry-After' => '0'], '2030-01-01T00:00:00Z'],
            'retry-after date' => [['Retry-After' => 'Tue, 01 Jan 2030 01:00:00 GMT'], '2030-01-01T01:00:00Z'],
            'retry-after past date' => [['Retry-After' => 'Mon, 31 Dec 2029 23:00:00 GMT'], '2030-01-01T00:00:00Z'],
            'retry-after invalid' => [['Retry-After' => 'soon'], null],
            'retry-after negative' => [['Retry-After' => '-5'], null],
            'ratelimit-reset' => [['RateLimit-Reset' => '30'], '2030-01-01T00:00:30Z'],
            'x-ratelimit-reset seconds' => [['X-RateLimit-Reset' => '45'], '2030-01-01T00:00:45Z'],
            'x-ratelimit-reset epoch' => [['X-RateLimit-Reset' => '1893456300'], '2030-01-01T00:05:00Z'],
            'x-ratelimit-reset epoch ms' => [['X-RateLimit-Reset' => '1893456300000'], '2030-01-01T00:05:00Z'],
            'x-ratelimit-reset decimal' => [['X-RateLimit-Reset' => '1.2'], '2030-01-01T00:00:02Z'],
            'retry-after first' => [
                ['Retry-After' => '10', 'RateLimit-Reset' => '20', 'X-RateLimit-Reset' => '30'],
                '2030-01-01T00:00:10Z',
            ],
            'invalid falls through' => [['Retry-After' => 'soon', 'RateLimit-Reset' => '20'], '2030-01-01T00:00:20Z'],
            'at max' => [['Retry-After' => (string)HttpErrorClassifier::MAX_RETRY_AFTER], '2030-02-01T00:00:00Z'],
            'after max' => [['Retry-After' => (string)(HttpErrorClassifier::MAX_RETRY_AFTER + 1)], null],
        ];
    }

    #[DataProvider('retryAfterProvider')]
    public function testGetRetryAfter(array $headers, ?string $expected): void
    {
        $this->assertSame(
            $expected,
            HttpErrorClassifier::getRetryAfter(new Response(429, $headers), new DateTimeImmutable(self::NOW))
        );
    }

    public function testGetRetryAfterUsesUtc(): void
    {
        $now = new DateTimeImmutable('2030-01-01 05:00:00', new \DateTimeZone('Asia/Tokyo'));

        $this->assertSame(
            '2029-12-31T20:01:00Z',
            HttpErrorClassifier::getRetryAfter(new Response(429, ['Retry-After' => '60']), $now)
        );
    }

    private static function exception(int $status, array $headers = []): RequestException
    {
        return RequestException::create(
            new Request('GET', 'https://user:secret@example.com/api?key=secret'),
            new Response($status, $headers)
        );
    }
}
