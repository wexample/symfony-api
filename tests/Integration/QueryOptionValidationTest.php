<?php

namespace Wexample\SymfonyApi\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\EveryQueryOption;
use Wexample\SymfonyApi\Service\ApiCacheService;
use Wexample\SymfonyApi\Tests\Traits\MachineTokenTestTrait;

/**
 * A query option sent as something its route does not read is the caller's
 * mistake, whatever shape it comes in: a 400, never the server failing on it.
 */
class QueryOptionValidationTest extends WebTestCase
{
    use MachineTokenTestTrait;

    private const string ACCOUNT_PATH = '/_api/app/account';

    protected function setUp(): void
    {
        $this->setUpMachineTokenApp();
        $this->client->loginUser(new InMemoryUser('jane', 'secret', ['ROLE_USER']), 'main');
    }

    public function testAnOptionReadAsOneValueIsRefusedAsAList(): void
    {
        foreach (['date[]=2026-10-05', 'search[]=dupont', 'year[]=2025'] as $query) {
            $this->client->request('GET', self::ACCOUNT_PATH . '?' . $query);

            $this->assertSame(400, $this->getStatusCode(), $query);
        }

        $this->client->request('GET', self::ACCOUNT_PATH . '?date=2026-10-05&search=dupont');
        $this->assertSame(200, $this->getStatusCode());
    }

    public function testAYearNoCalendarHoldsIsRefused(): void
    {
        foreach (['20255', '-1', '0'] as $year) {
            $this->client->request('GET', self::ACCOUNT_PATH . '?year=' . $year);

            $this->assertSame(400, $this->getStatusCode(), $year);
        }

        $this->client->request('GET', self::ACCOUNT_PATH . '?year=2025');
        $this->assertSame(200, $this->getStatusCode());
    }

    public function testAParameterNamedAsTheMarkerOfEveryOptionIsOneMore(): void
    {
        // Kept from another test, the data would be answered at once.
        self::getContainer()->get(ApiCacheService::class)->getPool()->clear();

        $this->client->request('GET', '/_api/computed-data/fleet?' . EveryQueryOption::KEY . '=1');

        // As any first call for it: being computed.
        $this->assertSame(202, $this->getStatusCode());
    }
}
