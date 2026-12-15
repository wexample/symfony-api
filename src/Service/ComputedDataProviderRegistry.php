<?php

namespace Wexample\SymfonyApi\Service;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Wexample\SymfonyApi\Interface\ComputedDataProviderInterface;

/**
 * Every computed data the application serves by its name.
 *
 * A locator rather than the providers themselves: a request asks for one,
 * and only its provider — with whatever it depends on — is built for it.
 */
class ComputedDataProviderRegistry
{
    public function __construct(
        #[AutowireLocator(ComputedDataProviderInterface::PROVIDER_TAG, defaultIndexMethod: 'getComputedDataName')]
        private readonly ContainerInterface $providers,
    ) {
    }

    public function get(string $name): ?ComputedDataProviderInterface
    {
        return $this->providers->has($name) ? $this->providers->get($name) : null;
    }
}
