<?php

namespace Wexample\SymfonyApi\Interface;

/**
 * Computed data an application serves as such, by its name: autoconfigured,
 * implementing it is enough for `GET /_api/computed-data/get?name=<name>`
 * to answer it — the other query options its parameters. A sum of every
 * transaction, the figures of a dashboard's head: what no chart draws and
 * no entity lists.
 */
interface ComputedDataProviderInterface extends ComputedDataInterface
{
    final public const string PROVIDER_TAG = 'wexample_symfony_api.computed_data_provider';

    public static function getComputedDataName(): string;
}
