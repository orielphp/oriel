<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * Table identity and query string namespacing (ADR-0037 T1).
 *
 * A real model on in-memory sqlite, because the claim under test is that two
 * tables resolving against ONE request produce two independent result sets. A
 * crafted array source never consults the request at all (ADR-0011 D2), so it
 * could not prove the thing that matters.
 */
class IdentityTask extends Model
{
    protected $table = 'identity_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('identity_tasks', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->string('status')->default('open');
    });

    IdentityTask::insert([
        ['id' => 1, 'title' => 'Alpha', 'status' => 'open'],
        ['id' => 2, 'title' => 'Bravo', 'status' => 'done'],
        ['id' => 3, 'title' => 'Charlie', 'status' => 'open'],
        ['id' => 4, 'title' => 'Delta', 'status' => 'done'],
        ['id' => 5, 'title' => 'Echo', 'status' => 'open'],
    ]);
});

/** @return array<string, mixed> The serialized props of a table. */
function identityProps(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return $table->toNode()['props'];
}

function identityTable(?string $identifier): Table
{
    $table = Table::make('tasks')
        ->query(IdentityTask::query())
        ->columns([
            TextColumn::make('title')->sortable()->searchable(),
            TextColumn::make('status'),
        ])
        ->filters([SelectFilter::make('status')->options(['open' => 'Open', 'done' => 'Done'])])
        ->defaultPaginationPageOption(2)
        ->paginationPageOptions([2, 3]);

    return $identifier === null ? $table : $table->queryStringIdentifier($identifier);
}

/**
 * The applied value of the table's one filter, or null when it did not apply.
 * The filters prop is a LIST of filter objects that carry `value` only once
 * applied, so absence is the honest "not applied".
 *
 * @param  array<string, mixed>  $props
 */
function appliedStatus(array $props): mixed
{
    return $props['filters'][0]['value'] ?? null;
}

// THE ADDITIVITY PROOF. A table that never asks for an identity must read the
// bare spatie keys exactly as it did before ADR-0037, so every table shipped
// before this change is untouched. This is the control for every test below.

it('reads bare parameters when no identity is declared', function () {
    $props = identityProps(
        identityTable(null),
        Request::create('/tasks?sort=-title&page=2&per_page=3&search=a&filter[status][value]=open'),
    );

    expect($props)->not->toHaveKey('queryStringIdentifier')
        ->and($props['sort'])->toBe(['column' => 'title', 'direction' => 'desc'])
        ->and($props['pagination']['perPage'])->toBe(3)
        ->and($props['search']['value'])->toBe('a')
        ->and(appliedStatus($props))->toBe(['value' => 'open']);
});

it('ignores the namespaced parameters of another table when it has no identity', function () {
    // The other half of additivity: a bare table must not START reading a
    // namespace just because one exists on the URL.
    $props = identityProps(
        identityTable(null),
        Request::create('/tasks?tasks[sort]=-title&tasks[per_page]=3'),
    );

    expect($props)->not->toHaveKey('sort')
        ->and($props['pagination']['perPage'])->toBe(2);
});

// The namespaced reads, one per parameter family.

it('emits the identity on the wire once declared', function () {
    expect(identityProps(identityTable('tasks'))['queryStringIdentifier'])->toBe('tasks');
});

it('reads every parameter family from under its own namespace', function () {
    // sort, per_page, search, filter. The page family narrows the result set,
    // so it gets its own test below rather than being asserted against a set
    // these filters have already shrunk to one page.
    $props = identityProps(
        identityTable('tasks'),
        Request::create('/p?tasks[sort]=-title&tasks[per_page]=3&tasks[search]=a&tasks[filter][status][value]=open'),
    );

    expect($props['sort'])->toBe(['column' => 'title', 'direction' => 'desc'])
        ->and($props['pagination']['perPage'])->toBe(3)
        ->and($props['search']['value'])->toBe('a')
        ->and(appliedStatus($props))->toBe(['value' => 'open'])
        // Both narrowings actually applied: open AND containing "a".
        ->and(array_column($props['rows'], 'title'))->toBe(['Charlie', 'Alpha']);
});

it('reads the page family from under its own namespace', function () {
    $props = identityProps(identityTable('tasks'), Request::create('/p?tasks[page]=3'));

    expect($props['pagination']['page'])->toBe(3)
        ->and($props['pagination']['lastPage'])->toBe(3)
        ->and(array_column($props['rows'], 'title'))->toBe(['Echo']);
});

it('ignores bare parameters once an identity is declared', function () {
    // A namespaced table reads ONLY its own namespace. Were it to fall back to
    // the bare keys, the parent table's sort would silently drive the nested
    // one, which is the exact collision the identity exists to prevent.
    $props = identityProps(
        identityTable('tasks'),
        Request::create('/p?sort=-title&per_page=3&search=a&filter[status][value]=open'),
    );

    expect($props)->not->toHaveKey('sort')
        ->and($props['pagination']['perPage'])->toBe(2)
        ->and($props['search'])->not->toHaveKey('value')
        ->and(appliedStatus($props))->toBeNull();
});

// THE INDEPENDENCE PROOF: two tables, one request, two results.

it('resolves two tables independently from one request', function () {
    $request = Request::create('/p?sort=-title&tasks[sort]=title&tasks[filter][status][value]=done');

    $parent = identityProps(identityTable(null), $request);
    $nested = identityProps(identityTable('tasks'), $request);

    expect($parent['sort'])->toBe(['column' => 'title', 'direction' => 'desc'])
        ->and(appliedStatus($parent))->toBeNull()
        ->and($nested['sort'])->toBe(['column' => 'title', 'direction' => 'asc'])
        ->and(appliedStatus($nested))->toBe(['value' => 'done'])
        // ...and the row sets actually differ, not merely the resolved state.
        ->and(array_column($parent['rows'], 'title'))->toBe(['Echo', 'Delta'])
        ->and(array_column($nested['rows'], 'title'))->toBe(['Bravo', 'Delta']);
});

it('paginates two namespaced tables independently', function () {
    $request = Request::create('/p?left[page]=2&right[page]=1');

    $left = identityProps(identityTable('left'), $request);
    $right = identityProps(identityTable('right'), $request);

    expect($left['pagination']['page'])->toBe(2)
        ->and($right['pagination']['page'])->toBe(1);
});

// ADR-0022: the mode=all ride-along must resolve against the table's OWN
// namespace, or a nested bulk action would act on the parent's filter.

it('resolves filteredQuery and matchingKeys from the table own namespace', function () {
    $request = Request::create('/p?filter[status][value]=open&tasks[filter][status][value]=done');

    expect(identityTable('tasks')->matchingKeys($request))->toBe(['2', '4'])
        ->and(identityTable(null)->matchingKeys($request))->toBe(['1', '3', '5'])
        ->and(identityTable('tasks')->filteredQuery($request)->count())->toBe(2);
});

it('ignores a foreign namespace in the ride-along', function () {
    // The ADR-0022 D5 boundary, extended: an undeclared namespace on the URL is
    // as inert as an undeclared filter key.
    $request = Request::create('/p?other[filter][status][value]=done');

    expect(identityTable('tasks')->matchingKeys($request))->toBe(['1', '2', '3', '4', '5']);
});

// Malformed and refused input.

it('reads a malformed namespace as no state rather than throwing', function () {
    // `?tasks=oops` puts a string where the reader expects an array. It is a
    // client-supplied value, so it is dropped exactly as an unwhitelisted sort
    // is, not raised.
    $props = identityProps(identityTable('tasks'), Request::create('/p?tasks=oops'));

    expect($props)->not->toHaveKey('sort')
        ->and($props['pagination']['page'])->toBe(1);
});

it('refuses an identifier that could not round-trip', function () {
    expect(fn () => identityTable(''))->toThrow(InvalidArgumentException::class, 'not usable')
        ->and(fn () => identityTable('tasks[nested]'))->toThrow(InvalidArgumentException::class, 'not usable');
});

it('restores the bare keys when the identity is set back to null', function () {
    $table = identityTable('tasks')->queryStringIdentifier(null);

    expect(identityProps($table, Request::create('/p?sort=-title'))['sort'])
        ->toBe(['column' => 'title', 'direction' => 'desc']);
});

it('keeps the whitelist under a namespace', function () {
    // ADR-0011 D3 is not weakened by namespacing: a non-sortable column is
    // still refused, it is just refused from under the identity.
    $props = identityProps(
        identityTable('tasks'),
        Request::create('/p?tasks[sort]=status&tasks[filter][status][value]=hacker'),
    );

    expect($props)->not->toHaveKey('sort')
        ->and(appliedStatus($props))->toBeNull();
});

// THE COLLISION GUARD (ADR-0037 amendment, 2026-07-26). ADR-0037 recorded this
// as unguardable because "the server never sees a page as a unit"; that is
// wrong for every table that reaches a browser, because a Page assembles
// content() into ONE Envelope and Envelope::toArray() walks the whole tree. Two
// identity-less tables in one envelope silently share every query string key,
// so paging one pages the other.

function collidingTable(string $id, ?string $identifier = null): Table
{
    $table = Table::make($id)->query(IdentityTask::query())->columns([TextColumn::make('title')->sortable()]);

    return $identifier === null ? $table : $table->queryStringIdentifier($identifier);
}

it('refuses two identity-less tables in one envelope, naming both', function () {
    $envelope = Envelope::make(Stack::make()->schema([
        collidingTable('projects'),
        collidingTable('tasks'),
    ]));

    expect(fn (): array => $envelope->toArray())
        ->toThrow(LogicException::class, '"projects" and "tasks"');
});

it('finds a colliding table at any depth, and names every one of them', function () {
    // The walk must reach through containers and named slots alike, since a
    // relation table's natural home is a Section or a Tab.
    $envelope = Envelope::make(Stack::make()->schema([
        collidingTable('projects'),
        Section::make('Tasks')->schema([collidingTable('tasks')]),
        Section::make('Notes')->slot('footer', [collidingTable('notes')]),
    ]));

    expect(fn (): array => $envelope->toArray())
        ->toThrow(LogicException::class, '"projects", "tasks" and "notes"');
});

it('allows one identity-less table beside an identified one', function () {
    // The shipped ADR-0037 shape: the parent table stays bare so every existing
    // bookmark keeps working, and the nested one is namespaced.
    $envelope = Envelope::make(Stack::make()->schema([
        collidingTable('projects'),
        collidingTable('tasks', 'tasks'),
    ]));

    expect($envelope->toArray()['schema']['children'])->toHaveCount(2);
});

it('allows two identified tables', function () {
    $envelope = Envelope::make(Stack::make()->schema([
        collidingTable('projects', 'projects'),
        collidingTable('tasks', 'tasks'),
    ]));

    expect($envelope->toArray()['schema']['children'])->toHaveCount(2);
});

it('ignores a table the envelope never serializes', function () {
    // Visibility runs BEFORE the guard by construction (it walks the produced
    // nodes, not the builders), so a hidden second table cannot collide with
    // the rendered one: it is not on the wire to collide.
    $envelope = Envelope::make(Stack::make()->schema([
        collidingTable('projects'),
        collidingTable('tasks')->hidden(),
    ]));

    expect($envelope->toArray()['schema']['children'])->toHaveCount(1);
});

it('leaves a table serialized outside an envelope entirely alone', function () {
    // The positive control for the guard's honest limit: the check is
    // envelope-level, so a bare toNode() (or two of them, in two separate
    // Inertia props) is unaffected. Stated rather than claimed as coverage.
    expect(collidingTable('projects')->toNode()['props']['id'])->toBe('projects')
        ->and(collidingTable('tasks')->toNode()['props']['id'])->toBe('tasks');
});
