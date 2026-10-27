<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\Entry;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * v5's state() and default() on a column and an entry: the state set outright in place of the
 * record's attribute, and the state a blank one gives way to. The two surfaces share the trait,
 * so every case runs on both.
 */

class CellStateRecord extends Model
{
    protected $guarded = [];
}

/**
 * @param  list<array<string, mixed>>  $records
 * @return list<array<string, mixed>>
 */
function cellStateRows(TextColumn|IconColumn $column, array $records): array
{
    return Table::make('t')->columns([$column])->records($records)->toNode()['props']['rows'];
}

function cellStateEntry(Entry $entry, mixed $record): mixed
{
    return Infolist::make()->schema([$entry])->record($record)->toNode()['children'][0]['props']['value'] ?? null;
}

afterEach(function (): void {
    Model::preventAccessingMissingAttributes(false);
});

it('draws a column cell from state() over the record instead of the attribute', function (): void {
    $rows = cellStateRows(
        TextColumn::make('name')->state(fn (array $record): string => $record['first'].' '.$record['last']),
        [['_key' => '1', 'name' => 'ignored', 'first' => 'Ada', 'last' => 'Lovelace']],
    );

    expect($rows[0]['name'])->toBe('Ada Lovelace');
});

it('draws an entry from state() over the record instead of the attribute', function (): void {
    expect(cellStateEntry(TextEntry::make('name')->state(fn (array $record): string => $record['first'].' '.$record['last']), ['name' => 'ignored', 'first' => 'Ada', 'last' => 'Lovelace']))
        ->toBe('Ada Lovelace');
});

it('takes a plain value for state() on both surfaces', function (): void {
    expect(cellStateRows(TextColumn::make('name')->state('Fixed'), [['_key' => '1', 'name' => 'Ada']])[0]['name'])->toBe('Fixed')
        ->and(cellStateEntry(TextEntry::make('name')->state('Fixed'), ['name' => 'Ada']))->toBe('Fixed');
});

it('spells state() as getStateUsing() too, as v5 does', function (): void {
    expect(cellStateRows(TextColumn::make('name')->getStateUsing(fn (): string => 'Computed'), [['_key' => '1']])[0]['name'])->toBe('Computed')
        ->and(cellStateEntry(TextEntry::make('name')->getStateUsing(fn (): string => 'Computed'), []))->toBe('Computed');
});

it('hands the computed state to the formatter and to a per-record decoration', function (): void {
    $rows = cellStateRows(
        TextColumn::make('name')
            ->state(fn (array $record): string => $record['first'])
            ->formatStateUsing(fn (string $state): string => strtoupper($state))
            ->tooltip(fn (string $state): string => 'Raw '.$state),
        [['_key' => '1', 'first' => 'Ada']],
    );

    expect($rows[0]['name'])->toBe(['value' => 'ADA', 'tooltip' => 'Raw Ada']);
});

it('fills a null, an empty string or an empty list from default(), on both surfaces', function (mixed $blank): void {
    expect(cellStateRows(TextColumn::make('status')->default('Draft'), [['_key' => '1', 'status' => $blank]])[0]['status'])->toBe('Draft')
        ->and(cellStateEntry(TextEntry::make('status')->default('Draft'), ['status' => $blank]))->toBe('Draft');
})->with(['null' => [null], 'empty string' => [''], 'whitespace' => ['  '], 'empty list' => [[]]]);

it('keeps a filled state, zero and false included, when default() is set', function (mixed $filled): void {
    expect(cellStateRows(TextColumn::make('status')->default('Draft'), [['_key' => '1', 'status' => $filled]])[0]['status'])->toBe($filled)
        ->and(cellStateEntry(TextEntry::make('status')->default('Draft'), ['status' => $filled]))->toBe($filled);
})->with(['a string' => ['Live'], 'zero' => [0], 'false' => [false]]);

it('leaves a blank state untouched when no default() is set', function (): void {
    expect(cellStateRows(TextColumn::make('status'), [['_key' => '1', 'status' => '']])[0]['status'])->toBe('');
});

it('evaluates a default() closure over the record, and fills a blank state() result from it', function (): void {
    $column = TextColumn::make('owner')
        ->state(fn (array $record): ?string => $record['owner_name'])
        ->default(fn (array $record): string => 'Unassigned #'.$record['_key']);

    expect(cellStateRows($column, [['_key' => '7', 'owner_name' => null]])[0]['owner'])->toBe('Unassigned #7');
});

it('feeds the computed state to a non-text column, so a computed icon needs no attribute', function (): void {
    $rows = cellStateRows(IconColumn::make('done')->boolean()->state(fn (array $record): bool => $record['progress'] === 100), [['_key' => '1', 'progress' => 100], ['_key' => '2', 'progress' => 40]]);

    expect($rows[0]['done'])->not->toBe($rows[1]['done']);
});

it('never reads the attribute state() replaces, so a model in strict mode draws a computed cell', function (): void {
    Model::preventAccessingMissingAttributes();
    $record = new CellStateRecord(['first' => 'Ada']);
    $record->exists = true;

    expect(cellStateEntry(TextEntry::make('display_name')->state(fn (CellStateRecord $record): string => $record->first.'!'), $record))->toBe('Ada!');
});

it('refuses a state() closure that asks for the state it is computing, where v5 recurses', function (string $name): void {
    $closure = $name === 'state' ? fn ($state) => $state : fn ($rawState) => $rawState;

    expect(fn () => TextColumn::make('name')->state($closure))->toThrow(InvalidArgumentException::class, 'asks for $'.$name)
        ->and(fn () => TextEntry::make('name')->state($closure))->toThrow(InvalidArgumentException::class, 'asks for $'.$name);
})->with(['state', 'rawState']);
