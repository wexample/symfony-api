<?php

namespace Wexample\SymfonyApi\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Wexample\SymfonyApi\Api\Attribute\Computed;
use Wexample\SymfonyApi\Exception\DataComputingException;
use Wexample\SymfonyApi\Service\ApiCacheService;
use Wexample\SymfonyApi\Service\ComputedDataService;

class ComputedDataServiceTest extends TestCase
{
    private ComputedDataService $service;

    private int $computed = 0;

    protected function setUp(): void
    {
        $this->service = new ComputedDataService(new ApiCacheService(new TagAwareAdapter(new ArrayAdapter())), new NullLogger());
    }

    public function testKeptDataIsServedWithoutBeingComputedAgain(): void
    {
        $policy = new Computed(maxAge: 60);

        $this->assertSame(1, $this->service->get('k', $policy, $this->compute(...), $first = new Request()));
        $this->assertSame(1, $this->service->get('k', $policy, $this->compute(...), new Request()));
        $this->assertSame(1, $this->computed);
        $this->assertIsInt($first->attributes->get(ComputedDataService::REQUEST_ATTRIBUTE_COMPUTED_AT));
    }

    public function testOldDataIsServedWhileComputedAgainAfterTheAnswer(): void
    {
        $policy = new Computed(maxAge: 0, stale: 60);
        $this->service->get('k', $policy, $this->compute(...), new Request());

        $request = new Request();
        // The old one, at once.
        $this->assertSame(1, $this->service->get('k', $policy, $this->compute(...), $request));
        $this->assertSame(1, $this->computed);

        $this->service->runPending($request);
        $this->assertSame(2, $this->computed);
        $this->assertSame(2, $this->service->get('k', new Computed(maxAge: 60), $this->compute(...), new Request()));
    }

    public function testDeferredDataIsBeingComputedUntilTheAnswerIsGiven(): void
    {
        $policy = new Computed(maxAge: 60, defer: true, retryAfter: 3);
        $request = new Request();

        try {
            $this->service->get('k', $policy, $this->compute(...), $request);
            $this->fail('Being computed.');
        } catch (DataComputingException $exception) {
            $this->assertSame(3, $exception->retryAfter);
        }

        // Asked again before it is: still being computed, not computed twice.
        $this->expectExceptionObject(new DataComputingException(3));

        try {
            $this->service->get('k', $policy, $this->compute(...), new Request());
        } finally {
            $this->service->runPending($request);
            $this->assertSame(1, $this->computed);
            $this->assertSame(1, $this->service->get('k', $policy, $this->compute(...), new Request()));
        }
    }

    public function testDataDeferredFromASubRequestIsComputedOnceTheMainOneIsAnswered(): void
    {
        $stack = new RequestStack();
        $service = new ComputedDataService(new ApiCacheService(new TagAwareAdapter(new ArrayAdapter())), new NullLogger(), $stack);
        $policy = new Computed(maxAge: 60, defer: true);
        // A tool's call is a sub-request of the one the kernel ends.
        $stack->push($main = new Request());
        $stack->push($sub = new Request());

        try {
            $service->get('k', $policy, $this->compute(...), $sub);
            $this->fail('Being computed.');
        } catch (DataComputingException) {
        }

        $stack->pop();
        $service->runPending($main);

        $this->assertSame(1, $this->computed);
        $this->assertSame(1, $service->get('k', $policy, $this->compute(...), new Request()));
    }

    public function testADeferredComputationThatFailedIsComputedByTheNextCallerWhoSeesItFail(): void
    {
        $policy = new Computed(maxAge: 60, defer: true);
        $request = new Request();
        $failing = static fn () => throw new RuntimeException('Broken.');

        try {
            $this->service->get('k', $policy, $failing, $request);
        } catch (DataComputingException) {
        }

        $this->service->runPending($request);

        $this->expectExceptionMessage('Broken.');
        $this->service->get('k', $policy, $failing, new Request());
    }

    public function testTheSameParametersInAnotherOrderAreTheSameData(): void
    {
        $this->assertSame(
            ComputedDataService::getKey('Fleet', ['from' => '2026-01-01', 'scope' => ['b' => 2, 'a' => 1]]),
            ComputedDataService::getKey('Fleet', ['scope' => ['a' => 1, 'b' => 2], 'from' => '2026-01-01'])
        );
        $this->assertNotSame(ComputedDataService::getKey('Fleet', ['ids' => [1, 2]]), ComputedDataService::getKey('Fleet', ['ids' => [2, 1]]));
    }

    private function compute(): int
    {
        return ++$this->computed;
    }
}
