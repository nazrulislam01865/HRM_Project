<?php

namespace Itqan\ApiGateway;

use RuntimeException;

/**
 * An outside API call that did not give a usable answer.
 *
 * - temporary: worth trying again (time-out, network, rate limit, server error).
 * - deferred: the call was not made at all (switched off, circuit breaker,
 *   budget reached, not set up). The work is kept and tried later; it does
 *   not count as a failed try.
 * Everything else is permanent: wrong key, bad request, unusable answer.
 */
class ApiCallException extends RuntimeException
{
    public const NETWORK = 'network';

    public const TIMEOUT = 'timeout';

    public const RATE_LIMITED = 'rate_limited';

    public const SERVER_ERROR = 'server_error';

    public const AUTH = 'auth';

    public const PERMISSION = 'permission';

    public const QUOTA = 'quota';

    public const BAD_REQUEST = 'bad_request';

    public const NOT_FOUND = 'not_found';

    public const INVALID_RESPONSE = 'invalid_response';

    public const DEADLINE = 'deadline';

    public const PAUSED = 'paused';

    public const CIRCUIT_OPEN = 'circuit_open';

    public const BUDGET = 'budget';

    public const NOT_CONFIGURED = 'not_configured';

    public const INSECURE = 'insecure';

    /** Plain words for the admin notice board. */
    public const LABELS = [
        self::NETWORK => 'Could not reach the service',
        self::TIMEOUT => 'No answer in time',
        self::RATE_LIMITED => 'Too many requests (rate limit)',
        self::SERVER_ERROR => 'The service had an error',
        self::AUTH => 'API key not accepted',
        self::PERMISSION => 'Key not allowed to use this',
        self::QUOTA => 'No credit or quota left',
        self::BAD_REQUEST => 'Request refused',
        self::NOT_FOUND => 'Model or address not found',
        self::INVALID_RESPONSE => 'Unusable answer',
        self::DEADLINE => 'Took too long overall',
        self::PAUSED => 'Switched off by an admin',
        self::CIRCUIT_OPEN => 'Paused after repeated failures',
        self::BUDGET => 'Monthly budget reached',
        self::NOT_CONFIGURED => 'Not set up',
        self::INSECURE => 'Unsafe address refused',
        'unexpected' => 'Unexpected error',
        'rejected' => 'Translation failed the checks',
    ];

    /** Problems an admin must fix: the owner is told at once. */
    public const CRITICAL = [self::AUTH, self::PERMISSION, self::QUOTA, self::BUDGET, self::CIRCUIT_OPEN, self::NOT_CONFIGURED, self::INSECURE, self::NOT_FOUND];

    public function __construct(
        string $message,
        public readonly string $category,
        public readonly bool $temporary = false,
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?int $httpStatus = null,
        public readonly bool $deferred = false,
        public readonly ?string $correlationId = null,
        public readonly int $attempts = 0,
    ) {
        parent::__construct($message);
    }

    public static function label(?string $category): string
    {
        return self::LABELS[$category] ?? ucfirst(str_replace('_', ' ', (string) $category));
    }

    public function critical(): bool
    {
        return in_array($this->category, self::CRITICAL, true);
    }

    public function withCall(string $correlationId, int $attempts): self
    {
        return new self($this->getMessage(), $this->category, $this->temporary, $this->retryAfterSeconds, $this->httpStatus, $this->deferred, $correlationId, $attempts);
    }
}
