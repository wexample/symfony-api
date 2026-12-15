<?php

namespace Wexample\SymfonyApi\Interface;

use Symfony\Component\HttpFoundation\Request;

/**
 * Data computed from a few parameters, kept as its class says (#[Computed])
 * by ComputedDataService: what is read from the request, who may have it,
 * and the data itself, from its parameters alone — so that it can be
 * computed after the answer, and kept for every reader asking the same.
 *
 * Served by ComputedDataProviderInterface under a name, or by a route of its
 * own — a chart's points (symfony-charts), a list a table pages.
 */
interface ComputedDataInterface
{
    final public const string COMPUTED_DATA_TAG = 'wexample_symfony_api.computed_data';

    /**
     * What the data is of — a period, a scope, the locale its words are in
     * —, as scalars and lists of them: the key it is kept under. What the
     * computation has no use for is left out, so that readers asking the
     * same share it.
     *
     * @return array<string, scalar|array|null>
     */
    public function getParameters(Request $request): array;

    /**
     * Refuses a reader who may not have the data of these parameters —
     * checked before anything kept is handed over, on every request.
     */
    public function denyUnlessGranted(array $parameters): void;

    /**
     * The data, from its parameters alone: never the request, which may be
     * over when it runs.
     */
    public function compute(array $parameters): mixed;
}
