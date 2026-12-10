<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Test;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SoapFault;
use Throwable;
use Upmind\ProvisionBase\Exception\ProviderAuthenticationError;
use Upmind\ProvisionBase\Exception\ProviderConnectionError;
use Upmind\ProvisionBase\Exception\ProviderRateLimitError;
use Upmind\ProvisionBase\Exception\ProviderUnavailableError;
use Upmind\ProvisionBase\Exception\ProvisionFunctionError;
use Upmind\ProvisionBase\Provider;
use Upmind\ProvisionBase\ProviderJob;
use Upmind\ProvisionBase\Registry\Data\Contract\ProviderRegisterInterface;
use Upmind\ProvisionBase\Registry\Data\DataSetRegister;
use Upmind\ProvisionBase\Registry\Data\FunctionRegister;
use Upmind\ProvisionBase\Result\Result;
use Upmind\ProvisionBase\TestStub\TestDataSet;
use Upmind\ProvisionBase\TestStub\TestProvider;

class ProviderJobTest extends TestCase
{
    private Provider&Stub $provider;
    private ProviderRegisterInterface&Stub $providerRegister;
    private FunctionRegister&Stub $functionRegister;

    protected function setUp(): void
    {
        $this->providerRegister = $this->createStub(ProviderRegisterInterface::class);
        $this->provider = $this->createStub(Provider::class);
        $this->functionRegister = $this->createStub(FunctionRegister::class);
    }

    public function testConstructorCreatesJobSuccessfully(): void
    {
        $this->provider->method('getRegister')->willReturn($this->providerRegister);
        $this->providerRegister->method('hasFunction')->willReturnMap([['testFunction', true]]);

        $job = new ProviderJob($this->provider, 'testFunction', []);

        $this->assertSame($this->provider, $job->getProvider());
        $this->assertSame('testFunction', $job->getFunction());
    }

    public function testGetFunctionRegisterReturnsCorrectRegister(): void
    {
        $this->provider->method('getRegister')->willReturn($this->providerRegister);
        $this->providerRegister->method('hasFunction')->willReturn(true);
        $this->providerRegister->method('getFunction')->willReturnMap([['testFunction', $this->functionRegister]]);

        $job = new ProviderJob($this->provider, 'testFunction');

        $this->assertSame($this->functionRegister, $job->getFunctionRegister());
    }

    public function testGetParameterDataSetClassReturnsCorrectClass(): void
    {
        $dataSetRegister = $this->createStub(DataSetRegister::class);
        $dataSetRegister->method('getClass')->willReturn(TestDataSet::class);

        $this->provider->method('getRegister')->willReturn($this->providerRegister);
        $this->providerRegister->method('hasFunction')->willReturn(true);
        $this->providerRegister->method('getFunction')->willReturn($this->functionRegister);
        $this->functionRegister->method('getParameter')->willReturn($dataSetRegister);

        $job = new ProviderJob($this->provider, 'testFunction');

        $this->assertSame(TestDataSet::class, $job->getParameterDataSetClass());
    }

    public function testExecuteRendersConnectionError(): void
    {
        $result = $this->executeThrowing(new ConnectException(
            'Connection refused for URI https://user:secret@example.com/api?key=secret',
            new Request('GET', 'https://user:secret@example.com/api?key=secret')
        ));

        $this->assertTrue($result->isError());
        $this->assertSame('Provider API connection failed', $result->getMessage());
        $this->assertInstanceOf(ProviderConnectionError::class, $result->getException());
        $this->assertSame(
            ['code' => 'connection_error', 'reason' => 'connect', 'host' => 'example.com', 'data' => null],
            $result->getError()
        );
        $this->assertSame([
            'type' => ConnectException::class,
            'message' => 'Connection refused for URI https://example.com/api',
            'url' => 'https://example.com/api',
        ], $result->getDebug()['connection_error']);
        $this->assertSame(
            'Connection refused for URI https://example.com/api',
            $result->getDebug()['provider_exception']['message']
        );
    }

    public function testExecuteRendersWrappedConnectionError(): void
    {
        $connectException = new ConnectException('Connection refused', new Request('GET', 'https://example.com'));

        $result = $this->executeThrowing(new RuntimeException('API call failed', 0, $connectException));

        $this->assertSame('Provider API connection failed', $result->getMessage());
        $this->assertSame(ConnectException::class, $result->getDebug()['connection_error']['type']);
        $this->assertSame(ConnectException::class, $result->getDebug()['provider_exception']['type']);
    }

    public function testExecuteClassifiesProvisionFunctionErrorWithConnectionError(): void
    {
        $connectException = new ConnectException('Connection refused', new Request('GET', 'https://example.com'));

        $result = $this->executeThrowing(
            ProvisionFunctionError::create('Custom error', $connectException)
                ->withData(['a' => 1])
                ->withDebug(['b' => 2])
        );

        $this->assertSame('Custom error', $result->getMessage());
        $this->assertSame(
            ['code' => 'connection_error', 'reason' => 'connect', 'host' => 'example.com', 'data' => ['a' => 1]],
            $result->getError()
        );
        $this->assertSame(2, $result->getDebug()['b']);
        $this->assertSame(ConnectException::class, $result->getDebug()['connection_error']['type']);
    }

    public function testExecuteRendersRateLimitError(): void
    {
        $result = $this->executeThrowing(self::responseException(429, ['Retry-After' => '120']));

        $this->assertSame('Provider API rate limit reached', $result->getMessage());
        $this->assertInstanceOf(ProviderRateLimitError::class, $result->getException());
        $this->assertSame('rate_limited', $result->getErrorCode());
        $this->assertSame('example.com', $result->getError()['host']);
        $this->assertEqualsWithDelta(
            time() + 120,
            strtotime($result->getError()['retry_after']),
            2
        );
        $this->assertSame([
            'type' => ClientException::class,
            'message' => 'Client error: `GET https://example.com/api` resulted in a `429 Too Many Requests` response',
            'status' => 429,
            'url' => 'https://example.com/api',
        ], $result->getDebug()['http_error']);
        $this->assertStringNotContainsString('secret', json_encode($result));
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function httpErrorProvider(): array
    {
        return [
            '401' => [401, 'authentication_failed', ProviderAuthenticationError::class],
            '502' => [502, 'provider_unavailable', ProviderUnavailableError::class],
            '503' => [503, 'provider_unavailable', ProviderUnavailableError::class],
            '504' => [504, 'provider_unavailable', ProviderUnavailableError::class],
        ];
    }

    #[DataProvider('httpErrorProvider')]
    public function testExecuteRendersHttpError(int $status, string $code, string $class): void
    {
        $result = $this->executeThrowing(self::responseException($status));

        $this->assertSame($code, $result->getErrorCode());
        $this->assertInstanceOf($class, $result->getException());
        $this->assertSame($class::MESSAGE, $result->getMessage());
    }

    public function testExecuteRendersOtherHttpErrorAsProviderInternalError(): void
    {
        $result = $this->executeThrowing(self::responseException(404));

        $this->assertSame('provider_internal_error', $result->getErrorCode());
        $this->assertArrayNotHasKey('http_error', $result->getDebug());
    }

    public function testExecuteClassifiesProvisionFunctionErrorWithHttpError(): void
    {
        $previous = new RuntimeException('API error', 0, self::responseException(429));

        $result = $this->executeThrowing(
            ProvisionFunctionError::create('Order failed', $previous)->withData(['order_id' => 'abc'])
        );

        $this->assertSame('Order failed', $result->getMessage());
        $this->assertSame(
            ['code' => 'rate_limited', 'retry_after' => null, 'host' => 'example.com', 'data' => ['order_id' => 'abc']],
            $result->getError()
        );
        $this->assertSame(
            'Client error: `GET https://example.com/api` resulted in a `429 Too Many Requests` response',
            $result->getDebug()['provider_exception']['message']
        );
    }

    public function testExecuteKeepsErrorWithSystemCode(): void
    {
        $result = $this->executeThrowing(ProviderAuthenticationError::create('Bad key', self::responseException(503)));

        $this->assertSame('Bad key', $result->getMessage());
        $this->assertSame('authentication_failed', $result->getErrorCode());
    }

    #[RequiresPhpExtension('soap')]
    public function testExecuteRendersSoapFaultRateLimit(): void
    {
        $result = $this->executeThrowing(new SoapFault('HTTP', 'Too Many Requests'));

        $this->assertSame(
            ['code' => 'rate_limited', 'retry_after' => null, 'host' => null, 'data' => null],
            $result->getError()
        );
    }

    public function testExecuteRendersPhpErrorAsProviderInternalError(): void
    {
        $result = $this->executeThrowing(new \Error('Call to undefined method'));

        $this->assertSame('Critical provision provider error', $result->getMessage());
        $this->assertSame('provider_internal_error', $result->getErrorCode());
    }

    public function testExecuteRendersOtherExceptionAsProviderInternalError(): void
    {
        $result = $this->executeThrowing(new RuntimeException('Something failed at https://example.com?key=abc'));

        $this->assertSame('Internal provision provider error', $result->getMessage());
        $this->assertSame('provider_internal_error', $result->getErrorCode());
        $this->assertArrayNotHasKey('connection_error', $result->getDebug());
        $this->assertSame(
            'Something failed at https://example.com?key=abc',
            $result->getDebug()['provider_exception']['message']
        );
    }

    private static function responseException(int $status, array $headers = []): ClientException|ServerException
    {
        $request = new Request('GET', 'https://user:secret@example.com/api?key=secret');
        $exception = RequestException::create($request, new Response($status, $headers));

        assert($exception instanceof ClientException || $exception instanceof ServerException);

        return $exception;
    }

    private function executeThrowing(Throwable $e): Result
    {
        $dataSetRegister = $this->createStub(DataSetRegister::class);
        $dataSetRegister->method('getClass')->willReturn(TestDataSet::class);

        $this->functionRegister->method('getParameter')->willReturn($dataSetRegister);
        $this->functionRegister->method('getReturn')->willReturn($dataSetRegister);
        $this->providerRegister->method('hasFunction')->willReturn(true);
        $this->providerRegister->method('getFunction')->willReturn($this->functionRegister);
        $this->provider->method('getRegister')->willReturn($this->providerRegister);
        $this->provider->method('getInstance')->willReturn(new class ($e) extends TestProvider {
            private Throwable $exception;

            public function __construct(Throwable $exception)
            {
                $this->exception = $exception;
            }

            public function testFunction(): void
            {
                throw $this->exception;
            }
        });

        return (new ProviderJob($this->provider, 'testFunction'))->execute();
    }
}
