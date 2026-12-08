<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use SoapFault;
use Throwable;
use Upmind\ProvisionBase\Result\ErrorCode;

/**
 * Detects provider API HTTP errors which have a system error code (rate limit,
 * unavailable, authentication) in exceptions thrown by provider code. Supports
 * Guzzle 6, 7 and 8 response exceptions and ext-soap.
 */
class HttpErrorClassifier
{
    /**
     * The latest retry_after, in seconds from now. A later time is a parse
     * error, not a real limit.
     */
    public const MAX_RETRY_AFTER = 31 * 86400;

    /**
     * HTTP response status codes, with their error code.
     *
     * @var array<int,ErrorCode>
     */
    protected const STATUS_CODES = [
        401 => ErrorCode::AuthenticationFailed,
        429 => ErrorCode::RateLimited,
        502 => ErrorCode::ProviderUnavailable,
        503 => ErrorCode::ProviderUnavailable,
        504 => ErrorCode::ProviderUnavailable,
    ];

    /**
     * Fault strings of ext-soap faults with fault code `HTTP`, with their HTTP
     * status. ext-soap uses the reason phrase of the response as the fault
     * string.
     *
     * @var array<string,int>
     */
    protected const SOAP_FAULT_STATUSES = [
        'unauthorized' => 401,
        'too many requests' => 429,
        'bad gateway' => 502,
        'service unavailable' => 503,
        'gateway timeout' => 504,
    ];

    /**
     * Get the first HTTP error with a system error code in the exception
     * chain, if any.
     */
    public static function find(Throwable $e): ?Throwable
    {
        do {
            if (static::getErrorCode($e) !== null) {
                return $e;
            }
        } while ($e = $e->getPrevious());

        return null;
    }

    /**
     * Get the error code of the given HTTP error, or null if it has none. This
     * does not check previous exceptions.
     */
    public static function getErrorCode(Throwable $e): ?ErrorCode
    {
        return static::STATUS_CODES[static::getStatus($e) ?? 0] ?? null;
    }

    /**
     * Get the HTTP response status of the given exception, if known.
     */
    public static function getStatus(Throwable $e): ?int
    {
        if ($response = static::getResponse($e)) {
            return $response->getStatusCode();
        }

        if ($e instanceof SoapFault && $e->faultcode === 'HTTP') {
            return static::SOAP_FAULT_STATUSES[strtolower(trim($e->getMessage()))] ?? null;
        }

        return null;
    }

    /**
     * Get the error fields of the given HTTP error: host, and retry_after for a
     * rate limit or unavailable error. The fields contain no URL path,
     * credentials or query strings.
     *
     * @return array<string,string|null>
     */
    public static function getFields(Throwable $e, ?DateTimeInterface $now = null): array
    {
        $fields = [];

        if (in_array(static::getErrorCode($e), [ErrorCode::RateLimited, ErrorCode::ProviderUnavailable], true)) {
            $response = static::getResponse($e);
            $fields['retry_after'] = $response ? static::getRetryAfter($response, $now) : null;
        }

        $fields['host'] = static::getRequest($e)?->getUri()->getHost() ?: null;

        return $fields;
    }

    /**
     * Get debug data for the given HTTP error. The data contains no URL
     * credentials or query strings.
     *
     * @return array<string,string|int|null>
     */
    public static function getDebugData(Throwable $e): array
    {
        $debug = [
            'type' => get_class($e),
            'message' => ConnectionErrorClassifier::sanitiseMessage($e->getMessage()),
            'status' => static::getStatus($e),
        ];

        if ($request = static::getRequest($e)) {
            $debug['url'] = ConnectionErrorClassifier::sanitiseUrl((string)$request->getUri());
        }

        return $debug;
    }

    /**
     * Get the time when the client can retry, as an ISO-8601 UTC time. Headers,
     * in order of precedence:
     *
     * - `Retry-After`: seconds, or an HTTP date
     * - `RateLimit-Reset`: seconds
     * - `X-RateLimit-Reset`: epoch seconds or milliseconds if at least 10^9,
     *   else seconds
     *
     * A time in the past becomes now. A time later than MAX_RETRY_AFTER gives
     * null.
     */
    public static function getRetryAfter(ResponseInterface $response, ?DateTimeInterface $now = null): ?string
    {
        $utc = new DateTimeZone('UTC');
        $now = DateTimeImmutable::createFromInterface($now ?? new DateTimeImmutable())->setTimezone($utc);

        $time = static::parseRetryAfter($response->getHeaderLine('Retry-After'), $now)
            ?? static::parseSeconds($response->getHeaderLine('RateLimit-Reset'), $now)
            ?? static::parseReset($response->getHeaderLine('X-RateLimit-Reset'), $now);

        if ($time === null || $time->getTimestamp() - $now->getTimestamp() > static::MAX_RETRY_AFTER) {
            return null;
        }

        return max($time, $now)->setTimezone($utc)->format('Y-m-d\TH:i:s\Z');
    }

    protected static function parseRetryAfter(string $value, DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($time = static::parseSeconds($value, $now)) {
            return $time;
        }

        $time = DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', trim($value), new DateTimeZone('UTC'));

        return $time ?: null;
    }

    protected static function parseSeconds(string $value, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $value = trim($value);

        if (!is_numeric($value) || $value < 0) {
            return null;
        }

        return $now->modify(sprintf('+%d seconds', (int)ceil((float)$value)));
    }

    protected static function parseReset(string $value, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $value = trim($value);

        if (!is_numeric($value) || $value < 1e9) {
            return static::parseSeconds($value, $now);
        }

        $epoch = (float)$value >= 1e12 ? (float)$value / 1000 : (float)$value;

        return $now->setTimestamp((int)ceil($epoch));
    }

    protected static function getResponse(Throwable $e): ?ResponseInterface
    {
        // Guzzle 6 and 7: RequestException::getResponse(). Guzzle 8: ResponseException::getResponse().
        if ($e instanceof RequestException && method_exists($e, 'getResponse')) {
            $response = $e->getResponse();

            return $response instanceof ResponseInterface ? $response : null;
        }

        return null;
    }

    protected static function getRequest(Throwable $e): ?RequestInterface
    {
        return $e instanceof RequestException ? $e->getRequest() : null;
    }
}
