<?php

namespace Wexample\SymfonyApi\Tests\Fixtures\App;

use Nelmio\ApiDocBundle\NelmioApiDocBundle;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Wexample\SymfonyApi\WexampleSymfonyApiBundle;
use Wexample\SymfonyLoader\WexampleSymfonyLoaderBundle;
use Wexample\SymfonySecurity\WexampleSymfonySecurityBundle;
use Wexample\SymfonyTesting\Tests\Fixtures\AbstractFixtureKernel;
use Wexample\SymfonyTranslations\WexampleSymfonyTranslationsBundle;

class AppKernel extends AbstractFixtureKernel
{
    protected function getFixtureDir(): string
    {
        return __DIR__;
    }

    protected function getExtraBundles(): iterable
    {
        return [
            new MonologBundle(),
            new WexampleSymfonySecurityBundle(),
            new NelmioApiDocBundle(),
            new WexampleSymfonyLoaderBundle(),
            new WexampleSymfonyTranslationsBundle(),
            new WexampleSymfonyApiBundle(),
        ];
    }

    protected function configuresItsOwnSecurity(): bool
    {
        return true;
    }

    protected function getConfigFiles(): array
    {
        return [
            __DIR__ . '/config/config.yaml',
        ];
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(__DIR__ . '/Controller/', 'attribute');
        $routes->import(__DIR__ . '/../../../src/Resources/config/routes_health.yaml');
        $routes->import(__DIR__ . '/../../../src/Resources/config/routes_user_tokens.yaml');
        $routes->import(__DIR__ . '/../../../src/Controller/ComputedDataApiController.php', 'attribute');
    }
}
