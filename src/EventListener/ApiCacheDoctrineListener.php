<?php

namespace Wexample\SymfonyApi\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;
use WeakMap;
use Wexample\SymfonyApi\DependencyInjection\Compiler\ApiCacheEntitiesCompilerPass;
use Wexample\SymfonyApi\Service\ApiCacheService;

/**
 * Drops the api's answers kept from an entity as soon as one is written:
 * the classes inserted, updated or deleted by a flush, and their parents —
 * an answer may name the parent —, among those some #[ApiCache] route is
 * read from. Done as the flush starts — one that fails afterwards has only
 * cost answers to compute again —, and once more when it has written: an
 * answer another request computed in between was read from the rows as
 * they were.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
class ApiCacheDoctrineListener implements ResetInterface
{
    /**
     * The classes each flush is writing, by its unit of work, until it has.
     *
     * @var WeakMap<UnitOfWork, list<class-string>>
     */
    private WeakMap $written;

    /**
     * @param list<class-string> $cachedEntities
     */
    public function __construct(
        private readonly ApiCacheService $cache,
        #[Autowire(param: ApiCacheEntitiesCompilerPass::PARAMETER)]
        private readonly array $cachedEntities,
    ) {
        $this->written = new WeakMap();
    }

    /**
     * What a flush that never ended had noted is no next request's.
     */
    public function reset(): void
    {
        $this->written = new WeakMap();
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ([] === $this->cachedEntities) {
            return;
        }

        $unitOfWork = $args->getObjectManager()->getUnitOfWork();
        $classes = [];

        foreach ([
            ...$unitOfWork->getScheduledEntityInsertions(),
            ...$unitOfWork->getScheduledEntityUpdates(),
            ...$unitOfWork->getScheduledEntityDeletions(),
        ] as $entity) {
            for ($class = $entity::class; false !== $class; $class = get_parent_class($class)) {
                $classes[$class] = true;
            }
        }

        $written = array_values(array_intersect(array_keys($classes), $this->cachedEntities));
        // Added to what an earlier flush noted and has not dropped yet: one
        // may start from a postFlush listener of another.
        $this->written[$unitOfWork] = [...($this->written[$unitOfWork] ?? []), ...$written];
        $this->cache->invalidateEntities($written);
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();
        $this->cache->invalidateEntities($this->written[$unitOfWork] ?? []);
        unset($this->written[$unitOfWork]);
    }
}
