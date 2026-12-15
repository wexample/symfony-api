<?php

namespace Wexample\SymfonyApi\Tests\Fixtures\App\ComputedData;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Wexample\SymfonyApi\Api\Attribute\Computed;
use Wexample\SymfonyApi\Interface\ComputedDataProviderInterface;
use Wexample\SymfonyApi\Tests\Fixtures\App\Entity\Bike;

/**
 * The bikes of a colour, long to count: computed after the answer, kept a
 * minute, dropped when a bike is written. The `hidden` colour is no one's.
 */
#[Computed(maxAge: 60, defer: true, entities: [Bike::class])]
class FleetComputedData implements ComputedDataProviderInterface
{
    public int $computed = 0;

    public static function getComputedDataName(): string
    {
        return 'fleet';
    }

    public function getParameters(Request $request): array
    {
        return ['colour' => (string) $request->query->get('colour', 'red')];
    }

    public function denyUnlessGranted(array $parameters): void
    {
        if ('hidden' === $parameters['colour']) {
            throw new AccessDeniedHttpException();
        }
    }

    public function compute(array $parameters): mixed
    {
        ++$this->computed;

        return ['colour' => $parameters['colour'], 'bikes' => 3];
    }
}
