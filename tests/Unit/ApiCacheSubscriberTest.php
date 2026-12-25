<?php

namespace Wexample\SymfonyApi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\EventListener\IsGrantedAttributeListener;
use Wexample\SymfonyApi\Api\Attribute\ApiCache;
use Wexample\SymfonyApi\EventSubscriber\ApiCacheSubscriber;
use Wexample\SymfonyApi\Service\ApiCacheService;

class ApiCacheSubscriberTest extends TestCase
{
    private ApiCacheService $cache;

    private EventDispatcher $dispatcher;

    private RequestStack $requestStack;

    private TokenStorage $tokenStorage;

    private int $computed = 0;

    /**
     * What the voters answer the next calls of a route asking them, in turn;
     * granted once none is left.
     *
     * @var list<bool>
     */
    private array $votes = [];

    protected function setUp(): void
    {
        $this->cache = new ApiCacheService(new TagAwareAdapter(new ArrayAdapter()));
        $this->requestStack = new RequestStack();
        $this->tokenStorage = new TokenStorage();

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(fn (): bool => array_shift($this->votes) ?? true);

        // What a kernel has around an action, each at its own priority.
        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->addSubscriber(new ApiCacheSubscriber($this->cache, $this->requestStack, $this->tokenStorage));
        $this->dispatcher->addSubscriber(new IsGrantedAttributeListener($authorizationChecker));
    }

    public function testAnAnonymousCallIsAnsweredFromTheServerOnceKept(): void
    {
        [$first, $firstRequest] = $this->call();
        [$second, $secondRequest] = $this->call();

        $this->assertSame(1, $this->computed);
        $this->assertSame('miss', $firstRequest->attributes->get(ApiCacheSubscriber::REQUEST_ATTRIBUTE_CACHE));
        $this->assertSame('hit', $secondRequest->attributes->get(ApiCacheSubscriber::REQUEST_ATTRIBUTE_CACHE));
        $this->assertSame($first->getContent(), $second->getContent());
        $this->assertStringContainsString('public', (string) $second->headers->get('Cache-Control'));
        $this->assertNotNull($second->getEtag());
    }

    public function testWritingAnEntityDropsTheAnswersReadFromIt(): void
    {
        $this->call();
        $this->cache->invalidateEntities([stdClass::class]);
        $this->call();

        $this->assertSame(2, $this->computed);
    }

    public function testATokensCallIsNeverKeptOnTheServer(): void
    {
        [$response] = $this->call(token: true);
        $this->call(token: true);

        $this->assertSame(2, $this->computed);
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function testASignedInCallerIsAnsweredForThemselvesAndNothingOfItIsKept(): void
    {
        // Kept for the callers nobody is signed in as.
        $this->call();
        // A session's user carries no token: no `Authorization`, a cookie.
        [$ada] = $this->call(user: 'ada');
        [$bob] = $this->call(user: 'bob');
        [, $anonymous] = $this->call();

        $this->assertSame(3, $this->computed);
        $this->assertNotSame($ada->getContent(), $bob->getContent());
        $this->assertStringContainsString('private', (string) $ada->headers->get('Cache-Control'));
        $this->assertSame('hit', $anonymous->attributes->get(ApiCacheSubscriber::REQUEST_ATTRIBUTE_CACHE));
    }

    public function testAKeptAnswerIsOnlyGivenToACallerTheRouteAdmits(): void
    {
        // Granted to the first caller, whose answer is kept; refused to the next.
        $this->votes = [true, false];
        [$first] = $this->call('shelf', ['top']);
        $this->assertSame('{"shelf":"top"}', $first->getContent());

        $this->expectException(AccessDeniedException::class);
        $this->call('shelf', ['top']);
    }

    public function testACallerHoldingTheAnswerIsToldItIsUnchanged(): void
    {
        [$response] = $this->call();
        [$again] = $this->call(etag: $response->getEtag());

        $this->assertSame(Response::HTTP_NOT_MODIFIED, $again->getStatusCode());
    }

    /**
     * The controller under test: counts the times it is run.
     */
    #[ApiCache(maxAge: 60, entities: [stdClass::class])]
    public function things(): Response
    {
        ++$this->computed;

        return new Response('{"things":' . $this->computed . '}', Response::HTTP_OK, ['Content-Type' => 'application/json']);
    }

    /**
     * A kept answer too, of a route that asks who may read what it is given.
     */
    #[ApiCache(maxAge: 60)]
    #[IsGranted('READ', subject: 'shelf')]
    public function shelf(string $shelf): Response
    {
        return new Response('{"shelf":"' . $shelf . '"}', Response::HTTP_OK, ['Content-Type' => 'application/json']);
    }

    /**
     * A call as the kernel runs it: the action found, its arguments, the answer.
     *
     * @return array{0: Response, 1: Request}
     */
    private function call(string $action = 'things', array $arguments = [], bool $token = false, ?string $etag = null, ?string $user = null): array
    {
        $request = Request::create('/api/' . $action, server: array_filter([
            'HTTP_AUTHORIZATION' => $token ? 'Bearer secret' : null,
            'HTTP_IF_NONE_MATCH' => $etag,
        ]));
        $request->attributes->set('_route', 'api_' . $action);
        $request->attributes->set('_route_params', []);
        $this->requestStack->push($request);
        $this->tokenStorage->setToken(null === $user ? null : new UsernamePasswordToken(new InMemoryUser($user, null), 'main'));

        $kernel = $this->createStub(HttpKernelInterface::class);
        $found = new ControllerEvent($kernel, [$this, $action], $request, HttpKernelInterface::MAIN_REQUEST);
        $this->dispatcher->dispatch($found, KernelEvents::CONTROLLER);
        $resolved = new ControllerArgumentsEvent($kernel, $found, $arguments, $request, HttpKernelInterface::MAIN_REQUEST);
        $this->dispatcher->dispatch($resolved, KernelEvents::CONTROLLER_ARGUMENTS);

        $response = ($resolved->getController())(...$resolved->getArguments());
        $this->dispatcher->dispatch(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $response), KernelEvents::RESPONSE);
        $this->requestStack->pop();

        return [$response, $request];
    }
}
