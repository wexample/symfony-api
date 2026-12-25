<?php

namespace Wexample\SymfonyApi\Tests\Fixtures\App\Controller;

use Wexample\SymfonyApi\Api\Attribute\ApiAccess;
use Wexample\SymfonyApi\Api\Attribute\ApiCache;
use Wexample\SymfonyApi\Api\Class\ApiResponse;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;

/**
 * Not routed: the cache test hands it to the kernel as a route would, for a
 * read anyone may make and whose answer is kept. It counts the times it runs.
 */
#[ApiAccess(ApiAccess::PUBLIC)]
class CatalogApiController extends AbstractApiController
{
    public int $computed = 0;

    #[ApiCache(maxAge: 60)]
    public function list(): ApiResponse
    {
        return self::apiResponseSuccess(data: ['computed' => ++$this->computed]);
    }
}
