## Data long to compute

A chart over a year, a total over every transaction, a breakdown of a month's calls: what a dashboard shows is computed from many rows, and no request should compute it again and again, nor keep its caller waiting longer than its client does. A class computing such data implements `ComputedDataInterface` and says how it is kept with `#[Computed]`:

```php
#[Computed(maxAge: 300, stale: 3600, defer: true, entities: [Transaction::class])]
class TransactionsTotalComputedData implements ComputedDataProviderInterface
{
    public static function getComputedDataName(): string
    {
        return 'transactions-total';
    }

    // What the data is of, as scalars: the key it is kept under.
    public function getParameters(Request $request): array
    {
        return ['year' => (int) $request->query->get('year', date('Y'))];
    }

    // Checked on every request, before anything kept is handed over.
    public function denyUnlessGranted(array $parameters): void
    {
        $this->access->denyUnlessGranted();
    }

    // From its parameters alone: it may run after the answer is sent.
    public function compute(array $parameters): mixed
    {
        return $this->transactions->sumOfYear($parameters['year']);
    }
}
```

`ComputedDataService::provide($data, $request)` reads the parameters, checks the reader's right to them, then:

- **kept and fresh** (younger than `maxAge` seconds): served as it is;
- **kept and old** (within `stale` seconds more): served at once, computed again after the answer — a reader never waits for what was already there;
- **not kept**: computed now; with `defer`, the answer is "being computed" — `202` with a `Retry-After` of `retryAfter` seconds — and the data is computed once that answer is sent (`kernel.terminate`);
- **being computed** by this request or another: "being computed" too, rather than computed twice — a dashboard opened twice computes its figures once.

A computation left for after the answer that fails is logged and marked: the next caller computes it and sees the failure, rather than being told "being computed" forever. What is kept is tagged with `entities`: one of them written drops it (`ApiCacheDoctrineListener`, as for `usage/caching`). The answer says when its data was computed: `X-Computed-At`.

The key is the class and its parameters, in any order: what the computation has no use for stays out of them, so that readers asking the same share it. Anything that words the data — a locale — belongs to them.

## Serving it

- **By its name**: a `ComputedDataProviderInterface` is autoconfigured; `GET /_api/computed-data/<name>` answers its data, every query option one it may read.
- **By a route of its own**: a controller calls `ComputedDataService::provide()` with a `ComputedDataInterface` and answers what it returns as it would its own — a list ordered and paged after the cache, each request its own order (symfony-analytics' breakdowns).
- **As a chart's points**: symfony-charts' `ChartPointProviderInterface` is a `ComputedDataInterface` whose data is points.

## The client waits, not the request

`AbstractApiClient` (js-api) answers "being computed" itself: a read answered `202` with a `Retry-After` is asked again once it says, until the data is there — `computingWait` seconds at most, two minutes by default. Each request is short; the caller sees one answer, the data's. A write answered `202` was accepted: nothing is waited for.

## Computed elsewhere

Data another service computes — a worker the request rang, writing its result in a row — is "being computed" until that row says otherwise: the provider throws `DataComputingException` itself while it is not written. Its end is told the way any change of a record is, by its live updates (symfony-live): `DataComputingException::ofEntity($retryAfter, $row)`, the row marked `#[LiveEntity]` and published once written. Answered as the `X-Computed-Entity` header of the `202` — `<entity-name>/<id>`, as `subscribe-info` takes them —, the client listens to that entity while it waits (the loader's `LiveUpdatesService`, `connectToEntity()`) and asks again as soon as it is told; the `Retry-After` is then only the most it waits.

## Requests asked together

A read of the api lets the session go before its action runs (`ApiSessionReleaseSubscriber`): the reader is known by then, and a session held to the end locks every other request of the same visitor until it is over — a dashboard's charts asked together answered one after the other, the last past its caller's patience. What writes to the session afterwards takes it again, briefly.
