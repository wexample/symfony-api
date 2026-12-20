<?php

namespace Wexample\SymfonyApi\Tests\Fixtures\App;

use Wexample\SymfonyRetention\WexampleSymfonyRetentionBundle;

/**
 * The fixture app with symfony-retention installed: the keys of the batch
 * items it receives are one of its policies.
 */
class RetentionAppKernel extends AppKernel
{
    protected function getExtraBundles(): iterable
    {
        yield from parent::getExtraBundles();
        yield new WexampleSymfonyRetentionBundle();
    }
}
