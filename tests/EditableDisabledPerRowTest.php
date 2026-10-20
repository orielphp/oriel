<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Table;

/**
 * A disabled() closure that asks for the record resolves per row, as v5 binds the record before
 * isDisabled() when it draws a cell and when it accepts a write.
 */
function lockedRow(bool $locked, string $key = '1'): array
{
    return ['_key' => $key, 'title' => 'a', 'done' => false, 'locked' => $locked];
}

function lockedRowsTable(): Table
{
    return Table::make('tasks')
        ->columns([
            TextColumn::make('title'),
            ToggleColumn::make('done')->updateStateUsing('/cell')->disabled(fn (array $record): bool => $record['locked']),
        ])
        ->records([lockedRow(true, '1'), lockedRow(false, '2')]);
}

it('greys out only the locked row\'s cell, and leaves the column wire alone', function (): void {
    $node = lockedRowsTable()->toNode();
    $column = array_values(array_filter($node['props']['columns'], fn (array $column): bool => $column['key'] === 'done'))[0];

    expect($column['editable'])->toBe(['url' => '/cell'])
        ->and($node['props']['rows'][0]['done'])->toBe(['value' => false, 'disabled' => true])
        // POSITIVE CONTROL: the unlocked row's cell is live.
        ->and($node['props']['rows'][1]['done'])->toBe(['value' => false]);
});

it('refuses an edit to a locked row and takes the same edit on an unlocked one', function (): void {
    expect(fn () => lockedRowsTable()->validateEdit('done', true, lockedRow(true)))
        ->toThrow(ValidationException::class, 'The column "done" is not editable.')
        ->and(lockedRowsTable()->validateEdit('done', true, lockedRow(false)))->toBeTrue();
});

it('reads a model-typed record, and keeps a closure without one column-wide', function (): void {
    $record = new class extends Model
    {
        protected $guarded = [];
    };
    $locked = $record->newInstance(['locked' => true]);
    $open = $record->newInstance(['locked' => false]);

    $perRow = ToggleColumn::make('done')->updateStateUsing('/cell')->disabled(fn (Model $record): bool => (bool) $record->getAttribute('locked'));

    expect($perRow->serializeCell(true, $locked))->toBe(['value' => true, 'disabled' => true])
        ->and($perRow->serializeCell(true, $open))->toBe(['value' => true])
        ->and($perRow->isDisabled())->toBeFalse();

    $columnWide = ToggleColumn::make('done')->updateStateUsing('/cell')->disabled(fn (): bool => true);

    expect($columnWide->toArray()['editable'])->toBe(['url' => '/cell', 'disabled' => true])
        ->and($columnWide->serializeCell(true, $open))->toBe(['value' => true])
        ->and($columnWide->isDisabledFor($open))->toBeTrue();
});

it('carries the per-row flag on every editable column type', function (): void {
    $locked = fn (array $record): bool => $record['locked'];
    $row = lockedRow(true);

    expect(CheckboxColumn::make('done')->updateStateUsing('/cell')->disabled($locked)->serializeCell(false, $row))->toHaveKey('disabled', true)
        ->and(TextInputColumn::make('title')->updateStateUsing('/cell')->disabled($locked)->serializeCell('a', $row))->toHaveKey('disabled', true)
        ->and(SelectColumn::make('title')->options(['a' => 'A'])->updateStateUsing('/cell')->disabled($locked)->serializeCell('a', $row))->toHaveKey('disabled', true)
        // POSITIVE CONTROL: no endpoint, nothing to disable.
        ->and(ToggleColumn::make('done')->disabled($locked)->serializeCell(false, $row))->not->toHaveKey('disabled');
});

it('refuses to answer a per-row condition without the record', function (): void {
    expect(fn () => lockedRowsTable()->validateEdit('done', true, null))
        ->toThrow(InvalidArgumentException::class, 'The column "done" declares a disabled() closure that reads the record, so it can only be answered for a row. Pass the record being written.');
});
