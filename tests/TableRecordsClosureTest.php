<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Enums\PaginationMode;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * v5's `records(Closure)`. The table owns the reader's state and validates it against what it
 * declares; the closure receives it through v5's eight injections and applies it
 * (`tables/src/Concerns/HasRecords.php:102-111`, v5.8.4). Where v5 goes quiet on a capability the
 * closure cannot serve, Oriel refuses at build time.
 */
class RclShelfItem extends Model
{
    protected $table = 'rcl_shelf_items';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('rcl_shelf_items', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->string('shelf');
    });
});

afterEach(function (): void {
    Schema::dropIfExists('rcl_shelf_items');
});

/**
 * @return list<array<string, mixed>>
 */
function rclBooks(): array
{
    return array_map(static fn (int $n): array => [
        '_key' => 'b'.$n,
        'n' => $n,
        'title' => sprintf('Book %02d', $n),
        'shelf' => $n <= 7 ? 'north' : 'south',
    ], range(1, 12));
}

/**
 * A stand-in for a remote API: it searches, filters, sorts and pages on its own,
 * which is the whole contract a records() closure takes on.
 *
 * @param  array<string, mixed>|null  $filters
 * @return Collection<int, array<string, mixed>>
 */
function rclMatching(?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection): Collection
{
    $shelf = $filters['shelf']['value'] ?? null;

    return collect(rclBooks())
        ->when($search !== null, fn (Collection $rows): Collection => $rows->filter(fn (array $row): bool => str_contains(strtolower($row['title']), strtolower((string) $search))))
        ->when(is_string($shelf), fn (Collection $rows): Collection => $rows->where('shelf', $shelf))
        ->when($sortColumn !== null, fn (Collection $rows): Collection => $rows->sortBy($sortColumn, SORT_NATURAL, $sortDirection === 'desc'))
        ->values();
}

function rclApi(): Closure
{
    return function (?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator {
        $rows = rclMatching($search, $filters, $sortColumn, $sortDirection);

        return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage)->values(), $rows->count(), $recordsPerPage, $page);
    };
}

function rclTable(Closure $records): Table
{
    return Table::make('books')
        ->records($records)
        ->columns([
            TextColumn::make('title')->sortable()->searchable(isIndividual: true),
            TextColumn::make('shelf'),
        ])
        ->filters([SelectFilter::make('shelf')->options(['north' => 'North', 'south' => 'South'])])
        ->paginationPageOptions([5, 10])
        ->defaultPaginationPageOption(5);
}

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function rclProps(Table $table, array $query = []): array
{
    app()->instance('request', Request::create('/books', 'GET', $query));

    return $table->toNode()['props'];
}

/**
 * @param  array<string, mixed>  $props
 * @return list<string>
 */
function rclTitles(array $props): array
{
    return array_column($props['rows'], 'title');
}

// ---------------------------------------------------------------------------
// The eight arguments: the reader's state, validated by the table.
// ---------------------------------------------------------------------------

it('hands the closure all eight of v5\'s arguments, taken from the reader\'s state', function () {
    $seen = null;

    $table = rclTable(function (array $columnSearches, ?array $filters, int|string $page, int|string|null $recordsPerPage, ?string $search, array $sort, ?string $sortColumn, ?string $sortDirection) use (&$seen): array {
        $seen = compact('columnSearches', 'filters', 'page', 'recordsPerPage', 'search', 'sort', 'sortColumn', 'sortDirection');

        return [];
    });

    rclProps($table, [
        'search' => '  book 1 ',
        'sort' => '-title',
        'filter' => ['shelf' => ['value' => 'south']],
        'column_search' => ['title' => 'Book'],
        'page' => '2',
        'per_page' => '10',
    ]);

    expect($seen)->toBe([
        'columnSearches' => ['title' => 'Book'],
        'filters' => ['shelf' => ['value' => 'south']],
        'page' => 2,
        'recordsPerPage' => 10,
        'search' => 'book 1',
        'sort' => ['title', 'desc'],
        'sortColumn' => 'title',
        'sortDirection' => 'desc',
    ]);
});

it('clamps what the reader asked for before the closure sees it', function () {
    $seen = null;

    $table = rclTable(function (array $columnSearches, ?array $filters, int|string $page, int|string|null $recordsPerPage, ?string $search, array $sort) use (&$seen): array {
        $seen = compact('columnSearches', 'filters', 'page', 'recordsPerPage', 'search', 'sort');

        return [];
    });

    rclProps($table, [
        'search' => '   ',
        'sort' => '-shelf',
        'filter' => ['nope' => ['value' => 'x'], 'shelf' => ['value' => 'west']],
        'column_search' => ['shelf' => 'north'],
        'page' => '-4',
        'per_page' => '999',
    ]);

    // An unsortable column, an undeclared filter, a value the select never
    // offered, a column that is not individually searchable, a page below one
    // and a page size the table does not offer: each is dropped or floored.
    expect($seen)->toBe([
        'columnSearches' => [],
        'filters' => [],
        'page' => 1,
        'recordsPerPage' => 5,
        'search' => null,
        'sort' => [null, null],
    ]);
});

it('passes the declared default sort when the reader has not sorted, so the rows agree with the header', function () {
    $props = rclProps(rclTable(rclApi())->defaultSort('title', 'desc'));

    expect($props['sort'])->toBe(['column' => 'title', 'direction' => 'desc'])
        ->and(rclTitles($props))->toBe(['Book 12', 'Book 11', 'Book 10', 'Book 09', 'Book 08']);
});

it('lets a filter the closure applies narrow the rows and paint its chip', function () {
    $props = rclProps(rclTable(rclApi()), ['filter' => ['shelf' => ['value' => 'south']]]);

    expect(rclTitles($props))->toBe(['Book 08', 'Book 09', 'Book 10', 'Book 11', 'Book 12'])
        ->and($props['filters'][0]['value'])->toBe(['value' => 'south'])
        ->and($props['filters'][0]['indicators'])->toHaveCount(1);
});

it('lets a base filter declare no query closure on a closure table, as v5\'s custom data does', function () {
    $seen = null;

    $table = rclTable(function (?array $filters) use (&$seen): array {
        $seen = $filters;

        return [];
    })->filters([Filter::make('featured')]);

    rclProps($table, ['filter' => ['featured' => ['isActive' => '1']]]);

    expect($seen)->toBe(['featured' => ['isActive' => '1']]);

    // The control: a query table still needs the closure, because there the
    // table applies the filter and there is nothing else to run.
    expect(fn () => Table::make('x')->query(RclShelfItem::query())->columns([TextColumn::make('title')])->filters([Filter::make('featured')]))
        ->toThrow(InvalidArgumentException::class, 'requires a query() closure');
});

// ---------------------------------------------------------------------------
// What the closure returns decides the pager.
// ---------------------------------------------------------------------------

it('draws the numbered pager from a LengthAwarePaginator', function () {
    $props = rclProps(rclTable(rclApi()));

    expect(rclTitles($props))->toBe(['Book 01', 'Book 02', 'Book 03', 'Book 04', 'Book 05'])
        ->and($props['pagination'])->toBe(['page' => 1, 'perPage' => 5, 'total' => 12, 'lastPage' => 3, 'pageOptions' => [5, 10]]);
});

it('asks the closure again for the last page when the reader asks past the end', function () {
    $calls = [];
    $api = rclApi();

    $props = rclProps(rclTable(function (?string $search, ?array $filters, int $page, int $recordsPerPage) use ($api, &$calls): LengthAwarePaginator {
        $calls[] = $page;

        return $api($search, $filters, null, null, $page, $recordsPerPage);
    }), ['page' => '9']);

    expect($calls)->toBe([9, 3])
        ->and($props['pagination']['page'])->toBe(3)
        ->and(rclTitles($props))->toBe(['Book 11', 'Book 12']);
});

// An address-bar page past PHP_INT_MAX saturates the cast and would reach the closure as an offset
// no collection method can take.
it('clamps an absurd page number before the closure sees it', function () {
    $seen = [];
    $api = rclApi();

    $props = rclProps(rclTable(function (?string $search, ?array $filters, int $page, int $recordsPerPage) use ($api, &$seen): LengthAwarePaginator {
        $seen[] = $page;

        return $api($search, $filters, null, null, $page, $recordsPerPage);
    }), ['page' => '99999999999999999999999']);

    expect($seen[0])->toBeLessThan(PHP_INT_MAX)
        ->and($props['pagination']['page'])->toBe(3)
        ->and(rclTitles($props))->toBe(['Book 11', 'Book 12']);
});

it('keeps extreme links on a numbered closure pager', function () {
    expect(rclProps(rclTable(rclApi())->extremePaginationLinks())['pagination']['extremeLinks'])->toBeTrue();
});

it('draws the simple pager from a Paginator', function () {
    $simple = function (int $page, int $recordsPerPage): Paginator {
        $rows = collect(rclBooks());

        return new Paginator($rows->slice(($page - 1) * $recordsPerPage, $recordsPerPage + 1)->values(), $recordsPerPage, $page);
    };

    $first = rclProps(rclTable($simple));
    $last = rclProps(rclTable($simple), ['page' => '3']);
    $past = rclProps(rclTable($simple), ['page' => '9']);

    expect($first['pagination'])->toBe(['page' => 1, 'perPage' => 5, 'pageOptions' => [5, 10], 'hasMorePages' => true])
        ->and(rclTitles($first))->toBe(['Book 01', 'Book 02', 'Book 03', 'Book 04', 'Book 05'])
        ->and($last['pagination'])->toBe(['page' => 3, 'perPage' => 5, 'pageOptions' => [5, 10]])
        ->and(rclTitles($last))->toBe(['Book 11', 'Book 12'])
        // Past the end there is no count to clamp to, so the first page is the
        // one page known to exist, as the query path decides.
        ->and($past['pagination']['page'])->toBe(1)
        ->and(rclTitles($past))->toBe(rclTitles($first));
});

it('hands a cursor table its opaque token and draws the cursor pager', function () {
    $seen = [];

    $cursor = function (string $page, int $recordsPerPage) use (&$seen): CursorPaginator {
        $seen[] = $page;
        $after = Cursor::fromEncoded($page)?->parameter('n') ?? 0;
        $rows = collect(rclBooks())->filter(fn (array $row): bool => $row['n'] > $after)->values();

        return new CursorPaginator($rows->take($recordsPerPage + 1), $recordsPerPage, Cursor::fromEncoded($page), ['parameters' => ['n']]);
    };

    $table = fn (): Table => rclTable($cursor)->paginationMode(PaginationMode::Cursor);

    $first = rclProps($table());
    $second = rclProps($table(), ['page' => $first['pagination']['nextCursor']]);

    expect($seen[0])->toBe('')
        ->and(rclTitles($first))->toBe(['Book 01', 'Book 02', 'Book 03', 'Book 04', 'Book 05'])
        ->and($first['pagination'])->toHaveKeys(['perPage', 'pageOptions', 'nextCursor'])
        ->and($first['pagination'])->not->toHaveKeys(['page', 'total', 'lastPage', 'previousCursor'])
        ->and(rclTitles($second))->toBe(['Book 06', 'Book 07', 'Book 08', 'Book 09', 'Book 10'])
        ->and($second['pagination'])->toHaveKeys(['previousCursor', 'nextCursor']);
});

// The clamp the query path gives a hand-edited cursor, held for a closure that pages through
// Laravel's own cursor: a token that decodes and names no order column throws
// UnexpectedValueException from Cursor::parameter().
it('starts a hand-edited cursor at the first page when the closure cannot read it', function () {
    $seen = [];

    $cursor = function (string $page, int $recordsPerPage) use (&$seen): CursorPaginator {
        $seen[] = $page;
        $after = Cursor::fromEncoded($page)?->parameter('n') ?? 0;
        $rows = collect(rclBooks())->filter(fn (array $row): bool => $row['n'] > $after)->values();

        return new CursorPaginator($rows->take($recordsPerPage + 1), $recordsPerPage, Cursor::fromEncoded($page), ['parameters' => ['n']]);
    };

    $edited = (new Cursor(['title' => 'Book 06'], true))->encode();
    $props = rclProps(rclTable($cursor)->paginationMode(PaginationMode::Cursor), ['page' => $edited]);

    expect($seen)->toBe([$edited, ''])
        ->and(rclTitles($props))->toBe(['Book 01', 'Book 02', 'Book 03', 'Book 04', 'Book 05']);
});

it('lets an UnexpectedValueException of the closure\'s own reach the reader rather than a silent first page', function () {
    $cursor = function (string $page, int $recordsPerPage): CursorPaginator {
        if ($page !== '') {
            throw new UnexpectedValueException('The catalogue API answered with an unexpected payload.');
        }

        return new CursorPaginator(array_slice(rclBooks(), 0, 6), $recordsPerPage, null, ['parameters' => ['n']]);
    };

    $valid = (new Cursor(['n' => 5], true))->encode();

    expect(fn () => rclProps(rclTable($cursor)->paginationMode(PaginationMode::Cursor), ['page' => $valid]))
        ->toThrow(UnexpectedValueException::class, 'unexpected payload');
});

it('refuses a cursor page from a table that reads its page key as a number', function () {
    $table = rclTable(fn (int $recordsPerPage): CursorPaginator => new CursorPaginator(array_slice(rclBooks(), 0, 6), $recordsPerPage, null, ['parameters' => ['n']]));

    expect(fn () => rclProps($table))->toThrow(LogicException::class, 'paginationMode(PaginationMode::Cursor)');
});

it('refuses a pager the closure did not answer in the declared mode', function () {
    $counted = fn (int|string $page, int $recordsPerPage): LengthAwarePaginator => new LengthAwarePaginator([], 0, $recordsPerPage, 1);

    expect(fn () => rclProps(rclTable($counted)->paginationMode(PaginationMode::Cursor)))
        ->toThrow(LogicException::class, 'CursorPaginator')
        ->and(fn () => rclProps(rclTable($counted)->paginationMode(PaginationMode::Simple)))
        ->toThrow(LogicException::class, 'LengthAwarePaginator');
});

it('refuses extreme links beside a closure pager with no last page', function () {
    $simple = fn (int $page, int $recordsPerPage): Paginator => new Paginator(array_slice(rclBooks(), 0, $recordsPerPage + 1), $recordsPerPage, $page);

    expect(fn () => rclProps(rclTable($simple)->extremePaginationLinks()))->toThrow(LogicException::class, 'extremePaginationLinks()');
});

// v5 draws a pager only for a paginator (`tables/resources/views/index.blade.php:153`): a pager
// block over plain rows would paint "Showing 1 to 5 of 12" above twelve rows, beside a page-size
// select that did nothing.
it('shows every row of a plain array or collection with no pager, as v5 does', function () {
    foreach ([fn (): array => rclBooks(), fn (): Collection => collect(rclBooks())] as $source) {
        $props = rclProps(rclTable($source));

        expect($props['rows'])->toHaveCount(12)
            ->and($props)->not->toHaveKey('pagination');
    }
});

it('passes no page size to a table that paginates nothing, and refuses a page it could never leave', function () {
    $seen = 'unset';

    $props = rclProps(rclTable(function (int|string|null $recordsPerPage) use (&$seen): array {
        $seen = $recordsPerPage;

        return rclBooks();
    })->paginated(false));

    expect($seen)->toBeNull()
        ->and($props)->not->toHaveKey('pagination')
        ->and($props['rows'])->toHaveCount(12);

    expect(fn () => rclProps(rclTable(fn (int $page): LengthAwarePaginator => new LengthAwarePaginator([], 0, 5, $page))->paginated(false)))
        ->toThrow(LogicException::class, 'paginated(false)');
});

it('keys a row without _key by its own key in what the closure returned, as v5 does', function () {
    $table = rclTable(function (int $page, int $recordsPerPage): LengthAwarePaginator {
        $rows = collect(rclBooks())->map(fn (array $row): array => array_diff_key($row, ['_key' => true]));

        // forPage() keeps the collection's keys, so page two is keyed 5 to 9.
        return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage), $rows->count(), $recordsPerPage, $page);
    });

    expect(array_column(rclProps($table, ['page' => '2'])['rows'], '_key'))->toBe(['5', '6', '7', '8', '9']);
});

it('serializes Eloquent models the closure returns', function () {
    RclShelfItem::create(['title' => 'Model A', 'shelf' => 'north']);
    RclShelfItem::create(['title' => 'Model B', 'shelf' => 'south']);

    $props = rclProps(rclTable(fn (): Collection => RclShelfItem::query()->orderBy('id')->get()));

    expect(rclTitles($props))->toBe(['Model A', 'Model B'])
        ->and(array_column($props['rows'], '_key'))->toBe(['1', '2']);
});

it('refuses what the closure returns when it is neither rows nor a page', function () {
    expect(fn () => rclProps(rclTable(fn (): string => 'nope')))->toThrow(InvalidArgumentException::class, 'string');
});

it('still requires a query closure of a base filter declared before a query() source', function () {
    $table = Table::make('x')->filters([Filter::make('featured')])->query(RclShelfItem::query())->columns([TextColumn::make('title')]);

    expect(fn () => rclProps($table))->toThrow(InvalidArgumentException::class, 'requires a query() closure');
});

it('refuses a closure beside query(), in either order', function () {
    expect(fn () => Table::make('x')->query(RclShelfItem::query())->records(fn (): array => []))
        ->toThrow(InvalidArgumentException::class, 'either query() or records()')
        ->and(fn () => Table::make('x')->records(fn (): array => [])->query(RclShelfItem::query()))
        ->toThrow(InvalidArgumentException::class, 'either query() or records()');
});

// ---------------------------------------------------------------------------
// The loud refusals: what v5 lets go quiet on a closure table.
// ---------------------------------------------------------------------------

it('refuses each capability the closure cannot serve, at build time and before the closure runs', function (Closure $configure, string $message) {
    $calls = 0;

    $table = $configure(rclTable(function () use (&$calls): array {
        $calls++;

        return [];
    }));

    expect(fn () => rclProps($table))->toThrow(LogicException::class, $message)
        ->and($calls)->toBe(0);
})->with([
    'grouping' => [fn (Table $t): Table => $t->groups([Group::make('shelf')]), 'groups()'],
    'summaries' => [fn (Table $t): Table => $t->columns([TextColumn::make('title'), TextColumn::make('shelf')->summarize(Count::make())]), 'summarize()'],
    'reorder' => [fn (Table $t): Table => $t->reorderable('n')->reorderUsing('/books/reorder'), 'reorderable()'],
    'searchUsing()' => [fn (Table $t): Table => $t->searchUsing(fn ($query) => $query), 'searchUsing()'],
    'a column search closure' => [fn (Table $t): Table => $t->columns([TextColumn::make('title')->searchable(query: fn ($query) => $query)]), 'searchable()'],
    'a column sort closure' => [fn (Table $t): Table => $t->columns([TextColumn::make('title')->sortable(sortUsing: fn (string $direction) => SortExpression::column('title'))]), 'sortUsing'],
    'a relationship aggregate' => [fn (Table $t): Table => $t->columns([TextColumn::make('posts_count')->counts('posts')]), 'counts()'],
    'a filter query closure' => [fn (Table $t): Table => $t->filters([Filter::make('featured')->query(fn ($query) => $query)]), 'query()'],
    'a ternary query pair' => [fn (Table $t): Table => $t->filters([TernaryFilter::make('featured')->queries(fn ($query) => $query, fn ($query) => $query)]), 'queries()'],
    'a query builder' => [fn (Table $t): Table => $t->filters([QueryBuilder::make()->constraints([TextConstraint::make('title')])]), 'QueryBuilder'],
    'a composite default sort' => [fn (Table $t): Table => $t->defaultSort(['title' => 'asc', 'shelf' => 'desc']), 'defaultSort()'],
    'jsonPath()' => [fn (Table $t): Table => $t->columns([TextColumn::make('meta.title')->jsonPath()]), 'jsonPath()'],
]);

it('serializes a selectable closure table that selects the current page only', function () {
    $props = rclProps(rclTable(rclApi())->selectCurrentPageOnly()->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]));

    expect($props['selectCurrentPageOnly'])->toBeTrue()
        ->and($props['rows'])->toHaveCount(5);
});

it('implies selectCurrentPageOnly() on a closure source, so a bare bulk action builds', function () {
    $closure = rclProps(rclTable(rclApi())->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]));

    expect($closure['selectCurrentPageOnly'])->toBeTrue()
        ->and($closure['rows'])->toHaveCount(5);

    // The positive control: a records() array supports select-all-matching, so it implies nothing.
    $array = Table::make('books')
        ->records(rclBooks())
        ->columns([TextColumn::make('title')])
        ->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]);

    expect(rclProps($array))->not->toHaveKey('selectCurrentPageOnly');
});

it('lets the reader keep searching and sorting a relation path the closure owns', function () {
    $seen = null;

    $table = Table::make('books')
        ->records(function (?string $sortColumn) use (&$seen): array {
            $seen = $sortColumn;

            return [];
        })
        ->columns([TextColumn::make('author.name')->sortable()->searchable()]);

    rclProps($table, ['sort' => 'author.name']);

    expect($seen)->toBe('author.name');
});

// ---------------------------------------------------------------------------
// Deferral: the closure runs when the records are asked for, not before.
// ---------------------------------------------------------------------------

function rclDeferPage(Table $table): Page
{
    return new class($table) extends Page
    {
        public function __construct(private Table $table) {}

        protected function content(): array
        {
            return [$this->table];
        }
    };
}

it('withholds a deferred closure table without running the closure, and runs it on the follow-up', function () {
    $calls = 0;
    $api = rclApi();

    // A plain closure rather than an arrow function: an arrow captures $calls by
    // value, so the count would stay at zero whatever ran and the first
    // assertion below would pass vacuously.
    $build = function () use ($api, &$calls): Table {
        return rclTable(function (?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage) use ($api, &$calls): LengthAwarePaginator {
            $calls++;

            return $api($search, $filters, $sortColumn, $sortDirection, $page, $recordsPerPage);
        })->deferLoading();
    };

    $full = inertiaRequest('/', ['sort' => '-title']);
    app()->instance('request', $full);
    $withheld = invokePage(rclDeferPage($build()), $full)['props']['envelope']['schema']['children'][0]['props'];

    expect($calls)->toBe(0)
        ->and($withheld['withheld'])->toBe('load')
        ->and($withheld)->not->toHaveKeys(['rows', 'pagination'])
        ->and($withheld['sort'])->toBe(['column' => 'title', 'direction' => 'desc']);

    $partial = Request::create('/', 'GET', ['sort' => '-title'], server: [
        'HTTP_X_INERTIA' => 'true',
        'HTTP_X_INERTIA_PARTIAL_DATA' => 'envelope',
        'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'OrielPage',
        'HTTP_X_ORIEL_LOADED' => 'books',
    ]);
    app()->instance('request', $partial);
    $filled = invokePage(rclDeferPage($build()), $partial)['props']['envelope']['schema']['children'][0]['props'];

    expect($calls)->toBe(1)
        ->and($filled)->not->toHaveKey('withheld')
        ->and(rclTitles($filled))->toBe(['Book 12', 'Book 11', 'Book 10', 'Book 09', 'Book 08']);
});

it('still refuses deferLoading() on a records() array, whose rows exist before the page serializes', function () {
    $table = Table::make('static')->records(rclBooks())->columns([TextColumn::make('title')])->deferLoading();

    expect(fn () => rclProps($table))->toThrow(InvalidArgumentException::class, 'deferLoading()');
});

// ---------------------------------------------------------------------------
// Selection, navigation and the other app-called resolvers.
// ---------------------------------------------------------------------------

function rclSelectable(?Closure $resolver = null): Table
{
    $table = rclTable(rclApi())
        ->selectCurrentPageOnly()
        ->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]);

    return $resolver === null ? $table : $table->resolveSelectedRecordsUsing($resolver);
}

it('resolves an explicit selection against the page the reader is on, as v5 does without a resolver', function () {
    $request = Request::create('/books/archive', 'POST', ['mode' => 'explicit', 'records' => ['b2', 'b9', 'b1', 'b2']]);

    expect(rclSelectable()->selectedKeys($request))->toBe(['b2', 'b1'])
        ->and(rclSelectable()->checkIfRecordIsSelectableUsing(fn (array $record): bool => $record['_key'] !== 'b2')->selectedKeys($request))->toBe(['b1']);
});

// The client never sends all mode for a table that selects the current page
// only, so this is a crafted request, and it resolves to the page minus the
// except-list rather than to a matching set nothing can enumerate.
it('resolves an all-mode envelope to the page minus its except-list', function () {
    $request = Request::create('/books/archive', 'POST', ['mode' => 'all', 'deselected' => ['b3', 'b9']]);

    expect(rclSelectable()->selectedKeys($request))->toBe(['b1', 'b2', 'b4', 'b5']);
});

it('resolves a selection without a resolver against the page the request names', function () {
    $request = Request::create('/books/archive?page=2', 'POST', ['mode' => 'explicit', 'records' => ['b1', 'b6', 'b7']]);

    expect(rclSelectable()->selectedKeys($request))->toBe(['b6', 'b7']);
});

it('resolves a selection across pages through resolveSelectedRecordsUsing(), under v5\'s six names', function () {
    $seen = null;

    $table = rclSelectable(function (array $keys, array $records, array $deselectedKeys, array $deselectedRecords, bool $isTrackingDeselectedKeys, bool $isTrackingDeselectedRecords) use (&$seen): array {
        $seen = compact('keys', 'records', 'deselectedKeys', 'deselectedRecords', 'isTrackingDeselectedKeys', 'isTrackingDeselectedRecords');

        return array_values(array_filter(rclBooks(), fn (array $row): bool => in_array($row['_key'], $keys, true)));
    });

    $keys = $table->selectedKeys(Request::create('/books/archive', 'POST', ['mode' => 'explicit', 'records' => ['b9', 'b1']]));

    // The resolver is the authority on what is selected, as it is in v5, so its
    // rows come back in its own order.
    expect($keys)->toBe(['b1', 'b9'])
        ->and($seen)->toBe([
            'keys' => ['b9', 'b1'],
            'records' => ['b9', 'b1'],
            'deselectedKeys' => [],
            'deselectedRecords' => [],
            'isTrackingDeselectedKeys' => false,
            'isTrackingDeselectedRecords' => false,
        ]);
});

it('still gates a resolver\'s records by selectability and the cap', function () {
    $table = rclSelectable(fn (array $keys): array => rclBooks())
        ->checkIfRecordIsSelectableUsing(fn (array $record): bool => $record['shelf'] === 'north');

    expect($table->selectedKeys(Request::create('/books/archive', 'POST', ['mode' => 'explicit', 'records' => ['b1']])))
        ->toBe(['b1', 'b2', 'b3', 'b4', 'b5', 'b6', 'b7']);

    expect(fn () => rclSelectable(fn (array $keys): array => rclBooks())->maxSelectableRecords(3)
        ->selectedKeys(Request::create('/books/archive', 'POST', ['mode' => 'explicit', 'records' => ['b1']])))
        ->toThrow(LogicException::class, 'maxSelectableRecords');
});

it('refuses the same capabilities in a handler that the build refuses on the page', function () {
    $calls = 0;
    $grouped = rclTable(function () use (&$calls): array {
        $calls++;

        return rclBooks();
    })->groups([Group::make('shelf')])->selectCurrentPageOnly()->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]);

    expect(fn () => $grouped->selectedKeys(Request::create('/books/archive', 'POST', ['mode' => 'explicit', 'records' => ['b1']])))
        ->toThrow(LogicException::class, 'groups()')
        ->and($calls)->toBe(0);

});

it('resolves a crafted all-mode envelope on a closure table against its page, which is all it ever offered', function () {
    $unscoped = rclTable(rclApi())->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]);

    expect($unscoped->selectedKeys(Request::create('/books/archive', 'POST', ['mode' => 'all'])))
        ->toBe(['b1', 'b2', 'b3', 'b4', 'b5']);
});

it('names resolveSelectedRecordsUsing() when what it returns is not rows', function () {
    expect(fn () => rclSelectable(fn (array $keys): string => 'nope')
        ->selectedKeys(Request::create('/books/archive', 'POST', ['mode' => 'explicit', 'records' => ['b1']])))
        ->toThrow(InvalidArgumentException::class, 'resolveSelectedRecordsUsing()');
});

it('refuses resolveSelectedRecordsUsing() on a table no closure feeds, where nothing would call it', function () {
    $table = Table::make('static')
        ->records(rclBooks())
        ->columns([TextColumn::make('title')])
        ->resolveSelectedRecordsUsing(fn (array $keys): array => []);

    expect(fn () => rclProps($table))->toThrow(LogicException::class, 'resolveSelectedRecordsUsing()');
});

it('collapses rows sharing a key the way v5 re-keys them, the last one winning, in the render and the selection alike', function () {
    $table = rclTable(fn (): array => [['_key' => 'x', 'title' => 'First'], ['_key' => 'x', 'title' => 'Second'], ['_key' => 'y', 'title' => 'Third']])
        ->selectCurrentPageOnly()
        ->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]);

    expect(rclProps($table)['rows'])->toHaveCount(2)
        ->and(rclTitles(rclProps($table)))->toBe(['Second', 'Third'])
        ->and($table->selectedKeys(Request::create('/books/archive', 'POST', ['mode' => 'all'])))->toBe(['x', 'y']);
});

it('keys a row whose _key is not a scalar by its place in what the closure returned, in the render and the selection alike', function () {
    $table = rclTable(fn (int $page, int $recordsPerPage): LengthAwarePaginator => new LengthAwarePaginator(
        collect(range(1, 12))->map(fn (int $n): array => ['_key' => ['id' => $n], 'title' => 'T'.$n])->forPage($page, $recordsPerPage),
        12,
        $recordsPerPage,
        $page,
    ))->selectCurrentPageOnly()->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]);

    $rendered = array_column(rclProps($table, ['page' => '2'])['rows'], '_key');

    expect($rendered)->toBe(['5', '6', '7', '8', '9'])
        ->and($table->selectedKeys(Request::create('/books/archive?page=2', 'POST', ['mode' => 'all'])))->toBe($rendered);
});

it('runs the closure once per request however many resolvers a handler calls', function () {
    $calls = 0;
    $api = rclApi();

    $table = rclTable(function (?string $search, ?array $filters, int $page, int $recordsPerPage) use ($api, &$calls): LengthAwarePaginator {
        $calls++;

        return $api($search, $filters, null, null, $page, $recordsPerPage);
    })->selectCurrentPageOnly()->toolbarActions([BulkAction::make('Archive')->action('/books/archive')]);

    $request = Request::create('/books/archive', 'POST', ['mode' => 'explicit', 'records' => ['b1', 'b2']]);

    $table->selectedKeys($request);
    $table->reconcileSelection($request);

    expect($calls)->toBe(1);

    // A second request is a second read: the cache is the request's, not the table's.
    $table->selectedKeys(Request::create('/books/archive', 'POST', ['mode' => 'explicit', 'records' => ['b1']]));

    expect($calls)->toBe(2);
});

it('refuses to resolve select-all-matching on a closure table', function () {
    expect(fn () => rclSelectable()->matchingKeys(Request::create('/books')))->toThrow(LogicException::class, 'records()');
});

it('answers no filtered query for a closure table, which has none', function () {
    expect(rclTable(rclApi())->filteredQuery(Request::create('/books')))->toBeNull();
});

it('refuses record navigation on a closure table, which never holds the whole ordered set', function () {
    expect(fn () => rclTable(rclApi())->orderedKeys(Request::create('/books')))->toThrow(LogicException::class, 'records()')
        ->and(fn () => rclTable(rclApi())->recordNeighbours(Request::create('/books'), 'b1'))->toThrow(LogicException::class, 'records()');
});

it('applies a saved view to the state the closure receives', function () {
    $seen = null;

    $table = rclTable(function (?string $sortColumn, ?string $sortDirection) use (&$seen): array {
        $seen = [$sortColumn, $sortDirection];

        return [];
    })->savedViews([SavedView::make('newest', 'Newest')->parameters(['sort' => '-title'])]);

    $props = rclProps($table, ['view' => 'newest']);

    expect($seen)->toBe(['title', 'desc'])
        ->and($props['savedViews']['active'])->toBe('newest');
});

it('validates an inline edit against a row the handler fetched from the same source', function () {
    $table = rclTable(rclApi())->columns([
        TextColumn::make('title'),
        SelectColumn::make('shelf')->options(fn (array $record): array => $record['n'] <= 7 ? ['north' => 'North'] : ['south' => 'South'])->updateStateUsing('/books/{key}'),
    ]);

    $row = rclBooks()[0];

    expect($table->validateEdit('shelf', 'north', $row))->toBe('north')
        ->and(fn () => $table->validateEdit('shelf', 'south', $row))->toThrow(ValidationException::class);
});
