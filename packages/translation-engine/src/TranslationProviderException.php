<?php

namespace Itqan\TranslationEngine;

use Itqan\ApiGateway\ApiCallException;
use RuntimeException;

/**
 * A translator call that did not give usable text.
 *
 * - deferred: the translator was not called (switched off, paused after
 *   repeated failures, budget used up, not set up). The work waits and is
 *   tried later; it is not counted as a failure.
 * - otherwise the call was made (with its automatic retries) and failed. The
 *   work is marked failed and shown on the notice board for a manual retry.
 */
class TranslationProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $temporary = false,
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?string $category = null,
        public readonly bool $deferred = false,
        public readonly ?string $correlationId = null,
    ) {
        parent::__construct($message);
    }

    public static function fromApi(ApiCallException $e): self
    {
        // A long "try again after" from the provider: keep the work and try later.
        $deferred = $e->deferred || ($e->category === ApiCallException::RATE_LIMITED && $e->retryAfterSeconds !== null);

        return new self($e->getMessage(), $e->temporary, $e->retryAfterSeconds, $e->category, $deferred, $e->correlationId);
    }
}
