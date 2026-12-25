<?php

namespace Wexample\SymfonyApi\Service;

use Psr\Log\LoggerInterface;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Throwable;
use Wexample\SymfonyApi\Api\Attribute\Computed;
use Wexample\SymfonyApi\Exception\DataComputingException;
use Wexample\SymfonyApi\Interface\ComputedDataInterface;

/**
 * Data long to compute, kept as its class says (#[Computed]) in the api's
 * cache — tagged with the entities it is read from, dropped when one of
 * them is written (ApiCacheDoctrineListener).
 *
 * Kept: served as it is while fresh; past `maxAge`, still served for `stale`
 * seconds while computed again behind the answer. Not kept yet: computed
 * now, or — `defer` — after the answer, the caller told "being computed"
 * (DataComputingException, a 202). While it is being computed, by this
 * request or another, a second caller is told so rather than computing it
 * too: a dashboard opened twice computes its figures once.
 *
 * The reader's right to it is checked on every request, before anything kept
 * is handed over (ComputedDataInterface::denyUnlessGranted).
 */
class ComputedDataService
{
    /** The computations a request leaves for after its answer (ComputedDataSubscriber). */
    final public const string REQUEST_ATTRIBUTE_PENDING = '_wexample_computed_pending';

    /** When the oldest data the answer holds was computed: told as `X-Computed-At`. */
    final public const string REQUEST_ATTRIBUTE_COMPUTED_AT = '_wexample_computed_at';

    final public const string TAG = 'api_computed';

    private const string KEY_PREFIX = 'api_computed.';

    private const string SUFFIX_COMPUTING = '.computing';

    private const string SUFFIX_FAILED = '.failed';

    /** A computation that never came back — its process killed — leaves its mark this long at most. */
    private const int COMPUTING_MAX_SECONDS = 600;

    /** A computation left for after the answer that failed: the next callers compute it themselves, its failure theirs to see. */
    private const int FAILED_SECONDS = 60;

    public function __construct(
        private readonly ApiCacheService $cache,
        private readonly LoggerInterface $logger,
        private readonly ?RequestStack $requestStack = null,
    ) {
    }

    /**
     * The data of the request: its parameters read, the reader's right to
     * them checked, then kept or computed as its class says.
     *
     * @throws DataComputingException when it is being computed
     */
    public function provide(ComputedDataInterface $data, Request $request): mixed
    {
        $parameters = $data->getParameters($request);
        $data->denyUnlessGranted($parameters);
        $compute = static fn (): mixed => $data->compute($parameters);
        $policy = self::getPolicy($data::class);

        return null === $policy
            ? $compute()
            : $this->get(self::getKey($data::class, $parameters), $policy, $compute, $request);
    }

    /**
     * Data kept under `$key`, computed by `$compute` when it is not — for a
     * caller keeping its own key, the right to it already checked.
     *
     * @throws DataComputingException when it is being computed
     */
    public function get(string $key, Computed $policy, callable $compute, Request $request): mixed
    {
        $pool = $this->cache->getPool();
        $item = $pool->getItem($key);

        if ($item->isHit()) {
            ['value' => $value, 'at' => $at] = $item->get();
            self::tellComputedAt($request, $at);

            // Old: served all the same, computed again behind the answer.
            if (time() - $at >= $policy->maxAge && ! $this->isComputing($key)) {
                $this->defer($key, $policy, $compute, $request);
            }

            return $value;
        }

        if ($this->isComputing($key)) {
            throw new DataComputingException($policy->retryAfter);
        }

        if ($policy->defer && ! $pool->hasItem($key . self::SUFFIX_FAILED)) {
            $this->defer($key, $policy, $compute, $request);

            throw new DataComputingException($policy->retryAfter);
        }

        return $this->computeAndKeep($key, $policy, $compute, $request);
    }

    /**
     * What the request left for after its answer, computed and kept; a
     * failure logged, and marked so that the next callers compute it
     * themselves and see it.
     */
    public function runPending(Request $request): void
    {
        $pending = $request->attributes->get(self::REQUEST_ATTRIBUTE_PENDING, []);
        $request->attributes->remove(self::REQUEST_ATTRIBUTE_PENDING);

        foreach ($pending as $key => [$policy, $compute]) {
            try {
                $this->computeAndKeep($key, $policy, $compute, $request);
            } catch (Throwable $exception) {
                $this->logger->error('Computed data failed after the answer: {message}', [
                    'message' => $exception->getMessage(),
                    'key' => $key,
                    'exception' => $exception,
                ]);
                $failed = $this->cache->getPool()->getItem($key . self::SUFFIX_FAILED);
                $this->cache->getPool()->save($failed->set(true)->expiresAfter(self::FAILED_SECONDS));
            }
        }
    }

    /**
     * How a class says its data is kept, none when it does not.
     */
    public static function getPolicy(string $class): ?Computed
    {
        $attributes = (new ReflectionClass($class))->getAttributes(Computed::class);

        return [] === $attributes ? null : $attributes[0]->newInstance();
    }

    /**
     * The key of a class's data for these parameters: the same for every
     * reader asking the same, whatever order the parameters came in.
     */
    public static function getKey(string $class, array $parameters): string
    {
        self::sortRecursive($parameters);

        return self::KEY_PREFIX . sha1($class . '|' . json_encode($parameters, JSON_THROW_ON_ERROR));
    }

    private function defer(string $key, Computed $policy, callable $compute, Request $request): void
    {
        $this->markComputing($key);
        // Left on the main request, the one whose end runs them: asked from
        // a sub-request — a tool's call —, they wait there for it.
        $holder = $this->requestStack?->getMainRequest() ?? $request;
        $pending = $holder->attributes->get(self::REQUEST_ATTRIBUTE_PENDING, []);
        $pending[$key] = [$policy, $compute];
        $holder->attributes->set(self::REQUEST_ATTRIBUTE_PENDING, $pending);
    }

    private function computeAndKeep(string $key, Computed $policy, callable $compute, Request $request): mixed
    {
        $pool = $this->cache->getPool();
        $this->markComputing($key);

        try {
            $value = $compute();
        } finally {
            $pool->deleteItem($key . self::SUFFIX_COMPUTING);
        }

        $at = time();
        $item = $pool->getItem($key)
            ->set(['value' => $value, 'at' => $at])
            ->expiresAfter($policy->maxAge + $policy->stale);
        $item->tag([self::TAG, ...array_map(ApiCacheService::getEntityTag(...), $policy->entities)]);
        $pool->save($item);
        $pool->deleteItem($key . self::SUFFIX_FAILED);
        self::tellComputedAt($request, $at);

        return $value;
    }

    private function isComputing(string $key): bool
    {
        return $this->cache->getPool()->hasItem($key . self::SUFFIX_COMPUTING);
    }

    private function markComputing(string $key): void
    {
        $pool = $this->cache->getPool();
        $pool->save($pool->getItem($key . self::SUFFIX_COMPUTING)->set(true)->expiresAfter(self::COMPUTING_MAX_SECONDS));
    }

    private static function tellComputedAt(Request $request, int $at): void
    {
        $told = $request->attributes->get(self::REQUEST_ATTRIBUTE_COMPUTED_AT);
        $request->attributes->set(self::REQUEST_ATTRIBUTE_COMPUTED_AT, null === $told ? $at : min($told, $at));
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
