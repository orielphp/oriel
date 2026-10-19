<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * `Table::selectedQuery()` is selectedKeys()' twin for a handler that updates or streams the
 * selection instead of listing it. Every case here asserts the rows the query holds, so a query
 * that trusted the claim, or the exception list, or ignored a gate, fails against its twin.
 */
class QueriedProject extends Model
{
    protected $table = 'queried_projects';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('queried_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status');
        $table->boolean('locked')->default(false);
    });

    QueriedProject::insert([
        ['name' => 'Apollo', 'status' => 'active', 'locked' => false],
        ['name' => 'Borealis', 'status' => 'archived', 'locked' => false],
        ['name' => 'Cassini', 'status' => 'active', 'locked' => false],
        ['name' => 'Dragonfly', 'status' => 'active', 'locked' => true],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('queried_projects');
});

function queriedTable(): Table
{
    return Table::make('projects')
        ->query(QueriedProject::query())
        ->columns([TextColumn::make('name')->searchable(), TextColumn::make('status')])
        ->filters([SelectFilter::make('status')->options(['active' => 'Active', 'archived' => 'Archived'])])
        ->toolbarActions([BulkAction::make('Archive selected')->action('/projects/archive')]);
}

/** @return list<string> */
function queriedNames(?Builder $query): array
{
    return $query?->orderBy('id')->pluck('name')->all() ?? [];
}

function queriedRequest(string $query): Request
{
    return Request::create('/projects/archive?'.$query, 'POST');
}

it('holds exactly the claimed rows in explicit mode', function (): void {
    expect(queriedNames(queriedTable()->selectedQuery(queriedRequest('mode=explicit&records[]=1&records[]=3'))))
        ->toBe(['Apollo', 'Cassini']);
});

it('holds an explicit claim to the filters and the search, as selectedKeys() does', function (): void {
    expect(queriedNames(queriedTable()->selectedQuery(queriedRequest('mode=explicit&records[]=1&records[]=2&filter[status][value]=archived'))))
        ->toBe(['Borealis'])
        ->and(queriedNames(queriedTable()->selectedQuery(queriedRequest('mode=explicit&records[]=1&records[]=3&search=cass'))))
        ->toBe(['Cassini']);
});

it('is every matching row in all mode, less the exception list, without listing the keys first', function (): void {
    $query = queriedTable()->selectedQuery(queriedRequest('mode=all&deselected[]=2'));

    expect(queriedNames($query))->toBe(['Apollo', 'Cassini', 'Dragonfly'])
        ->and($query?->toSql())->toContain('not in')
        ->and(queriedNames(queriedTable()->selectedQuery(queriedRequest('mode=all'))))->toBe(['Apollo', 'Borealis', 'Cassini', 'Dragonfly']);
});

it('narrows all mode by the reader\'s search and filters', function (): void {
    expect(queriedNames(queriedTable()->selectedQuery(queriedRequest('mode=all&filter[status][value]=active&deselected[]=3'))))
        ->toBe(['Apollo', 'Dragonfly'])
        ->and(queriedNames(queriedTable()->selectedQuery(queriedRequest('mode=all&search=bor'))))
        ->toBe(['Borealis']);
});

it('keeps the reader\'s held keys outside the filter when deselectAllRecordsWhenFiltered() is off', function (): void {
    $table = fn (): Table => queriedTable()->deselectAllRecordsWhenFiltered(false);

    expect(queriedNames($table()->selectedQuery(queriedRequest('mode=all&filter[status][value]=archived&deselected[]=1'))))
        ->toBe(['Borealis', 'Cassini', 'Dragonfly'])
        // The positive control: with the flag on, the same envelope stays inside the filter.
        ->and(queriedNames(queriedTable()->selectedQuery(queriedRequest('mode=all&filter[status][value]=archived&deselected[]=1'))))
        ->toBe(['Borealis']);
});

it('resolves a selectability predicate through the keys, since the predicate cannot ride a builder', function (): void {
    $table = fn (): Table => queriedTable()->checkIfRecordIsSelectableUsing(fn (QueriedProject $project): bool => ! $project->locked);

    expect(queriedNames($table()->selectedQuery(queriedRequest('mode=all&deselected[]=2'))))->toBe(['Apollo', 'Cassini'])
        ->and(queriedNames($table()->selectedQuery(queriedRequest('mode=explicit&records[]=1&records[]=4'))))->toBe(['Apollo']);
});

it('refuses an all-mode query that matches more than the cap, as filteredQuery() does', function (): void {
    $capped = fn (): Table => queriedTable()->maxSelectableRecords(3);

    expect(fn () => $capped()->selectedQuery(queriedRequest('mode=all')))
        ->toThrow(LogicException::class, 'This query matches 4 records and the table caps a selection at 3')
        ->and(queriedNames($capped()->selectedQuery(queriedRequest('mode=all&filter[status][value]=active'))))
        ->toBe(['Apollo', 'Cassini', 'Dragonfly']);
});

it('reads a missing mode as explicit, the narrower answer', function (): void {
    expect(queriedNames(queriedTable()->selectedQuery(queriedRequest('records[]=2'))))->toBe(['Borealis'])
        ->and(queriedNames(queriedTable()->selectedQuery(queriedRequest(''))))->toBe([]);
});

it('answers null for a source with no query, as filteredQuery() does', function (): void {
    $records = Table::make('projects')
        ->records([['_key' => '1', 'name' => 'Apollo']])
        ->columns([TextColumn::make('name')])
        ->toolbarActions([BulkAction::make('Archive')->action('/x')]);

    expect($records->selectedQuery(queriedRequest('mode=all')))->toBeNull()
        ->and($records->filteredQuery(queriedRequest('mode=all')))->toBeNull();
});
