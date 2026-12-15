<?php

namespace Wexample\SymfonyApi\Exception;

use RuntimeException;

/**
 * The data asked is being computed: no answer yet, one in `retryAfter`
 * seconds. Answered "202 Accepted" with a `Retry-After`
 * (ComputedDataSubscriber), which the api's client waits for and asks again
 * (js-api). Computed elsewhere — another service writing it —, `watch` is
 * where its end is told as it comes (an event stream: a Mercure hub's
 * address, its topic and token in it): the client asks again as soon as it
 * hears, the `Retry-After` the most it waits.
 */
class DataComputingException extends RuntimeException
{
    public function __construct(
        public readonly int $retryAfter,
        public readonly ?string $watch = null,
    ) {
        parent::__construct('Being computed.');
    }
}
