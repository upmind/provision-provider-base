<?php

declare(strict_types=1);

namespace Upmind\ProvisionBase\Result;

/**
 * The system codes of error results.
 *
 * A code tells the client what to do with a failed provision function. Each
 * code has its own fields in the result error. Each field is always present
 * and can be null.
 */
enum ErrorCode: string
{
    /**
     * The provider API rejected the request because of a rate limit. Retry at
     * or after `retry_after`.
     *
     * Fields: `retry_after` (ISO-8601 UTC time or null), `host` (string or null)
     */
    case RateLimited = 'rate_limited';

    /**
     * The connection to the provider API failed: DNS, connect, timeout, SSL or
     * network. Retry with backoff.
     *
     * Fields: `reason` (a ConnectionErrorClassifier REASON_* value), `host` (string or null)
     */
    case ConnectionError = 'connection_error';

    /**
     * The provider API is unavailable, e.g. for maintenance. Retry later, at or
     * after `retry_after` if it is set.
     *
     * Fields: `retry_after` (ISO-8601 UTC time or null), `host` (string or null)
     */
    case ProviderUnavailable = 'provider_unavailable';

    /**
     * The provider API rejected the credentials. Fix the provider configuration.
     *
     * Fields: `host` (string or null)
     */
    case AuthenticationFailed = 'authentication_failed';

    /**
     * The function parameters failed validation. Fix the input.
     *
     * Fields: `validation_errors` and `error_codes`, keyed by field
     */
    case InvalidParameters = 'invalid_parameters';

    /**
     * The provider returned data which failed validation.
     */
    case InvalidProviderOutput = 'invalid_provider_output';

    /**
     * An unhandled exception or error occurred in provider code.
     */
    case ProviderInternalError = 'provider_internal_error';

    /**
     * An unexpected error occurred in the provision library or application, not
     * in provider code.
     */
    case InternalError = 'internal_error';

    /**
     * Any other error which provider code handled. This is the default code.
     */
    case ProviderError = 'provider_error';
}
