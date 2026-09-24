<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The `'all'` page size and the v5-named pagination surface (ADR-0055 D2, D3).
 * A real model on sqlite, because `'all'` resolves to a COUNT of the filtered
 * query and the interesting failures (an empty table, a filtered total) are
 * about what that count returns.
 */
class PagedRow extends Model
{
    protected $table = 'paged_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('paged_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    PagedRow::insert([
        ['id' => 1, 'name' => 'keeper one'],
        ['id' => 2, 'name' => 'other two'],
        ['id' => 3, 'name' => 'other three'],
        ['id' => 4, 'name' => 'keeper four'],
        ['id' => 5, 'name' => 'other five'],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('paged_rows');
});

// ADR-0055 D2: the `'all'` page size. Every pin here reads the OPTION off the
// wire as well as the rows, because the two can disagree: a table that resolved
// 'all' into a row count and forgot to echo the option back would render every
// row while the reader's control read "10".
it('serves every matching row on one page when the reader chooses all', function () {
    $table = Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2, 'all'])
        ->columns([TextColumn::make('name')]);

    app()->instance('request', Request::create('/rows', 'GET', ['per_page' => 'all']));
    $props = $table->toNode()['props'];

    expect($props['rows'])->toHaveCount(5)
        ->and($props['pagination']['perPage'])->toBe('all')
        ->and($props['pagination']['lastPage'])->toBe(1)
        ->and($props['pagination']['total'])->toBe(5)
        ->and($props['pagination']['pageOptions'])->toBe([2, 'all']);
});

it('refuses an all the author never offered, exactly as it refuses any other undeclared size', function () {
    // The positive control for the pin above: the SAME request against a table
    // whose options omit 'all'. The clamp is what makes the option list the
    // bound, so this failing would take the D2 safety argument with it.
    $table = Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2])
        ->defaultPaginationPageOption(2)
        ->columns([TextColumn::make('name')]);

    app()->instance('request', Request::create('/rows', 'GET', ['per_page' => 'all']));
    $props = $table->toNode()['props'];

    expect($props['rows'])->toHaveCount(2)
        ->and($props['pagination']['perPage'])->toBe(2)
        ->and($props['pagination']['lastPage'])->toBe(3);
});

it('survives all on an empty table, which divides by the page size', function () {
    // A zero total would make the page size zero, and LengthAwarePaginator's
    // lastPage() divides by it. v5 has the same shape and no floor.
    PagedRow::query()->delete();

    $table = Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2, 'all'])
        ->columns([TextColumn::make('name')]);

    app()->instance('request', Request::create('/rows', 'GET', ['per_page' => 'all']));
    $props = $table->toNode()['props'];

    // `rows` is omitted at its empty default (canonical minimisation), so the
    // assertion is that serialization SURVIVED and reported an empty page.
    expect($props)->not->toHaveKey('rows')
        ->and($props['pagination']['total'])->toBe(0)
        ->and($props['pagination']['lastPage'])->toBe(1);
});

it('counts only the FILTERED rows when all is chosen', function () {
    $table = Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2, 'all'])
        ->columns([TextColumn::make('name')->searchable()]);

    app()->instance('request', Request::create('/rows', 'GET', ['per_page' => 'all', 'search' => 'keeper']));
    $props = $table->toNode()['props'];

    // "All" means all of what the reader is looking at, not all of the table.
    expect($props['rows'])->toHaveCount(2)
        ->and($props['pagination']['total'])->toBe(2);
});

// ---- ADR-0071: extremePaginationLinks() ----
//
// Pager chrome and nothing else: it changes no query, no bound, and no request
// the numbered pager could not already make. So what is pinned here is the wire
// shape and the two strings the controls need, plus the canonical minimisation
// that keeps every existing table's block byte-identical.

it('omits the extreme-links flag by default, which is v5s default too', function () {
    $props = Table::make('rows')
        ->query(PagedRow::query())
        ->columns([TextColumn::make('name')])
        ->toNode()['props'];

    expect($props['pagination'])->not->toHaveKey('extremeLinks');
});

it('carries the flag inside the pagination block, where the rest of the bar is described', function () {
    $props = Table::make('rows')
        ->query(PagedRow::query())
        ->columns([TextColumn::make('name')])
        ->extremePaginationLinks()
        ->toNode()['props'];

    expect($props['pagination']['extremeLinks'])->toBeTrue();
});

it('resolves a closure, as v5s own flag is closure-evaluatable', function () {
    $on = Table::make('rows')->query(PagedRow::query())->columns([TextColumn::make('name')])
        ->extremePaginationLinks(fn (): bool => true)->toNode()['props'];
    $off = Table::make('rows')->query(PagedRow::query())->columns([TextColumn::make('name')])
        ->extremePaginationLinks(fn (): bool => false)->toNode()['props'];

    expect($on['pagination']['extremeLinks'])->toBeTrue();
    expect($off['pagination'])->not->toHaveKey('extremeLinks');
});

it('ships the two labels only with the controls they name', function () {
    $with = Table::make('rows')->query(PagedRow::query())->columns([TextColumn::make('name')])
        ->extremePaginationLinks()->toNode()['props'];
    $without = Table::make('rows')->query(PagedRow::query())->columns([TextColumn::make('name')])
        ->toNode()['props'];

    expect($with['translations']['paginationFirst'])->toBe('First page');
    expect($with['translations']['paginationLast'])->toBe('Last page');
    // Unconditional would have added a key to every table fixture in the
    // repository for chrome almost no table asks for.
    expect($without['translations'])->not->toHaveKey('paginationFirst');
    expect($without['translations'])->not->toHaveKey('paginationLast');
});

it('keeps ONE pagination shape across both sources, so a static table carries the flag too', function () {
    $props = Table::make('rows')
        ->columns([TextColumn::make('name')])
        ->extremePaginationLinks()
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props'];

    expect($props['pagination']['extremeLinks'])->toBeTrue();
});

// ---------------------------------------------------------------------------
// ADR-0071 D2's `paginated(false)` (built by the ADR-0071 amendment). The wire
// answer is to OMIT the pagination block, and every pin below is therefore an
// ABSENCE with the positive control that produces it beside it.
// ---------------------------------------------------------------------------

it('omits the whole pagination block when the table paginates nothing', function () {
    $off = Table::make('rows')
        ->query(PagedRow::query())
        ->columns([TextColumn::make('name')])
        ->paginated(false)
        ->toNode()['props'];

    // The positive control: the same table, one call different. Without it,
    // "no pagination key" would pass just as happily on a serializer that had
    // stopped emitting the block for everyone.
    $on = Table::make('rows')
        ->query(PagedRow::query())
        ->columns([TextColumn::make('name')])
        ->toNode()['props'];

    expect($off)->not->toHaveKey('pagination')
        ->and($off['rows'])->toHaveCount(5)
        ->and($on)->toHaveKey('pagination')
        ->and($on['pagination']['total'])->toBe(5);
});

it('omits it on the records() source too, so both sources keep ONE shape here as well', function () {
    $off = Table::make('rows')
        ->columns([TextColumn::make('name')])
        ->paginated(false)
        ->records([['_key' => '1', 'name' => 'Ada'], ['_key' => '2', 'name' => 'Grace']])
        ->toNode()['props'];

    expect($off)->not->toHaveKey('pagination')
        ->and($off['rows'])->toHaveCount(2);
});

it('drops the six strings that describe a bar there is no longer any bar to draw', function () {
    $off = Table::make('rows')->query(PagedRow::query())->columns([TextColumn::make('name')])
        ->paginated(false)->toNode()['props'];
    $on = Table::make('rows')->query(PagedRow::query())->columns([TextColumn::make('name')])
        ->toNode()['props'];

    foreach (['perPage', 'perPageAll', 'paginationPrevious', 'paginationNext', 'paginationMore', 'paginationSummary'] as $key) {
        expect($on['translations'])->toHaveKey($key);
        expect($off['translations'] ?? [])->not->toHaveKey($key);
    }
});

it('ignores the page a reader claims, because there is no page to clamp', function () {
    app()->instance('request', Request::create('/rows', 'GET', ['page' => 3, 'per_page' => 2]));

    $props = Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2])
        ->columns([TextColumn::make('name')])
        ->paginated(false)
        ->toNode()['props'];

    // Every row, not page three of two, and no block echoing a page back.
    expect($props['rows'])->toHaveCount(5)
        ->and($props)->not->toHaveKey('pagination');
});

it('can never be disabled by the ARRAY form, which is v5s own quirk ported rather than dropped', function () {
    // v5 forwards an array to paginationPageOptions() and then hard-sets the
    // condition true (`Table/Concerns/CanPaginateRecords.php:62-72`, v5.7.6),
    // so this call is a page-size declaration wearing paginated()'s name and it
    // RE-ENABLES a table that had switched pagination off.
    $props = Table::make('rows')
        ->query(PagedRow::query())
        ->columns([TextColumn::make('name')])
        ->paginated(false)
        ->paginated([5, 10])
        ->toNode()['props'];

    expect($props)->toHaveKey('pagination')
        ->and($props['pagination']['pageOptions'])->toBe([5, 10]);
});

it('resolves a closure, so the decision can be a request-time one', function () {
    $props = Table::make('rows')
        ->query(PagedRow::query())
        ->columns([TextColumn::make('name')])
        ->paginated(fn (): bool => false)
        ->toNode()['props'];

    expect($props)->not->toHaveKey('pagination');
});

// The three interplay cells ADR-0071 D2 MEASURED rather than assumed, now
// pinned. Two were unaffected and one was the real branch.

it('leaves selection and its count language untouched, which was the measured answer', function () {
    $props = Table::make('rows')
        ->query(PagedRow::query())
        ->columns([TextColumn::make('name')])
        ->selectable()
        ->paginated(false)
        ->toNode()['props'];

    expect($props['selectable'])->toBeTrue()
        ->and($props['translations']['selectAllMatching'])->toBe('Select all :total')
        ->and($props['translations']['allSelected'])->toBe('All :total selected')
        ->and($props['translations']['selectPage'])->toBe('Select all on this page');
});

it('drops the PAGE summary row and re-heads the survivor as the total, the one real branch', function () {
    $off = Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2])
        ->defaultPaginationPageOption(2)
        ->columns([TextColumn::make('name'), TextColumn::make('id')->summarize(Count::make())])
        ->paginated(false)
        ->toNode()['props'];

    // The positive control, and it is the whole point of this pin: the SAME
    // table paginated at two carries both rows, page first.
    $on = Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2])
        ->defaultPaginationPageOption(2)
        ->columns([TextColumn::make('name'), TextColumn::make('id')->summarize(Count::make())])
        ->toNode()['props'];

    expect($on['summaries'])->toHaveCount(2)
        ->and($on['summaries'][0]['heading'])->toBe('This page')
        ->and($on['summaries'][1]['heading'])->toBe('Total')
        ->and($off['summaries'])->toHaveCount(1)
        ->and($off['summaries'][0]['heading'])->toBe('Total');
});

// ADR-0100 D2: the default page size. v5 derives an UNSET default (10 when it
// is offered, else the first option, `Table/Concerns/CanPaginateRecords.php:107-121`,
// v5.8.4), so a table that never names a default can never land outside its own
// options. An EXPLICIT default outside them is refused at build time, where v5
// silently falls back to the first option.
it('lands an unset default on the first option when ten is not offered, as v5 derives it', function () {
    $pagination = Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2, 4])
        ->columns([TextColumn::make('name')])
        ->toNode()['props']['pagination'];

    expect($pagination['perPage'])->toBe(2)
        ->and($pagination['pageOptions'])->toContain($pagination['perPage']);
});

it('lands an unset default on ten whenever ten is offered, wherever it sits in the list', function () {
    expect(Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([2, 10, 25])
        ->columns([TextColumn::make('name')])
        ->toNode()['props']['pagination']['perPage'])->toBe(10);
});

it('derives the unset default on the records() source too', function () {
    expect(Table::make('rows')
        ->records([['name' => 'a']])
        ->paginationPageOptions([15, 30, 50])
        ->columns([TextColumn::make('name')])
        ->toNode()['props']['pagination']['perPage'])->toBe(15);
});

it('refuses an explicit default the options do not offer, naming both', function () {
    Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([5])
        ->defaultPaginationPageOption(10)
        ->columns([TextColumn::make('name')])
        ->toNode();
})->throws(InvalidArgumentException::class, 'defaultPaginationPageOption(10)');

it('serves an explicit default the options do offer, the guard\'s positive control', function () {
    expect(Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([5, 20])
        ->defaultPaginationPageOption(20)
        ->columns([TextColumn::make('name')])
        ->toNode()['props']['pagination']['perPage'])->toBe(20);
});

it('stands the guard down on a table that paginates nothing, where no select is drawn', function () {
    expect(Table::make('rows')
        ->query(PagedRow::query())
        ->paginationPageOptions([5])
        ->defaultPaginationPageOption(10)
        ->paginated(false)
        ->columns([TextColumn::make('name')])
        ->toNode()['props'])->not->toHaveKey('pagination');
});
