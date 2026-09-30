<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Symfony\Component\HttpKernel\Exception\HttpException;

/*
 * A claimed key list and a search term are bounded before they reach a query (audit L14): past the
 * bound the request is refused with a 413, not turned into a 500 by the database's own limits.
 */
class BoundRow extends Model
{
    protected $table = 'bound_rows';

    protected $guarded = [];

    public $timestamps = false;
}

function boundTable(): Table
{
    return Table::make('rows')
        ->query(BoundRow::query())
        ->reorderable('position')
        ->reorderUsing('/rows/reorder', 'patch')
        ->columns([TextColumn::make('name')->searchable()]);
}

/** @return list<string> */
function boundKeys(int $count): array
{
    return array_map(strval(...), range(1, $count));
}

beforeEach(function (): void {
    Schema::create('bound_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->integer('position')->nullable();
    });

    BoundRow::insert([['id' => 1, 'name' => 'alpha', 'position' => 1], ['id' => 2, 'name' => 'bravo', 'position' => 2]]);
});

afterEach(fn () => Schema::dropIfExists('bound_rows'));

it('refuses a reorder claim past the bound, and accepts one at it', function (): void {
    $claim = static fn (int $count): Request => Request::create('/rows/reorder', 'PATCH', ['keys' => boundKeys($count)]);

    expect(fn () => boundTable()->validateReorder($claim(Table::MAX_CLAIMED_KEYS + 1)))->toThrow(HttpException::class)
        ->and(boundTable()->validateReorder($claim(2)))->toBe(['1', '2']);
});

it('refuses a selection past the bound, in both lists, and resolves one at it', function (): void {
    $records = Request::create('/rows/act', 'POST', ['mode' => 'explicit', 'records' => boundKeys(Table::MAX_CLAIMED_KEYS + 1)]);
    $deselected = Request::create('/rows/act', 'POST', ['mode' => 'all', 'deselected' => boundKeys(Table::MAX_CLAIMED_KEYS + 1)]);

    expect(fn () => boundTable()->selectedKeys($records))->toThrow(HttpException::class)
        ->and(fn () => boundTable()->selectedKeys($deselected))->toThrow(HttpException::class)
        ->and(boundTable()->selectedKeys(Request::create('/rows/act', 'POST', ['mode' => 'explicit', 'records' => ['1', '2']])))->toBe(['1', '2']);
});

it('refuses a search term of more words than the bound, and searches one at it', function (): void {
    $search = static fn (int $words): Request => Request::create('/rows', 'GET', ['search' => implode(' ', array_fill(0, $words, 'alpha'))]);

    expect(fn () => boundTable()->matchingKeys($search(Table::MAX_SEARCH_WORDS + 1)))->toThrow(HttpException::class)
        ->and(boundTable()->matchingKeys($search(Table::MAX_SEARCH_WORDS)))->toBe(['1']);
});

it('answers 413 over HTTP to a reorder claim past the bound, and 200 at it', function (): void {
    Route::patch('/rows/reorder', fn (Request $request) => response()->json(boundTable()->validateReorder($request)));

    $this->patchJson('/rows/reorder', ['keys' => boundKeys(Table::MAX_CLAIMED_KEYS + 1)])->assertStatus(413);
    $this->patchJson('/rows/reorder', ['keys' => ['2', '1']])->assertOk()->assertExactJson(['2', '1']);
});
