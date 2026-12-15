<?php

namespace Wexample\SymfonyApi\Api\Attribute;

use Attribute;

/**
 * How data long to compute is kept (ComputedDataService), said on the class
 * computing it (ComputedDataInterface) — a chart's points, a total over a
 * year, a breakdown of a month's calls: whatever a dashboard shows and no
 * request should compute again and again.
 *
 * `maxAge`: the seconds it is served as it was computed. `stale`: the seconds
 * after those it is still served while computed again behind the answer —
 * a reader is never kept waiting for what was already there. `defer`: when
 * there is none yet, the answer is "being computed" (202, `retryAfter`
 * seconds) at once, the data computed after it: a computation longer than a
 * caller waits never fails it. `entities`: the classes it is read from, one
 * of them written dropping it (ApiCacheDoctrineListener), whatever `maxAge`
 * says.
 */
#[Attribute(Attribute::TARGET_CLASS)]
class Computed
{
    /**
     * @param list<class-string> $entities
     */
    public function __construct(
        public readonly int $maxAge,
        public readonly int $stale = 0,
        public readonly bool $defer = false,
        public readonly array $entities = [],
        public readonly int $retryAfter = 2,
    ) {
    }
}
