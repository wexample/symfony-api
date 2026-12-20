<?php

namespace Wexample\SymfonyApi\Tests\Integration;

use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Wexample\SymfonyApi\Helper\IdempotencyHelper;
use Wexample\SymfonyApi\Service\BatchKeyRetentionPolicy;
use Wexample\SymfonyApi\Tests\Fixtures\App\RetentionAppKernel;
use Wexample\SymfonyRetention\Service\RetentionRunner;

/**
 * With symfony-retention in the application, the keys of the batch items
 * expire in its pass, as long after as `batch.retention` says.
 */
class BatchKeyRetentionTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return RetentionAppKernel::class;
    }

    public function testTheKeysExpireInThePassOfEveryRetention(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        foreach (['old' => '-31 days', 'recent' => '-29 days'] as $key => $age) {
            $entityManager->getConnection()->insert('idempotency_record', [
                'id' => Uuid::v7(),
                'scope' => 'Device:fixture',
                'idempotency_key' => $key,
                'payload_hash' => IdempotencyHelper::hashPayload(['value' => 1]),
                'date_created' => new DateTime($age),
            ], ['id' => 'uuid', 'date_created' => 'datetime']);
        }

        $result = self::getContainer()->get(RetentionRunner::class)->apply(BatchKeyRetentionPolicy::KEY);

        $this->assertSame(1, $result->expired);
        $this->assertSame(30, $result->retention->d);
        $this->assertSame(['recent'], $entityManager->getConnection()->fetchFirstColumn('SELECT idempotency_key FROM idempotency_record'));
    }
}
