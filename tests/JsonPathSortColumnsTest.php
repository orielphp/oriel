<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Support\SortExpression;

/*
 * A custom-field column: its key names no attribute, its cell comes from state(), and it sorts by
 * a path into a JSON column the model reaches through a class cast hasCast() cannot see, so the
 * column vouches for that path with jsonPath().
 */

class JpsEntry extends Model
{
    protected $table = 'jps_entries';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('jps_entries', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->text('values');
    });

    JpsEntry::query()->insert([
        ['title' => 'First', 'values' => json_encode(['colour' => 'teal'])],
        ['title' => 'Second', 'values' => json_encode(['colour' => 'amber'])],
        ['title' => 'Third', 'values' => json_encode(['colour' => 'plum'])],
    ]);
});

function jpsColumn(): TextColumn
{
    return TextColumn::make('c_colour')->state(fn (JpsEntry $record): mixed => json_decode($record->values, true)['colour'] ?? null);
}

/** @return list<string> */
function jpsTitles(TextColumn $column, string $direction = 'asc'): array
{
    request()->query->set('sort', $direction === 'asc' ? 'c_colour' : '-c_colour');

    $node = Table::make('entries')
        ->query(JpsEntry::query())
        ->columns([TextColumn::make('title'), $column])
        ->toNode();

    return array_column($node['props']['rows'], 'title');
}

it('sorts a flat-keyed column by the JSON path it names, once the column declares jsonPath()', function (): void {
    expect(jpsTitles(jpsColumn()->sortable(['values.colour'])->jsonPath()))->toBe(['Second', 'Third', 'First'])
        ->and(jpsTitles(jpsColumn()->sortable(['values.colour'])->jsonPath(), 'desc'))->toBe(['First', 'Third', 'Second']);
});

it('reads jsonPath() whichever side of sortable() it is called on', function (): void {
    expect(jpsTitles(jpsColumn()->jsonPath()->sortable(['values.colour'])))->toBe(['Second', 'Third', 'First']);
});

it('draws the cell from state() while sorting by the path, so the cell and the order agree', function (): void {
    request()->query->set('sort', 'c_colour');

    $rows = Table::make('entries')
        ->query(JpsEntry::query())
        ->columns([jpsColumn()->sortable(['values.colour'])->jsonPath()])
        ->toNode()['props']['rows'];

    expect(array_column($rows, 'c_colour'))->toBe(['amber', 'plum', 'teal']);
});

it('still refuses the same path without jsonPath(), the positive control for the declaration', function (): void {
    jpsTitles(jpsColumn()->sortable(['values.colour']));
})->throws(InvalidArgumentException::class, 'neither a relation nor a JSON cast');

it('refuses jsonPath() on a column with neither a path key nor a path sort column', function (): void {
    jpsTitles(jpsColumn()->sortable(['title'])->jsonPath());
})->throws(InvalidArgumentException::class, 'has nothing to compile');

it('orders a JSON path under the connection\'s collation on MySQL, converted to the connection\'s charset so a utf8 collation never meets a utf8mb4 string', function (?string $charset, ?string $collation, ?string $expected): void {
    config(['database.connections.jps_mysql' => array_filter(['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'jps', 'username' => 'jps', 'password' => '', 'charset' => $charset, 'collation' => $collation, 'prefix' => ''], fn (?string $value): bool => $value !== null)]);

    $entry = new class extends JpsEntry
    {
        protected $connection = 'jps_mysql';
    };

    request()->query->set('sort', 'c_colour');

    $queries = DB::connection('jps_mysql')->pretend(fn () => Table::make('entries')
        ->query($entry->newQuery())
        ->columns([jpsColumn()->sortable(['values.colour'])->jsonPath()])
        // Unpaginated, so the pretended connection's empty count does not end the read early.
        ->paginated(false)
        ->toNode());

    $order = collect($queries)->pluck('query')->first(fn (string $sql): bool => str_contains($sql, 'order by'));

    expect($order)->toContain($expected === null
        ? "order by json_unquote(json_extract(`jps_entries`.`values`, '$.\"colour\"')) asc"
        : "order by {$expected} asc");
})->with([
    'utf8mb4 under its unicode collation' => ['utf8mb4', 'utf8mb4_unicode_ci', "convert(json_unquote(json_extract(`jps_entries`.`values`, '$.\"colour\"')) using utf8mb4) collate utf8mb4_unicode_ci"],
    'utf8 under its unicode collation, which raises 1253 on a utf8mb4 string unconverted' => ['utf8', 'utf8_unicode_ci', "convert(json_unquote(json_extract(`jps_entries`.`values`, '$.\"colour\"')) using utf8) collate utf8_unicode_ci"],
    'no charset configured, left out' => [null, 'utf8mb4_unicode_ci', null],
    'no collation configured, left out' => ['utf8mb4', null, null],
    'a collation that is not an identifier, left out' => ['utf8mb4', 'utf8mb4_unicode_ci; drop', null],
    'a charset that is not an identifier, left out' => ['utf8mb4; drop', 'utf8mb4_unicode_ci', null],
]);

it('leaves a JSON path order on SQLite as the grammar writes it, the positive control', function (): void {
    request()->query->set('sort', 'c_colour');

    $queries = DB::pretend(fn () => Table::make('entries')
        ->query(JpsEntry::query())
        ->columns([jpsColumn()->sortable(['values.colour'])->jsonPath()])
        ->paginated(false)
        ->toNode());

    expect(collect($queries)->pluck('query')->first(fn (string $sql): bool => str_contains($sql, 'order by')))
        ->toContain("order by json_extract(\"jps_entries\".\"values\", '$.\"colour\"') asc")
        ->not->toContain('collate');
});

it('qualifies the JSON column with the model\'s table, so a joined table with a column of the same name leaves it unambiguous', function (): void {
    Schema::create('jps_notes', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('entry_id');
        $table->text('values');
    });

    DB::table('jps_notes')->insert([['entry_id' => 1, 'values' => '{}'], ['entry_id' => 2, 'values' => '{}'], ['entry_id' => 3, 'values' => '{}']]);

    request()->query->set('sort', 'c_colour');

    $rows = Table::make('entries')
        ->query(JpsEntry::query()->select('jps_entries.*')->join('jps_notes', 'jps_notes.entry_id', '=', 'jps_entries.id'))
        ->columns([TextColumn::make('title'), jpsColumn()->sortable(['values.colour'])->jsonPath()])
        ->toNode()['props']['rows'];

    expect(array_column($rows, 'title'))->toBe(['Second', 'Third', 'First']);
});

it('keeps a fallback chain over JSON paths composable now that each path carries its table', function (): void {
    $cast = new class extends JpsEntry
    {
        protected $casts = ['values' => 'array'];
    };

    JpsEntry::query()->insert(['title' => 'Fourth', 'values' => json_encode(['shade' => 'aqua'])]);

    request()->query->set('sort', 'title');

    $rows = Table::make('entries')
        ->query($cast->newQuery())
        ->columns([TextColumn::make('title')->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::coalesce('values.colour', 'values.shade'))])
        ->toNode()['props']['rows'];

    expect(array_column($rows, 'title'))->toBe(['Second', 'Fourth', 'Third', 'First']);
});
