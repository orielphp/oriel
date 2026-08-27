<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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
