# Custom data

`records()` also takes a closure, for rows that do not come from an Eloquent query: an external API, a search index, a report your own code assembles. The table still reads the reader's sort, search, filters and page from the address bar and checks each against what the table declares, exactly as it does for a `query()` table. It then hands that state to your closure, and the closure applies it. The method and its arguments are Filament's `records()` under Filament's names, so a closure written for a Filament table ports as it is.

## Returning rows

The simplest closure returns every row, as an array or a `Collection`. Each row is an associative array keyed by your column keys, and the table draws them all, with no pager, as Filament does: plain rows are every row there is.

```php
use Illuminate\Support\Collection;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('posts')
    ->records(fn (?string $sortColumn, ?string $sortDirection): Collection => collect([
        ['_key' => '1', 'title' => 'What is Oriel?', 'author' => 'Ada'],
        ['_key' => '2', 'title' => 'Tables without a query', 'author' => 'Grace'],
    ])->when($sortColumn !== null, fn (Collection $rows): Collection => $rows->sortBy($sortColumn, SORT_NATURAL, $sortDirection === 'desc')))
    ->columns([
        TextColumn::make('title')->sortable(),
        TextColumn::make('author'),
    ])
```

A closure may return Eloquent models too, and each is keyed by its primary key.

## The arguments your closure receives

Ask for any of these by name. The table resolves each one from the request and validates it first, so your closure never sees a column the reader cannot sort by, a filter the table does not declare or a page size it does not offer.

| Argument | What it holds |
| --- | --- |
| `$search` | The reader's search term, trimmed, or `null` when there is none. |
| `$columnSearches` | The per-column search terms, keyed by column key, for columns declared `searchable(isIndividual: true)`. |
| `$filters` | The applied filters, keyed by filter name, each holding its fields: `isActive` for a checkbox filter, `value` for a single select or a ternary, `values` for a multiple select, and your own field names for a filter with a schema. A select filter whose options load from `optionsUrl()` has no list to check a value against, so its value arrives as the reader sent it: treat it as untrusted input, as you would a query parameter. |
| `$sortColumn` and `$sortDirection` | The column and direction the rows should be in, or `null` for both. |
| `$sort` | The same pair as a list, `[$sortColumn, $sortDirection]`. |
| `$page` | The page number, never below 1. On a table declaring `paginationMode(PaginationMode::Cursor)` it is the opaque cursor instead, an empty string on the first page. |
| `$recordsPerPage` | The page size the reader chose, or `'all'` when you offer it, so type it `int\|string` if you do. It is `null` on a table that calls `paginated(false)`. |

Three of these differ from Filament, each on purpose. `$sortColumn` and `$sortDirection` carry a declared `defaultSort()` when the reader has not clicked a header, because the table draws that column as the active one and the rows should agree with it; Filament passes `null` until a click. `$filters` holds only the filters that apply, each in the shape its address carries, so a ticked checkbox filter reads `'1'`; Filament passes every declared filter's form state. And `$page` is the cursor on a cursor table, which is how the table knows to read its page key as a token rather than as a number.

The table's other ordering tools act on an Eloquent builder, so they do not reach a closure: `defaultKeySort()` adds nothing, and the declarations that only ever run against a builder are refused (see below).

## Paging

What the closure returns decides the pager. Return a `LengthAwarePaginator` for numbered pages, and the table draws the pager from its total and its last page.

```php
use Illuminate\Pagination\LengthAwarePaginator;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('products')
    ->records(function (int $page, int $recordsPerPage): LengthAwarePaginator {
        $rows = collect(range(1, 40))->map(fn (int $n): array => ['_key' => (string) $n, 'name' => "Product {$n}"]);

        return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage), $rows->count(), $recordsPerPage, $page);
    })
    ->columns([TextColumn::make('name')])
```

Return a simple `Paginator` to draw Previous and Next with no total, the shape an API that reports only "there is more" can serve. For a cursor-paged source, declare `paginationMode(PaginationMode::Cursor)`, read the cursor from `$page` and return a `CursorPaginator`. Laravel's own `Cursor::fromEncoded($page)` decodes the token the table hands you, and `nextCursor()` and `previousCursor()` on what you return are what the pager links to.

The table keeps the bounds it keeps for a query. A page number past the end asks your closure once more, for the last page of a numbered pager or the first page of a simple one, which has no count to stop at. A hand-edited cursor that your closure cannot read, because Laravel's `Cursor::parameter()` throws `UnexpectedValueException` on it, starts at the first page; an `UnexpectedValueException` your closure raises for a reason of its own reaches the reader as the error it is.

Some combinations are refused because the reader could not use the result. A closure that returns a `CursorPaginator` on a table without `paginationMode(PaginationMode::Cursor)` is refused, since the table handed it a page number rather than a cursor. So is a pager that does not match a declared mode, a page returned on a table that calls `paginated(false)`, and `extremePaginationLinks()` beside a pager with no last page.

Two tables on one page each need their own `queryStringIdentifier()`, as any two tables do. Unlike Filament, you do not pass a `pageName` to the paginator: the table reads and writes its own page key.

## Row keys

Give each row a `_key` when your source has one. A row without one, or with a `_key` that is not a scalar, is keyed by its key in what the closure returned, which is also Filament's rule, and it is why `forPage()` is a good way to cut a page: it keeps each row's position in the whole set, so the same record keeps the same key on every page. Two rows sharing a key collapse to the later one, as Filament's re-keying does. Filament names this key `__key`; in Oriel it has always been `_key`.

## Selecting records

A closure returns one page, and nothing can list the rest of the set it came from, so a selectable closure table must declare `selectCurrentPageOnly()`. Without it the table is refused as you build it, because "Select all" would offer rows no request can resolve. Filament forces the same limit in silence.

In your bulk action's handler, `selectedKeys()` resolves the selection against the page the reader is on, by running your closure again with the request's state. That is Filament's rule too, and it means a row ticked on another page is not resolved. To resolve a selection across pages, give the table `resolveSelectedRecordsUsing()`. It receives the claimed `$keys`, the `$deselectedKeys`, and `$isTrackingDeselectedKeys`, under Filament's names (Filament's `$records`, `$deselectedRecords` and `$isTrackingDeselectedRecords` spellings work too), and returns the selected rows. The table still drops any row `checkIfRecordIsSelectableUsing()` refuses and still enforces `maxSelectableRecords()`.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;

Table::make('catalogue')
    ->records(fn (): array => [['_key' => 'a1', 'title' => 'Dune'], ['_key' => 'b2', 'title' => 'Emma']])
    ->columns([TextColumn::make('title')])
    ->selectCurrentPageOnly()
    ->resolveSelectedRecordsUsing(fn (array $keys): array => array_map(fn (string $key): array => ['_key' => $key], $keys))
    ->toolbarActions([BulkAction::make('Reserve')->action('/catalogue/reserve')])
```

A handler is held to the same refusals as the page, so `selectedKeys()` on a table the build would refuse throws before your closure runs. Within one request the closure runs once, however many of these a handler calls. `resolveSelectedRecordsUsing()` on a table no closure feeds is refused, since nothing would call it. `matchingKeys()` has no matching set to resolve on a closure table and throws, and `filteredQuery()` answers `null`, as it does for a `records()` array.

## Fetching after the page arrives

`deferLoading()` works on a closure table. The first response carries the table's chrome and none of its rows, and your closure runs on the follow-up request the table makes for them, so a slow API call no longer holds up the page. A `records()` array still refuses it, since its rows exist before the page is built.

## What a closure table refuses

Each of these would otherwise do nothing on a closure table, and Filament lets most of them go quiet. Oriel refuses each as you build the table, before your closure runs, and the message names the declaration and what to do instead.

- `groups()`: the closure is not told which group the reader picked, so it could not order the rows to match.
- A column's `summarize()`: a summary aggregates the whole matching set, and the closure returns one page of it.
- `reorderable()`: a new order is written to a database column the closure does not own.
- A bulk action without `selectCurrentPageOnly()`, as above.
- `searchUsing()`, a column's `searchable()` closure, a column's `sortUsing`, a relationship aggregate such as `counts()`, and `jsonPath()`: each shapes an Eloquent query the closure never builds.
- A `Filter` with `query()`, a `TernaryFilter` with `queries()`, and a `QueryBuilder` filter: each only runs against a builder. A plain `Filter` needs no `query()` here, because the closure reads its state from `$filters`. A relationship `SelectFilter` needs a model and is refused as it is on a `records()` array.
- A `defaultSort()` naming more than one plain column: the closure receives one column and one direction, so a tiebreaker or an expression would never reach it.

Record-to-record navigation needs the whole ordered set, so `orderedKeys()` and `recordNeighbours()` throw on a closure table. An inline edit works as it does for any table: your handler fetches the row from the same source and passes it to `validateEdit()`, which checks the value against the column exactly as it would for a query.
