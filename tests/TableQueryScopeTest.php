<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

/**
 * THE SCOPING GUARANTEE (ADR-0038 Q4). A table's query() is frequently the
 * security boundary: the notifications reader starts from one notifiable's own
 * relation, a resource over a tenant scopes to that tenant, and a relation
 * manager is scoped to its parent. Everything the table then appends, search
 * and filters alike, must land INSIDE that constraint.
 *
 * A bare `orWhere` chain would not. `where(a)->orWhere(b)->orWhere(c)` compiles
 * to `a OR b OR c`, so a search on a scoped table would return every row
 * matching the term anywhere in the table. These pins exist so that cannot
 * regress into the appliers unnoticed, and each carries the positive control the
 * doctrine requires: the same term matching inside the scope, and the same row
 * being reachable when the scope is removed, so "absent" cannot pass by being
 * broken.
 */
class ScopedRow extends Model
{
    protected $table = 'scoped_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('scoped_rows', function (Blueprint $table): void {
        $table->id();
        $table->unsignedInteger('tenant_id');
        $table->string('name');
        $table->string('status');
        $table->string('archived_at')->nullable();
    });

    ScopedRow::insert([
        ['id' => 1, 'tenant_id' => 1, 'name' => 'Ada Lovelace', 'status' => 'active', 'archived_at' => null],
        ['id' => 2, 'tenant_id' => 1, 'name' => 'Grace Hopper', 'status' => 'archived', 'archived_at' => '2020-01-01 00:00:00'],
        ['id' => 3, 'tenant_id' => 2, 'name' => 'Adamant Ltd', 'status' => 'active', 'archived_at' => null],
        ['id' => 4, 'tenant_id' => 2, 'name' => 'Ada Byron', 'status' => 'archived', 'archived_at' => '2020-01-01 00:00:00'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('scoped_rows');
});

/**
 * @param  array<string, mixed>  $parameters
 * @return list<string>
 */
function scopedNames(Table $table, array $parameters = []): array
{
    $request = Request::create('/rows', 'GET', $parameters);
    app()->instance('request', $request);

    return array_column($table->toNode()['props']['rows'], 'name');
}

function scopedTable(?int $tenant): Table
{
    $query = ScopedRow::query()->orderBy('id');

    return Table::make('rows')
        ->query($tenant === null ? $query : $query->where('tenant_id', $tenant))
        ->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('status')->searchable(),
        ])
        ->deferFilters(false)
        ->filters([
            SelectFilter::make('status')->options(['active' => 'Active', 'archived' => 'Archived']),
            TernaryFilter::make('archived')->attribute('archived_at')->nullable(),
        ]);
}

it('keeps an active search inside the base query constraint', function () {
    // The leak this pins against: "Ada" matches rows in BOTH tenants, and the
    // table is scoped to one. A bare orWhere chain would return all three.
    expect(scopedNames(scopedTable(1), ['search' => 'Ada']))->toBe(['Ada Lovelace']);

    // Positive control 1: the term does match inside the scope, so the single
    // row above is a match rather than a search that quietly matched nothing.
    expect(scopedNames(scopedTable(1), ['search' => 'Lovelace']))->toBe(['Ada Lovelace']);

    // Positive control 2: the excluded rows exist and the term reaches them once
    // the scope is gone, so their absence above is the scope holding, not the
    // data missing.
    expect(scopedNames(scopedTable(null), ['search' => 'Ada']))
        ->toBe(['Ada Lovelace', 'Adamant Ltd', 'Ada Byron']);
});

it('groups the search OR set in SQL rather than chaining it onto the caller', function () {
    // The row pins above would also pass on an ungrouped chain if the data
    // happened to cooperate. This one reads the compiled SQL, and it is the
    // assertion the ADR-0038 mutation check kills.
    $request = Request::create('/rows', 'GET', ['search' => 'Ada']);
    $sql = scopedTable(1)->filteredQuery($request)->toRawSql();

    expect($sql)->toContain('where "tenant_id" = 1 and (')
        ->and($sql)->toContain('or "status" like')
        // And the constraint is not merely present somewhere: nothing may sit
        // between it and the group that could OR past it.
        ->and($sql)->not->toContain('or "tenant_id"');
});

it('keeps an applied filter inside the base query constraint', function () {
    expect(scopedNames(scopedTable(1), ['filter' => ['status' => ['value' => 'active']]]))->toBe(['Ada Lovelace']);

    // Positive control: the same filter reaches the other tenant's active row
    // once the scope is removed, so the filter is narrowing rather than failing.
    expect(scopedNames(scopedTable(null), ['filter' => ['status' => ['value' => 'active']]]))
        ->toBe(['Ada Lovelace', 'Adamant Ltd']);

    // A ternary maps to whereNull/whereNotNull, one clause each, which cannot
    // widen a constrained query either.
    expect(scopedNames(scopedTable(1), ['filter' => ['archived' => ['value' => '1']]]))->toBe(['Grace Hopper']);
    expect(scopedNames(scopedTable(null), ['filter' => ['archived' => ['value' => '1']]]))
        ->toBe(['Grace Hopper', 'Ada Byron']);
});

it('keeps a search and a filter together inside the base query constraint', function () {
    expect(scopedNames(scopedTable(1), ['search' => 'Ada', 'filter' => ['status' => ['value' => 'active']]]))
        ->toBe(['Ada Lovelace']);

    // Positive control: the pair matches more than one row when the scope allows.
    expect(scopedNames(scopedTable(null), ['search' => 'Ada', 'filter' => ['status' => ['value' => 'active']]]))
        ->toBe(['Ada Lovelace', 'Adamant Ltd']);
});

it('keeps the mode=all resolution inside the base query constraint', function () {
    // The ADR-0022 twin: a select-all-matching bulk action re-resolves through
    // filteredQuery(), so a leak here would hand a write path rows the reader was
    // never allowed to see. It shares the one applier, and this pins that it does.
    $request = Request::create('/rows', 'GET', ['search' => 'Ada']);

    expect(scopedTable(1)->matchingKeys($request))->toBe(['1']);

    // Positive control: the same call reaches the other rows unscoped.
    expect(scopedTable(null)->matchingKeys($request))->toBe(['1', '3', '4']);

    $filtered = Request::create('/rows', 'GET', ['filter' => ['status' => ['value' => 'active']]]);

    expect(scopedTable(1)->matchingKeys($filtered))->toBe(['1'])
        ->and(scopedTable(null)->matchingKeys($filtered))->toBe(['1', '3']);
});

it('keeps a multiple() filter inside the base query constraint', function () {
    // whereIn is a single clause, so it cannot escape; pinned anyway because the
    // comma URL convention means this path parses a list and could grow an OR.
    $table = fn (?int $tenant): Table => Table::make('rows')
        ->query($tenant === null
            ? ScopedRow::query()->orderBy('id')
            : ScopedRow::query()->orderBy('id')->where('tenant_id', $tenant))
        ->columns([TextColumn::make('name')])
        ->deferFilters(false)
        ->filters([
            SelectFilter::make('status')
                ->multiple()
                ->options(['active' => 'Active', 'archived' => 'Archived']),
        ]);

    expect(scopedNames($table(1), ['filter' => ['status' => ['values' => ['active', 'archived']]]]))
        ->toBe(['Ada Lovelace', 'Grace Hopper'])
        ->and(scopedNames($table(null), ['filter' => ['status' => ['values' => ['active', 'archived']]]]))
        ->toBe(['Ada Lovelace', 'Grace Hopper', 'Adamant Ltd', 'Ada Byron']);
});
