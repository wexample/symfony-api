<?php

namespace Wexample\SymfonyApi\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Wexample\SymfonyApi\Api\Attribute\ApiAccess;
use Wexample\SymfonyApi\Api\Attribute\QueryOption\EveryQueryOption;
use Wexample\SymfonyApi\Api\Class\ApiResponse;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyApi\Service\ComputedDataProviderRegistry;
use Wexample\SymfonyApi\Service\ComputedDataService;
use Wexample\SymfonyHelpers\Controller\AbstractController;

/**
 * Computed data an application serves by its name
 * (ComputedDataProviderInterface): its query options are its parameters, as
 * the provider reads them; kept, computed after the answer or now, as its
 * class says (#[Computed]).
 */
#[Route(path: '_api/computed-data/', name: 'api_computed_data_')]
#[ApiAccess(ApiAccess::CONTROLLER, 'the provider checks who may have the data it is asked for')]
final class ComputedDataApiController extends AbstractApiController
{
    final public const string ROUTE_SHOW = 'show';

    #[Route(path: '{name}', name: self::ROUTE_SHOW, methods: AbstractController::ROUTE_OPTIONS_METHOD_ONLY_GET, options: AbstractController::ROUTE_OPTIONS_ONLY_EXPOSE)]
    #[EveryQueryOption]
    public function show(
        string $name,
        Request $request,
        ComputedDataProviderRegistry $registry,
        ComputedDataService $computed,
    ): ApiResponse {
        $provider = $registry->get($name)
            ?? throw new NotFoundHttpException(sprintf('No computed data is named "%s".', $name));

        return self::apiResponseSuccess(data: $computed->provide($provider, $request));
    }
}
