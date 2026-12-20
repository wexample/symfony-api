<?php

namespace Wexample\SymfonyApi\Service;

use DateInterval;
use DateTimeImmutable;
use Wexample\SymfonyRetention\Interface\RetentionPolicyInterface;

/**
 * The keys of the batch items received as a policy of symfony-retention, when
 * the application has it and receives batches: remembered as long as
 * `batch.retention` says, unless the application says otherwise under
 * `wexample_symfony_retention.policies`. A replay arriving later is stored
 * again: the retention has to outlast the longest offline period.
 */
class BatchKeyRetentionPolicy implements RetentionPolicyInterface
{
    public const string KEY = 'api_batch_keys';

    public function __construct(
        private readonly BatchReceiverService $batchReceiverService,
    ) {
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getLabel(): string
    {
        return 'Keys of the batch items received';
    }

    public function getRetention(): DateInterval
    {
        return $this->batchReceiverService->getRetention();
    }

    public function apply(DateTimeImmutable $before): int
    {
        return $this->batchReceiverService->purgeRecordsBefore($before);
    }
}
