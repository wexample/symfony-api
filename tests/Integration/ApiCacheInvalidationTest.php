<?php

namespace Wexample\SymfonyApi\Tests\Integration;

use Doctrine\ORM\Events;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Wexample\SymfonyApi\Service\ApiCacheService;
use Wexample\SymfonyApi\Tests\Fixtures\App\Entity\Bike;
use Wexample\SymfonyApi\Tests\Traits\MachineTokenTestTrait;

/**
 * What is kept from an entity is dropped when one is written: once it is
 * written, not only as the flush starts.
 */
class ApiCacheInvalidationTest extends WebTestCase
{
    use MachineTokenTestTrait;

    private const string KEY = 'fleet_answer';

    public function testAnAnswerKeptWhileAFlushIsWritingIsDroppedOnceItHasWritten(): void
    {
        $this->setUpMachineTokenApp();
        $cache = self::getContainer()->get(ApiCacheService::class);
        $cache->getPool()->clear();

        // Another request reading while this flush writes: the new row is in
        // its transaction, not committed, and the answer it keeps is the old one.
        $this->entityManager->getEventManager()->addEventListener(Events::postPersist, new class ($cache, self::KEY) {
            public function __construct(
                private readonly ApiCacheService $cache,
                private readonly string $key,
            ) {
            }

            public function postPersist(): void
            {
                $item = $this->cache->getPool()->getItem($this->key)->set('two bikes');
                $item->tag(ApiCacheService::getEntityTag(Bike::class));
                $this->cache->getPool()->save($item);
            }
        });

        $bike = new Bike();
        $bike->name = 'Third';
        $this->entityManager->persist($bike);
        $this->entityManager->flush();

        $this->assertFalse($cache->getPool()->getItem(self::KEY)->isHit());
    }
}
