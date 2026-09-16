<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\RecordNavigation;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * ADR-0075: record-to-record navigation inside the table's filtered, ordered
 * set.
 *
 * The suite's spine is the D1 verdict: neighbours are anchored on the current
 * record's KEY and re-derived from where it now sits, never read off a stored
 * position. So the drift cases are the tests that matter most, and each one
 * mutates the set between two derivations rather than asserting a shape.
 */
class NavProject extends Model
{
    protected $table = 'nav_projects';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('nav_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->default('active');
    });
});

/**
 * Five projects whose NAME order interleaves the two statuses on purpose, so a
 * filtered navigation has an excluded record sitting between two included ones.
 * That is the positive control the whole feature rests on: with the filter
 * applied, Next from Alpha must reach Gamma and skip Beta.
 */
function navProjects(): void
{
    foreach ([
        ['name' => 'Alpha', 'status' => 'active'],
        ['name' => 'Beta', 'status' => 'archived'],
        ['name' => 'Gamma', 'status' => 'active'],
        ['name' => 'Delta', 'status' => 'archived'],
        ['name' => 'Epsilon', 'status' => 'active'],
    ] as $row) {
        NavProject::create($row);
    }
}

function navTable(): Table
{
    return Table::make('nav-projects')
        ->query(NavProject::query())
        ->columns([
            TextColumn::make('name')->label('Name')->sortable()->searchable(),
            TextColumn::make('status')->label('Status'),
        ])
        ->filters([
            SelectFilter::make('status')->options([
                'active' => 'Active',
                'archived' => 'Archived',
            ]),
        ])
        ->defaultSort('name');
}

function navKeyOf(string $name): string
{
    return (string) NavProject::where('name', $name)->sole()->getKey();
}

function navRequest(array $query = []): Request
{
    return Request::create('/nav', 'GET', $query);
}

it('orders the keys by the table\'s own resolved order across every page', function (): void {
    navProjects();

    $keys = navTable()->orderedKeys(navRequest());

    expect($keys)->toBe([
        navKeyOf('Alpha'),
        navKeyOf('Beta'),
        navKeyOf('Delta'),
        navKeyOf('Epsilon'),
        navKeyOf('Gamma'),
    ]);
});

it('applies the reader\'s sort rather than only the declared one', function (): void {
    navProjects();

    $keys = navTable()->orderedKeys(navRequest(['sort' => '-name']));

    expect($keys)->toBe([
        navKeyOf('Gamma'),
        navKeyOf('Epsilon'),
        navKeyOf('Delta'),
        navKeyOf('Beta'),
        navKeyOf('Alpha'),
    ]);
});

it('excludes a filtered-out record from the set and skips it as a neighbour', function (): void {
    navProjects();

    $filtered = ['filter' => ['status' => ['value' => 'active']]];

    // The positive control for the exclusion: Beta and Delta are ARCHIVED and
    // sit between the active rows by name, so a navigation that reached either
    // would be reading the unfiltered set.
    expect(navTable()->orderedKeys(navRequest($filtered)))->toBe([
        navKeyOf('Alpha'),
        navKeyOf('Epsilon'),
        navKeyOf('Gamma'),
    ]);

    $neighbours = navTable()->recordNeighbours(navRequest($filtered), navKeyOf('Alpha'));

    expect($neighbours)->not->toBeNull()
        // Epsilon, NOT Beta: Beta is the name-adjacent record the filter removes.
        ->and($neighbours['next'])->toBe(navKeyOf('Epsilon'))
        ->and($neighbours['previous'])->toBeNull()
        ->and($neighbours['position'])->toBe(1)
        ->and($neighbours['total'])->toBe(3);

    // And the same record UNFILTERED reaches Beta, which is what makes the
    // assertion above about the filter rather than about the ordering.
    $unfiltered = navTable()->recordNeighbours(navRequest(), navKeyOf('Alpha'));

    expect($unfiltered)->not->toBeNull()
        ->and($unfiltered['next'])->toBe(navKeyOf('Beta'))
        ->and($unfiltered['total'])->toBe(5);
});

it('reports both edges by omitting the neighbour rather than wrapping', function (): void {
    navProjects();

    $first = navTable()->recordNeighbours(navRequest(), navKeyOf('Alpha'));
    $last = navTable()->recordNeighbours(navRequest(), navKeyOf('Gamma'));

    expect($first)->not->toBeNull()
        ->and($first['previous'])->toBeNull()
        ->and($first['position'])->toBe(1)
        // The consumer WRAPS here (previous from the first goes to the last).
        // Oriel does not, and this is the assertion that says so.
        ->and($first['next'])->toBe(navKeyOf('Beta'));

    expect($last)->not->toBeNull()
        ->and($last['next'])->toBeNull()
        ->and($last['position'])->toBe(5)
        ->and($last['total'])->toBe(5);
});

it('reports a record that has left the set instead of guessing a neighbour', function (): void {
    navProjects();

    $gamma = navKeyOf('Gamma');

    // Positive control: inside the active filter it has neighbours.
    $active = ['filter' => ['status' => ['value' => 'active']]];
    expect(navTable()->recordNeighbours(navRequest($active), $gamma))->not->toBeNull();

    // And under a filter that excludes it, the answer is null rather than the
    // record that happens to sit at its old position.
    $archived = ['filter' => ['status' => ['value' => 'archived']]];
    expect(navTable()->recordNeighbours(navRequest($archived), $gamma))->toBeNull();
});

it('re-derives a neighbour after an INSERT rather than repeating the current record', function (): void {
    navProjects();

    $gamma = navKeyOf('Gamma');
    $before = navTable()->recordNeighbours(navRequest(), $gamma);

    expect($before)->not->toBeNull()
        ->and($before['position'])->toBe(5)
        ->and($before['previous'])->toBe(navKeyOf('Epsilon'));

    // A record inserted BEFORE the current one in the order. A stored offset
    // would now point one place short and hand back Epsilon again; the key
    // anchor moves the position and keeps the neighbour correct.
    NavProject::create(['name' => 'Bravo', 'status' => 'active']);

    $after = navTable()->recordNeighbours(navRequest(), $gamma);

    expect($after)->not->toBeNull()
        ->and($after['position'])->toBe(6)
        ->and($after['total'])->toBe(6)
        ->and($after['previous'])->toBe(navKeyOf('Epsilon'))
        ->and($after['next'])->toBeNull();
});

it('re-derives a neighbour after a DELETE rather than skipping one', function (): void {
    navProjects();

    $epsilon = navKeyOf('Epsilon');
    $gamma = navKeyOf('Gamma');

    $before = navTable()->recordNeighbours(navRequest(), $epsilon);
    expect($before)->not->toBeNull()->and($before['position'])->toBe(4);

    // Delta sits immediately BEFORE Epsilon by name. Removing it shifts every
    // later position down by one; a stored offset would then skip Gamma.
    NavProject::where('name', 'Delta')->delete();

    $after = navTable()->recordNeighbours(navRequest(), $epsilon);

    expect($after)->not->toBeNull()
        ->and($after['position'])->toBe(3)
        ->and($after['previous'])->toBe(navKeyOf('Beta'))
        ->and($after['next'])->toBe($gamma);
});

it('re-derives neighbours in the new order after a RE-SORT', function (): void {
    navProjects();

    $delta = navKeyOf('Delta');

    $ascending = navTable()->recordNeighbours(navRequest(['sort' => 'name']), $delta);
    $descending = navTable()->recordNeighbours(navRequest(['sort' => '-name']), $delta);

    expect($ascending)->not->toBeNull()
        ->and($ascending['previous'])->toBe(navKeyOf('Beta'))
        ->and($ascending['next'])->toBe(navKeyOf('Epsilon'))
        ->and($ascending['position'])->toBe(3);

    // The mirror, which is what a stored offset could not express at all: the
    // same record, the same set, both neighbours swapped and the position
    // counted from the other end.
    expect($descending)->not->toBeNull()
        ->and($descending['previous'])->toBe(navKeyOf('Epsilon'))
        ->and($descending['next'])->toBe(navKeyOf('Beta'))
        ->and($descending['position'])->toBe(3);
});

it('refuses to answer when the resolved order is not total', function (): void {
    navProjects();

    $table = Table::make('untotalled')
        ->query(NavProject::query())
        ->columns([TextColumn::make('status')->label('Status')->sortable()])
        ->defaultSort('status')
        ->defaultKeySort(false);

    expect(fn (): array => $table->orderedKeys(navRequest()))
        ->toThrow(LogicException::class, 'TOTAL order');

    // Positive control: the same table with the tiebreaker left alone answers,
    // so the refusal is about the order and not about the table.
    $total = Table::make('totalled')
        ->query(NavProject::query())
        ->columns([TextColumn::make('status')->label('Status')->sortable()])
        ->defaultSort('status');

    expect($total->orderedKeys(navRequest()))->toHaveCount(5);
});

it('navigates a records() source in the author\'s document order', function (): void {
    $table = Table::make('crew')
        ->columns([TextColumn::make('name')->label('Name')])
        ->records([
            ['_key' => 'a', 'name' => 'Ada'],
            ['_key' => 'b', 'name' => 'Grace'],
            ['_key' => 'c', 'name' => 'Katherine'],
        ]);

    expect($table->orderedKeys(navRequest()))->toBe(['a', 'b', 'c']);

    $middle = $table->recordNeighbours(navRequest(), 'b');

    expect($middle)->toBe([
        'previous' => 'a',
        'next' => 'c',
        'position' => 2,
        'total' => 3,
    ]);
});

it('ignores request state on a records() source, matching what its rows render', function (): void {
    $table = Table::make('crew')
        ->columns([TextColumn::make('name')->label('Name')->searchable()])
        ->records([
            ['_key' => 'a', 'name' => 'Ada'],
            ['_key' => 'b', 'name' => 'Grace'],
        ]);

    // serializeRecords() never consults the request (ADR-0011 D2), so the rows
    // a reader saw are the whole array; navigation moves through that same set
    // or Next would jump over a row plainly on screen.
    expect($table->orderedKeys(navRequest(['search' => 'Ada'])))->toBe(['a', 'b']);
});

it('draws neither neighbour and states why when the record has left the set', function (): void {
    navProjects();

    $node = RecordNavigation::make()
        ->table(navTable())
        ->record('99999')
        ->url('/projects/{key}');

    $props = $node->toNode()['props'];

    expect($props)->toHaveKey('stale')
        ->and($props['stale'])->toBeTrue()
        ->and($props)->not->toHaveKey('previousUrl')
        ->and($props)->not->toHaveKey('nextUrl')
        ->and($props)->not->toHaveKey('position')
        ->and($props['labels']['stale'])->toBe('This record is no longer in the list you came from.');
});

it('resolves a neighbour url through a closure with the neighbour\'s key', function (): void {
    navProjects();

    $node = RecordNavigation::make()
        ->table(navTable())
        ->record(navKeyOf('Beta'))
        ->url(fn (string $key): string => "/projects/{$key}/edit");

    $props = $node->toNode()['props'];

    // The neighbour url carries this table's own state onto every step, so a
    // second Next walks the same order the first did. Without it the reader
    // silently changes sets after one navigation.
    expect($props['previousUrl'])->toStartWith('/projects/'.navKeyOf('Alpha').'/edit?')
        ->and($props['previousUrl'])->toContain('sort=name')
        ->and($props['nextUrl'])->toStartWith('/projects/'.navKeyOf('Delta').'/edit?')
        ->and($props['nextUrl'])->toContain('sort=name');
});

it('carries the state onto EVERY neighbour url, not only the first step', function (): void {
    navProjects();

    $filtered = ['filter' => ['status' => ['value' => 'active']], 'sort' => 'name'];

    $node = RecordNavigation::make()
        ->table(navTable())
        ->record(navKeyOf('Epsilon'))
        ->url(fn (string $key): string => "/projects/{$key}/edit");

    app()->instance('request', navRequest($filtered));

    $props = $node->toNode()['props'];

    // Both sides carry the FILTER as well as the sort. A neighbour url that
    // dropped it would land on a page whose set is the whole table, so the
    // reader's next step would move through a different order and the position
    // readout would jump. That is a break the author cannot see, which is why
    // the node does this rather than the url() closure.
    foreach (['previousUrl', 'nextUrl'] as $side) {
        expect($props[$side])->toContain('sort=name')
            ->and(urldecode((string) $props[$side]))->toContain('filter[status][value]=active');
    }
});

it('refuses an incomplete record navigation at serialization', function (): void {
    expect(fn (): array => RecordNavigation::make()->toNode())
        ->toThrow(LogicException::class, 'call table()');

    expect(fn (): array => RecordNavigation::make()->table(navTable())->toNode())
        ->toThrow(LogicException::class, 'call record()');

    expect(fn (): array => RecordNavigation::make()->table(navTable())->record('1')->toNode())
        ->toThrow(LogicException::class, 'call url()');
});

it('refuses a url literal carrying a placeholder other than the key', function (): void {
    expect(fn (): RecordNavigation => RecordNavigation::make()->url('/projects/{id}'))
        ->toThrow(InvalidArgumentException::class);
});

it('carries the table\'s logical query string on a record url only when asked', function (): void {
    NavProject::create(['name' => 'Apollo', 'status' => 'active']);

    $request = Request::create('/projects', 'GET', ['sort' => '-name', 'search' => 'Apo']);

    $bare = Table::make('bare')
        ->query(NavProject::query())
        ->columns([TextColumn::make('name')->label('Name')->sortable()->searchable()])
        ->recordUrl('/projects/{key}');

    $carrying = Table::make('carrying')
        ->query(NavProject::query())
        ->columns([TextColumn::make('name')->label('Name')->sortable()->searchable()])
        ->recordUrl('/projects/{key}')
        ->recordUrlCarriesState();

    $bareUrl = navFirstRowUrl($bare, $request);
    $carryingUrl = navFirstRowUrl($carrying, $request);

    expect($bareUrl)->not->toContain('?')
        ->and($carryingUrl)->toContain('sort=-name')
        ->and($carryingUrl)->toContain('search=Apo')
        // Neither WINDOW parameter rides. The set a neighbour comes from spans
        // every page and does not care how many rows a page shows, so both
        // would describe a window rather than a set. Asserted on the PARSED
        // parameters rather than the text, since `per_page` contains "page=" as
        // a substring and a text assertion cannot tell the two apart.
        ->and(navQueryOf($carryingUrl))->not->toHaveKey('page')
        ->and(navQueryOf($carryingUrl))->not->toHaveKey('per_page')
        // The positive control for both suppressions: the families that DO
        // describe the set are all present on the same url.
        ->and(navQueryOf($carryingUrl))->toHaveKeys(['sort', 'search']);
});

it('carries nothing onto a records() neighbour url, because that source has no request state', function (): void {
    $table = Table::make('crew')
        ->columns([TextColumn::make('name')->label('Name')])
        ->records([
            ['_key' => 'a', 'name' => 'Ada'],
            ['_key' => 'b', 'name' => 'Grace'],
        ]);

    $props = RecordNavigation::make()
        ->table($table)
        ->record('a')
        ->url('/crew/{key}')
        ->toNode()['props'];

    // A records() source never consults the request (ADR-0011 D2), so it HAS no
    // state; carrying one would claim something its own rows do not reflect.
    expect($props['nextUrl'])->toBe('/crew/b');

    // The positive control for that suppression: a query() table on the same
    // call DOES carry, so "nothing appended" is this source's own property
    // rather than a broken appender.
    navProjects();

    $carried = RecordNavigation::make()
        ->table(navTable())
        ->record(navKeyOf('Alpha'))
        ->url('/projects/{key}')
        ->toNode()['props'];

    expect($carried['nextUrl'])->toContain('?');
});

it('namespaces the carried state under the table\'s query string identifier', function (): void {
    NavProject::create(['name' => 'Apollo', 'status' => 'active']);

    $table = Table::make('carrying-namespaced')
        ->query(NavProject::query())
        ->columns([TextColumn::make('name')->label('Name')->sortable()])
        ->queryStringIdentifier('projects')
        ->recordUrl('/projects/{key}')
        ->recordUrlCarriesState();

    $url = navFirstRowUrl($table, Request::create('/projects', 'GET', ['projects' => ['sort' => '-name']]));

    expect(urldecode($url))->toContain('projects[sort]=-name');
});

/** The `_url` the table reserved on its first serialized row. */
function navFirstRowUrl(Table $table, Request $request): string
{
    app()->instance('request', $request);

    $rows = $table->toNode()['props']['rows'];

    return is_string($rows[0]['_url'] ?? null) ? $rows[0]['_url'] : '';
}

// The interplay pins. Each is a place where something else already decides what
// the set IS, and navigation has to agree with it rather than compute a second
// answer.

it('resolves the set a SAVED VIEW defines, because the expansion is upstream of it', function (): void {
    navProjects();

    $table = navTable()->savedViews([
        SavedView::make('active', 'Active only')->parameters([
            'sort' => 'name',
            'filter' => ['status' => ['value' => 'active']],
        ]),
    ]);

    // `?view=` expands inside tableState(), the ONE state read (ADR-0069 D1), and
    // orderedKeys() goes through it, so navigation sees the expanded families
    // without knowing a view was involved. No second code path to keep in step.
    $keys = $table->orderedKeys(navRequest(['view' => 'active']));

    expect($keys)->toBe([
        navKeyOf('Alpha'),
        navKeyOf('Epsilon'),
        navKeyOf('Gamma'),
    ]);

    $neighbours = $table->recordNeighbours(navRequest(['view' => 'active']), navKeyOf('Alpha'));

    expect($neighbours)->not->toBeNull()
        ->and($neighbours['next'])->toBe(navKeyOf('Epsilon'))
        ->and($neighbours['total'])->toBe(3);

    // The positive control: the same table with no view sees all five, so the
    // narrowing above is the view and not the table.
    expect($table->orderedKeys(navRequest()))->toHaveCount(5);
});

it('spans every page, because a set is not a window', function (): void {
    navProjects();

    // PAGINATION is deliberately not applied. A reader on page 1 of a two-page
    // set still has a Next that reaches page 2's first record, which is the
    // whole point of the capability.
    $table = navTable()->defaultPaginationPageOption(2);

    expect($table->orderedKeys(navRequest(['page' => '1'])))->toHaveCount(5);

    $neighbours = $table->recordNeighbours(navRequest(['page' => '1']), navKeyOf('Delta'));

    expect($neighbours)->not->toBeNull()
        // Delta is third of five, so on a two-per-page table it is the first row
        // of page 2 and its previous neighbour is the last row of page 1.
        ->and($neighbours['position'])->toBe(3)
        ->and($neighbours['previous'])->toBe(navKeyOf('Beta'))
        ->and($neighbours['next'])->toBe(navKeyOf('Epsilon'));
});

it('follows the GROUPED order, so Next stays inside the run the reader sees', function (): void {
    navProjects();

    // Grouping's clause LEADS the order (ADR-0058 D3), so a grouped table's
    // "next" is the next row within the group and then the first of the next
    // group. Navigation reads the same composition the rows were rendered with.
    $table = navTable()
        ->groups([Group::make('status')])
        ->defaultGroup('status');

    $keys = $table->orderedKeys(navRequest());

    expect($keys)->toBe([
        // status ASC groups `active` first ("active" precedes "archived"), and
        // the reader's name order applies WITHIN each group rather than across
        // the table, which is the only reading that keeps a group contiguous.
        navKeyOf('Alpha'),
        navKeyOf('Epsilon'),
        navKeyOf('Gamma'),
        navKeyOf('Beta'),
        navKeyOf('Delta'),
    ]);

    // And the neighbour AT a group boundary crosses into the next group rather
    // than stopping, because the set is the table's and not the group's.
    $boundary = $table->recordNeighbours(navRequest(), navKeyOf('Gamma'));

    expect($boundary)->not->toBeNull()
        ->and($boundary['next'])->toBe(navKeyOf('Beta'))
        ->and($boundary['position'])->toBe(3);
});

/** The parsed query parameters of a url, for asserting on keys not substrings. */
function navQueryOf(string $url): array
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query;
}

/**
 * THE TRUTH ASSERTION for the transfer cost, and it is a measurement rather
 * than an assertion about shape.
 *
 * ADR-0075:67 priced this feature as "O(N) in the reader's position ... (M) [in]
 * transferred scalars". That was false from the day it shipped and nothing could
 * see it: `orderedKeys()` reaches `pluckRowKeys()`, which takes no limit, so a
 * record page transferred EVERY matching key on every render and was bounded by
 * the SET rather than by the reader's position. Every existing test in this file
 * asserts the ANSWER, which was always right, so the suite was green on a
 * statement the record did not make.
 *
 * What makes this catch it is that it counts the rows the database actually
 * hands back, at two different set sizes. A transfer bounded by the set grows
 * with the set; a transfer bounded by nothing does not.
 *
 * @return list<int> one row count per query the closure ran
 */
function navQueryRowCounts(callable $work): array
{
    $captured = [];

    DB::listen(static function (QueryExecuted $query) use (&$captured): void {
        $captured[] = $query;
    });

    $work();

    $counts = [];

    foreach ($captured as $query) {
        // Re-running each captured statement is what turns "one query" into a
        // measurement of TRANSFER: a single query that returns the whole set is
        // exactly the shape this pins, and a query count alone would pass on it.
        $counts[] = count(DB::select($query->sql, $query->bindings));
    }

    return $counts;
}

it('transfers a bounded number of rows however large the matching set is', function (): void {
    navProjects();

    $small = navQueryRowCounts(static fn (): mixed => navTable()->recordNeighbours(navRequest(), navKeyOf('Gamma')));

    // Twenty-five more rows, so the matching set is six times the size while the
    // question asked of it is identical.
    foreach (range(1, 25) as $index) {
        NavProject::create(['name' => sprintf('Zeta %02d', $index), 'status' => 'active']);
    }

    $large = navQueryRowCounts(static fn (): mixed => navTable()->recordNeighbours(navRequest(), navKeyOf('Gamma')));

    // The positive control: the work really did run queries, so a pass cannot
    // come from having measured nothing.
    expect($small)->not->toBeEmpty()->and($large)->not->toBeEmpty();

    // The measurement. Under the transfer this replaced these were 5 and 30.
    expect(max($small))->toBe(1)
        ->and(max($large))->toBe(1);
});

it('still answers the same neighbours, position and total through the bounded path', function (): void {
    navProjects();

    // The answer is the other half of the claim: a bounded transfer that got the
    // neighbour wrong would pass the measurement above and be worse than what it
    // replaced. Alpha, Beta, Delta, Epsilon, Gamma is the name order.
    expect(navTable()->recordNeighbours(navRequest(), navKeyOf('Delta')))->toBe([
        'previous' => navKeyOf('Beta'),
        'next' => navKeyOf('Epsilon'),
        'position' => 3,
        'total' => 5,
    ]);

    // Both edges, since a window function's first and last rows are where LAG
    // and LEAD answer null and an off-by-one would hide in the middle.
    expect(navTable()->recordNeighbours(navRequest(), navKeyOf('Alpha')))->toBe([
        'previous' => null,
        'next' => navKeyOf('Beta'),
        'position' => 1,
        'total' => 5,
    ]);

    expect(navTable()->recordNeighbours(navRequest(), navKeyOf('Gamma')))->toBe([
        'previous' => navKeyOf('Epsilon'),
        'next' => null,
        'position' => 5,
        'total' => 5,
    ]);
});
