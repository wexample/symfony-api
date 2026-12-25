<?php

namespace Wexample\SymfonyApi\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Wexample\SymfonyApi\EventSubscriber\ApiCacheSubscriber;
use Wexample\SymfonyApi\Service\ApiCacheService;
use Wexample\SymfonyApi\Tests\Fixtures\App\Controller\CatalogApiController;
use Wexample\SymfonyApi\Tests\Traits\UserTokenTestTrait;

/**
 * A kept answer on the pages' firewall, where a caller is a session's user
 * and carries no token.
 */
class ApiCacheTest extends WebTestCase
{
    use UserTokenTestTrait;

    private const string ACCOUNT_PATH = '/_api/app/account-kept';

    protected function setUp(): void
    {
        $this->setUpMachineTokenApp();
        // The answers are kept in a pool that outlives the test.
        self::getContainer()->get(ApiCacheService::class)->getPool()->clear();
    }

    public function testAnAnswerComputedForOneAccountIsNotGivenToAnother(): void
    {
        $this->client->loginUser(new InMemoryUser('jane', 'secret', ['ROLE_USER']), 'main');
        $this->assertSame('jane', $this->requestAccount()['data']['identifier']);

        $this->client->loginUser($this->createPerson('ada@example.com'), 'main');
        $this->assertSame('ada@example.com', $this->requestAccount()['data']['identifier']);
    }

    public function testAnAnonymousCallIsKeptOnTheServerAndStillToldPublic(): void
    {
        [$first] = $this->handleCatalog();
        [$second, $request] = $this->handleCatalog();

        $this->assertSame(1, self::getContainer()->get(CatalogApiController::class)->computed);
        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertSame('hit', $request->attributes->get(ApiCacheSubscriber::REQUEST_ATTRIBUTE_CACHE));
        // Asking who calls leaves the session unused: used, the kernel would
        // have turned the answer private and stale at once.
        $this->assertTrue($second->headers->hasCacheControlDirective('public'));
        $this->assertSame('60', $second->headers->getCacheControlDirective('max-age'));

        // A visitor holding a session nobody is signed in on is as anonymous.
        $session = self::getContainer()->get('session.factory')->createSession();
        [$third, $request] = $this->handleCatalog([$session->getName() => 'visitor']);

        $this->assertSame('hit', $request->attributes->get(ApiCacheSubscriber::REQUEST_ATTRIBUTE_CACHE));
        $this->assertTrue($third->headers->hasCacheControlDirective('public'));
    }

    public function testASignedInCallOfAReadAnyoneMayMakeIsComputedForItAndToldPrivate(): void
    {
        $this->handleCatalog();
        // Nothing on this route asks who calls: the firewall has not read
        // the session when the kept answers are looked up.
        $this->client->loginUser(new InMemoryUser('jane', 'secret', ['ROLE_USER']), 'main');
        [$response, $request] = $this->handleCatalog($this->client->getCookieJar()->allValues('http://localhost'));

        $this->assertSame(2, self::getContainer()->get(CatalogApiController::class)->computed);
        $this->assertNull($request->attributes->get(ApiCacheSubscriber::REQUEST_ATTRIBUTE_CACHE));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
    }

    /**
     * The catalog as a route of the pages' firewall would call it.
     *
     * @param array<string, string> $cookies
     * @return array{0: Response, 1: Request}
     */
    private function handleCatalog(array $cookies = []): array
    {
        $request = Request::create('/_api/catalog', cookies: $cookies);
        $request->attributes->set('_controller', CatalogApiController::class . '::list');
        $request->attributes->set('_route', 'api_catalog_list');

        return [self::$kernel->handle($request), $request];
    }

    private function requestAccount(): ?array
    {
        $this->client->request('GET', self::ACCOUNT_PATH);
        $this->assertResponseIsSuccessful();

        return json_decode($this->client->getResponse()->getContent(), true);
    }
}
