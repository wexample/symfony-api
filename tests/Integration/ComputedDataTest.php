<?php

namespace Wexample\SymfonyApi\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Wexample\SymfonyApi\EventSubscriber\ComputedDataSubscriber;
use Wexample\SymfonyApi\Service\ApiCacheService;
use Wexample\SymfonyApi\Tests\Fixtures\App\ComputedData\FleetComputedData;
use Wexample\SymfonyApi\Tests\Fixtures\App\Entity\Bike;

/**
 * Computed data served by its name: "being computed" first, the data
 * computed after that answer, then served as kept — to whoever may have it.
 */
class ComputedDataTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One container throughout: the provider counts its computations.
        $this->client->disableReboot();
        self::getContainer()->get(ApiCacheService::class)->getPool()->clear();
    }

    public function testDeferredDataIsBeingComputedThenServedAsKept(): void
    {
        $this->client->request('GET', '/_api/computed-data/fleet?colour=blue');
        $response = $this->client->getResponse();

        $this->assertSame(202, $response->getStatusCode());
        $this->assertSame('2', $response->headers->get('Retry-After'));
        $this->assertTrue(json_decode((string) $response->getContent(), true)['data']['computing']);

        // Computed once the answer was given: served as kept, computed once.
        $this->client->request('GET', '/_api/computed-data/fleet?colour=blue');
        $this->client->request('GET', '/_api/computed-data/fleet?colour=blue');
        $response = $this->client->getResponse();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['colour' => 'blue', 'bikes' => 3], json_decode((string) $response->getContent(), true)['data']);
        $this->assertNotNull($response->headers->get(ComputedDataSubscriber::HEADER_COMPUTED_AT));
        $this->assertSame(1, self::getContainer()->get(FleetComputedData::class)->computed);
    }

    public function testWritingWhatItIsReadFromDropsIt(): void
    {
        $this->client->request('GET', '/_api/computed-data/fleet');
        $this->client->request('GET', '/_api/computed-data/fleet');
        $this->assertSame(200, $this->client->getResponse()->getStatusCode());

        self::getContainer()->get(ApiCacheService::class)->invalidateEntities([Bike::class]);
        $this->client->request('GET', '/_api/computed-data/fleet');

        $this->assertSame(202, $this->client->getResponse()->getStatusCode());
    }

    public function testAReaderWhoMayNotHaveItIsRefusedWhateverIsKept(): void
    {
        $this->client->request('GET', '/_api/computed-data/fleet?colour=hidden');

        $this->assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testAnUnknownNameIsNotFound(): void
    {
        $this->client->request('GET', '/_api/computed-data/nothing');

        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
    }
}
