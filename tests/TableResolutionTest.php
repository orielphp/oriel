<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * A real model on an in-memory sqlite table, so the ADR-0022 D2 resolution API's
 * query path executes against a genuine builder rather than a mock.
 */
class ResolutionUser extends Model
{
    protected $table = 'resolution_users';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('resolution_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('role');
    });

    ResolutionUser::insert([
        ['name' => 'Ada Lovelace', 'role' => 'admin'],
        ['name' => 'Grace Hopper', 'role' => 'member'],
        ['name' => 'Katherine Johnson', 'role' => 'member'],
        ['name' => 'Adele Goldberg', 'role' => 'member'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('resolution_users');
});

/** The query-path table under test: searchable name, a role filter. */
function resolutionQueryTable(): Table
{
    return Table::make('users')
        ->query(ResolutionUser::query())
        ->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('role'),
        ])
        ->filters([
            SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member']),
        ]);
}

/** The array-path twin, same columns and filter, so both paths are comparable. */
function resolutionRecordsTable(): Table
{
    return Table::make('users')
        ->records([
            ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'admin'],
            ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'member'],
            ['_key' => '3', 'name' => 'Katherine Johnson', 'role' => 'member'],
            ['_key' => '4', 'name' => 'Adele Goldberg', 'role' => 'member'],
        ])
        ->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('role'),
        ])
        ->filters([
            SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member']),
        ]);
}

function requestWith(array $query): Request
{
    return Request::create('/users', 'GET', $query);
}

it('applies a filter to the resolved matching set (query path)', function () {
    $keys = resolutionQueryTable()->matchingKeys(requestWith(['filter' => ['role' => ['value' => 'member']]]));

    expect($keys)->toHaveCount(3);
});

it('applies search to the resolved matching set (query path)', function () {
    $keys = resolutionQueryTable()->matchingKeys(requestWith(['search' => 'ada']));

    // Only "Ada Lovelace" contains "ada"; "Adele Goldberg" does not.
    expect($keys)->toHaveCount(1);
});

it('ignores sort and pagination parameters in the resolved set (query path)', function () {
    // page and per_page would slice a rendered table to one row; resolution
    // returns every matching key regardless (ADR-0022 D2).
    $keys = resolutionQueryTable()->matchingKeys(requestWith([
        'sort' => '-name',
        'page' => '2',
        'per_page' => '1',
    ]));

    expect($keys)->toHaveCount(4);
});

it('ignores a non-whitelisted filter parameter during resolution (query path)', function () {
    // A filter key that names no declared filter is dropped, so it cannot narrow
    // the set (ADR-0022 D5, D7 security pin).
    $keys = resolutionQueryTable()->matchingKeys(requestWith(['filter' => ['secret' => ['value' => 'x']]]));

    expect($keys)->toHaveCount(4);
});

it('ignores an undeclared option value during resolution (query path)', function () {
    // A declared filter with an undeclared value resolves as if absent, not as an
    // empty result (ADR-0022 D5, D7 security pin).
    $keys = resolutionQueryTable()->matchingKeys(requestWith(['filter' => ['role' => ['value' => 'hacker']]]));

    expect($keys)->toHaveCount(4);
});

it('returns a chunk-friendly builder that matches the keys convenience (query path)', function () {
    $request = requestWith(['filter' => ['role' => ['value' => 'member']]]);
    $table = resolutionQueryTable();

    $builder = $table->filteredQuery($request);
    $fromBuilder = $builder->pluck('id')->map(static fn ($id): string => (string) $id)->sort()->values()->all();
    $fromConvenience = collect($table->matchingKeys($request))->sort()->values()->all();

    expect($builder)->not->toBeNull()
        ->and($fromConvenience)->toBe($fromBuilder)
        ->and($fromConvenience)->toHaveCount(3);
});

it('returns null from filteredQuery for a records() source', function () {
    expect(resolutionRecordsTable()->filteredQuery(requestWith([])))->toBeNull();
});

it('applies a filter to the resolved matching set (array path)', function () {
    $keys = resolutionRecordsTable()->matchingKeys(requestWith(['filter' => ['role' => ['value' => 'member']]]));

    expect($keys)->toBe(['2', '3', '4']);
});

it('applies search to the resolved matching set (array path)', function () {
    $keys = resolutionRecordsTable()->matchingKeys(requestWith(['search' => 'ada']));

    expect($keys)->toBe(['1']);
});

it('ignores sort and pagination parameters in the resolved set (array path)', function () {
    $keys = resolutionRecordsTable()->matchingKeys(requestWith([
        'sort' => '-name',
        'page' => '2',
        'per_page' => '1',
    ]));

    expect($keys)->toBe(['1', '2', '3', '4']);
});

it('enforces both filter whitelists during resolution (array path)', function () {
    $undeclaredKey = resolutionRecordsTable()->matchingKeys(requestWith(['filter' => ['secret' => ['value' => 'x']]]));
    $undeclaredValue = resolutionRecordsTable()->matchingKeys(requestWith(['filter' => ['role' => ['value' => 'hacker']]]));

    expect($undeclaredKey)->toHaveCount(4)
        ->and($undeclaredValue)->toHaveCount(4);
});
