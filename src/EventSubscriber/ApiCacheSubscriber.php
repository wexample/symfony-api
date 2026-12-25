<?php

namespace Wexample\SymfonyApi\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Wexample\SymfonyApi\Api\Attribute\ApiCache;
use Wexample\SymfonyApi\Security\AbstractApiTokenHandler;
use Wexample\SymfonyApi\Service\ApiCacheService;

/**
 * The answers of the routes marked #[ApiCache].
 *
 * Every successful read is told cacheable — `public` for an anonymous call,
 * `private` for a token's or a session user's —, with an ETag, a 304 for a
 * caller holding it. An anonymous call — no token, nobody signed in — is
 * answered from the server's cache when it holds the answer: same route,
 * same query, same language; the action is not run, what guards it —
 * #[IsGranted] — still is. What happened is on the main request,
 * `_api_cache`: `hit` or `miss`, for whatever counts the calls.
 */
class ApiCacheSubscriber implements EventSubscriberInterface
{
    final public const string REQUEST_ATTRIBUTE_CACHE = '_api_cache';

    private const string REQUEST_ATTRIBUTE_CONFIG = '_wexample_api_cache_config';

    private const string REQUEST_ATTRIBUTE_KEY = '_wexample_api_cache_key';

    private const string REQUEST_ATTRIBUTE_KEPT = '_wexample_api_cache_kept';

    public function __construct(
        private readonly ApiCacheService $cache,
        private readonly RequestStack $requestStack,
        // The storage that does not count a read as a use of the session:
        // asking who calls must not make an anonymous answer private.
        #[Autowire(service: 'security.untracked_token_storage')]
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onController', -16],
            // After the action's attributes were heard with its own
            // arguments, #[IsGranted] (20) among them.
            KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', -16],
            // After the answer is built, before the headers of the rate limit.
            KernelEvents::RESPONSE => ['onResponse', 8],
        ];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $config = $event->getAttributes(ApiCache::class)[0] ?? null;

        if (! $config instanceof ApiCache || ! in_array($request->getMethod(), [Request::METHOD_GET, Request::METHOD_HEAD], true)) {
            return;
        }

        $request->attributes->set(self::REQUEST_ATTRIBUTE_CONFIG, $config);

        if (! $this->isServerCached($request, $config)) {
            return;
        }

        $key = self::key($request);
        $request->attributes->set(self::REQUEST_ATTRIBUTE_KEY, $key);
        $item = $this->cache->getPool()->getItem($key);

        if (! $item->isHit()) {
            $this->mark('miss');

            return;
        }

        $request->attributes->set(self::REQUEST_ATTRIBUTE_KEPT, [$event->getController(), $item->get()]);
    }

    /**
     * The kept answer in place of the action, once the caller was let
     * through to it: swapped any earlier, the attributes of the action would
     * be read on what replaces it, and #[IsGranted] would not vote.
     */
    public function onControllerArguments(ControllerArgumentsEvent $event): void
    {
        [$action, $kept] = $event->getRequest()->attributes->get(self::REQUEST_ATTRIBUTE_KEPT, [null, null]);

        // Something else was put in the action's place since: it stays there.
        if (null === $kept || $action !== $event->getController()) {
            return;
        }

        $this->mark('hit');
        $event->setController(static fn (): Response => new Response($kept['content'], Response::HTTP_OK, ['Content-Type' => $kept['type']]));
        $event->setArguments([]);
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        $config = $request->attributes->get(self::REQUEST_ATTRIBUTE_CONFIG);

        if (! $config instanceof ApiCache || Response::HTTP_OK !== $response->getStatusCode()) {
            return;
        }

        $key = $request->attributes->get(self::REQUEST_ATTRIBUTE_KEY);

        if (null !== $key && 'miss' === $this->requestStack->getMainRequest()?->attributes->get(self::REQUEST_ATTRIBUTE_CACHE)) {
            $item = $this->cache->getPool()->getItem($key);
            $item->set(['content' => $response->getContent(), 'type' => $response->headers->get('Content-Type')]);
            $item->expiresAfter($config->maxAge);
            $item->tag(array_map(ApiCacheService::getEntityTag(...), $config->entities));
            $this->cache->getPool()->save($item);
        }

        $anonymous = $this->isAnonymous($request);
        $response->setCache([
            'max_age' => $config->maxAge,
            'public' => $anonymous,
            'private' => ! $anonymous,
            'etag' => hash('xxh128', (string) $response->getContent()),
        ]);
        $response->setVary(['Accept-Language', 'Authorization'], false);
        $response->isNotModified($request);
    }

    private function isServerCached(Request $request, ApiCache $config): bool
    {
        return $config->server && $this->isAnonymous($request);
    }

    /**
     * Whether the answer can be nobody's own: no token of the api, no
     * `Authorization`, and nobody a firewall signed in — a session's user
     * carries neither of the first two, and is no less someone.
     */
    private function isAnonymous(Request $request): bool
    {
        return ! $request->attributes->has(AbstractApiTokenHandler::REQUEST_ATTRIBUTE_TOKEN)
            && ! $request->headers->has('Authorization')
            && null === $this->tokenStorage->getToken();
    }

    /**
     * Said on the main request: a tool's call is a sub-request of the MCP one.
     */
    private function mark(string $outcome): void
    {
        $this->requestStack->getMainRequest()?->attributes->set(self::REQUEST_ATTRIBUTE_CACHE, $outcome);
    }

    private static function key(Request $request): string
    {
        $query = $request->query->all();
        self::sortRecursive($query);

        return 'api_answer.' . hash('xxh128', implode("\0", [
            $request->attributes->get('_route'),
            json_encode($request->attributes->get('_route_params')),
            json_encode($query),
            $request->getLocale(),
        ]));
    }

    private static function sortRecursive(array &$values): void
    {
        ksort($values);

        foreach ($values as &$value) {
            if (is_array($value)) {
                self::sortRecursive($value);
            }
        }
    }
}
