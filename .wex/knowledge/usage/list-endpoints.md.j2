## A paginated, searchable, sortable list

A list a table of the application reads lives under `/_api/`, on the session; under `/api/` only when programs call it with their own credentials (`usage/route-prefixes`).

```php
#[Route(path: 'patients', name: 'patients', methods: ['GET'])]
#[PageQueryOption]                 // ?page=0 — zero-based; negative counts from the end
#[LengthQueryOption]               // ?length=10 — 0 for everything
#[SearchQueryOption]               // ?search=…
#[SortQueryOption(
    allowed: ['lastName', 'birthDate', 'establishment' => 'establishment.name'],
    default: 'lastName',
    emptyLast: true,
)]                                 // ?sort=lastName,-birthDate
public function patients(Request $request, PatientRepository $patients): ApiResponse
{
    return self::apiResponseQueryPage(
        $request,
        $patients->createListQueryBuilderForCaller(self::getQueryOptionValue($request, 'search', null)),
        fn (array $page) => array_map(PatientListDto::fromEntity(...), $page)
    );
}
```

`apiResponseQueryPage()` counts on the query it is given (`COUNT(DISTINCT root)`, its scope and search included), applies `?sort=` when the route declares it, cuts the page, and hands the page's entities to the callable together — what each row needs from elsewhere is read once for the page. A query fetch-joining a collection cannot be cut this way. `applyQueryOptionSort()` and `getQueryOptionPagination()` remain, for a list built otherwise.

The response is the one `js-api-entity`'s `fetchListPaginated()` reads: `data.items`, and `data.pagination` = `{page, length, total, pagesCount, hasMore}`. A query parameter the route does not declare is refused with a `400`.

## A page without a count

`apiResponseQueryProbedPage()` takes the same arguments and cuts the same page, without counting: it reads one row past the page to tell whether another follows. For a list too large to count at each page, or a history read backwards. The pagination says `hasMore`; `total` and `pagesCount` are null, which `fetchListPaginated()` reads as a prev / next pager. A negative page, counted from the end, needs the total: it reads as the first.

## Sorting

`?sort=` takes sortable names separated by commas, the first one first, `-` before a name for descending: `?sort=establishment,-birthDate`.

- **Only the declared names are accepted.** Anything else — an undeclared name, a property path, SQL, a doubled `-`, an array — is refused with a `400` whose message lists the allowed names. What the caller sends never reaches the query: each name is replaced by its declared expression.
- A name alone stands for the property of the same name on the query's root alias; `'name' => 'alias.property'` reaches a joined entity, whose join the query builder must already have.
- A value computed from the row's columns — what a position made, from its prices and its size — is declared the same way, its DQL expression the value, a constant an attribute can hold: `'gain' => PositionBook::DQL_GAIN`. The database orders by it as by a column, the page cut after; the expression lives beside the code computing the same value in PHP, so the two are read together. A value read elsewhere than in the rows — a broker, a cache — is not sortable by the api.
- `default` applies when `sort` is absent; it is checked against `allowed` when the attribute is read.
- `applyQueryOptionSort()` **replaces** any order the query builder had, then appends the tie-breaker — `id` of the root alias by default, `tieBreaker: null` to drop it — unless the order already ends on it. Without it, rows of equal value may come back in a different order from one page to the next on PostgreSQL, and a row can appear on two pages or none.
- A name asked twice counts once, at its first place.
- `emptyLast: true` sends the rows with nothing to sort on to the end, whichever way the list runs: PostgreSQL puts NULL first in a descending order, and DQL has no `NULLS LAST`.

The OpenAPI bridge documents the parameter with its default and its allowed names (`usage/openapi`).

## Searching

`#[SearchQueryOption]` validates and passes the string; matching it — which columns, accents and case — is the repository's business. The count goes through the same query as the page, filters and scoping included: a total counted otherwise tells the caller how many rows exist outside what it may see.

## A list computed in memory

A list that is not read from the database — files on a disk, a projection — is still a list of entities, with no table. `applyQueryOptionsToList()` sorts and pages it with the same query options: see `usage/non-persisted-entities`.

## Named filters and years

```php
#[FilterTagQueryOption(tags: ['late', 'paid'])]   // ?filter-tag=late — any other name is a 400
#[YearQueryOption]                                 // ?year=2025 — the current year by default
public function invoices(Request $request, InvoiceRepository $invoices): ApiResponse
{
    $query = $invoices->createListQueryBuilder(self::getQueryOptionValue($request, ApiHelper::_KEBAB_FILTER_TAG));

    return self::apiResponseQueryPage(
        $request,
        self::applyQueryOptionYear($request, $query, 'invoice.dateIssued'),
        fn (array $page) => array_map(InvoiceDto::fromEntity(...), $page)
    );
}
```

What a filter tag does to the query is the repository's; the option only says which names exist. `applyQueryOptionYear()` keeps the rows whose field falls in the year asked.

## The norm every answer holds

`ApiResponseNormHelper::problems($decodedJson)` names what departs from the shape the front reads: the envelope (`type` success or error, an integer `code`, `data`), each item of `data.items` as `{type, entity, metadata?, relationships?}` with the entity's `id`, and `data.pagination`'s five keys. symfony-testing's exploration calls it on every `/api/` endpoint it reaches, when this package is installed.
