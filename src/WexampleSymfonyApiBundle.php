<?php

namespace Wexample\SymfonyApi;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Wexample\SymfonyApi\DependencyInjection\Compiler\ApiCacheEntitiesCompilerPass;
use Wexample\SymfonyHelpers\Class\AbstractBundle;
use Wexample\SymfonyHelpers\Interface\LoaderBundleInterface;
use Wexample\SymfonySecurity\Helper\SecurityBundleHelper;

class WexampleSymfonyApiBundle extends AbstractBundle implements LoaderBundleInterface
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        SecurityBundleHelper::assertRegistered($container, static::class);

        $container->addCompilerPass(new ApiCacheEntitiesCompilerPass());
    }
}
