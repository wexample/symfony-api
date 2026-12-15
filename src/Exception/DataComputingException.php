<?php

namespace Wexample\SymfonyApi\Exception;

use RuntimeException;

/**
 * The data asked is being computed: no answer yet, one in `retryAfter`
 * seconds. Answered "202 Accepted" with a `Retry-After`
 * (ComputedDataSubscriber), which the api's client waits for and asks again
 * (js-api).
 */
class DataComputingException extends RuntimeException
{
    public function __construct(
        public readonly int $retryAfter,
    ) {
        parent::__construct('Being computed.');
    }
}
