<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\Layout\Split as LayoutSplit;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Table;

// A column's own header cell and body cell take the raw attribute bag. It rides the column
// definition, so a closure resolves once when the table serializes and cannot read a record.

function columnBagProps(TextColumn $column): array
{
    $table = Table::make('people')->columns([$column])->records([['_key' => '1', 'name' => 'Ada']]);

    return json_decode((string) json_encode($table->toNode()['props']), true);
}

it('carries a header bag and a cell bag on the column and omits both when the author set none', function (): void {
    $plain = columnBagProps(TextColumn::make('name'))['columns'][0];

    expect($plain)->not->toHaveKey('extraHeaderAttributes')
        ->and($plain)->not->toHaveKey('extraCellAttributes');

    $column = columnBagProps(
        TextColumn::make('name')
            ->extraHeaderAttributes(['data-testid' => 'name-heading'])
            ->extraCellAttributes(['data-testid' => 'name-cell']),
    )['columns'][0];

    expect($column['extraHeaderAttributes'])->toBe(['data-testid' => 'name-heading'])
        ->and($column['extraCellAttributes'])->toBe(['data-testid' => 'name-cell']);
});

it('keeps the two bags apart, so a header key never reaches the cell', function (): void {
    $column = columnBagProps(
        TextColumn::make('name')->extraHeaderAttributes(['data-a' => '1'])->extraCellAttributes(['data-b' => '2']),
    )['columns'][0];

    expect($column['extraHeaderAttributes'])->toBe(['data-a' => '1'])
        ->and($column['extraCellAttributes'])->toBe(['data-b' => '2']);
});

it('replaces by default, merges on request, and lets a later key win', function (): void {
    $column = columnBagProps(
        TextColumn::make('name')
            ->extraCellAttributes(['data-a' => '1', 'data-keep' => 'x'])
            ->extraCellAttributes(['data-a' => '2'])
            ->extraHeaderAttributes(['data-a' => '1'])
            ->extraHeaderAttributes(['data-b' => '2'], merge: true)
            ->extraHeaderAttributes(['data-a' => '3'], merge: true),
    )['columns'][0];

    expect($column['extraCellAttributes'])->toBe(['data-a' => '2'])
        ->and($column['extraHeaderAttributes'])->toBe(['data-a' => '3', 'data-b' => '2']);
});

it('resolves a closure once, handing it the column', function (): void {
    $column = columnBagProps(
        TextColumn::make('name')
            ->extraHeaderAttributes(fn (TextColumn $column): array => ['data-column' => $column->key])
            ->extraCellAttributes(fn (): array => ['data-computed' => 'yes']),
    )['columns'][0];

    expect($column['extraHeaderAttributes'])->toBe(['data-column' => 'name'])
        ->and($column['extraCellAttributes'])->toBe(['data-computed' => 'yes']);
});

it('passes hostile names and values through raw, which is the rule of the channel', function (): void {
    $hostile = [
        'onclick' => 'alert(1)',
        'onmouseover' => 'alert(2)',
        'style' => 'position:fixed;inset:0',
        'colspan' => '99',
        'srcdoc' => '<script>alert(3)</script>',
        'formaction' => 'https://evil.test/',
        'href' => 'javascript:alert(4)',
    ];

    $column = columnBagProps(TextColumn::make('name')->extraHeaderAttributes($hostile)->extraCellAttributes($hostile))['columns'][0];

    expect($column['extraHeaderAttributes'])->toBe($hostile)
        ->and($column['extraCellAttributes'])->toBe($hostile);
});

it('refuses a list where a map was meant, on both bags', function (): void {
    expect(fn () => TextColumn::make('name')->extraHeaderAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string')
        ->and(fn () => TextColumn::make('name')->extraCellAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('refuses a bag closure that asks for the record, which a column bag cannot read', function (): void {
    $column = TextColumn::make('name')->extraCellAttributes(fn (array $record): array => ['data-id' => $record['id']]);

    expect(fn () => columnBagProps($column))->toThrow(InvalidArgumentException::class, 'cannot read a record');
});

it('refuses either bag on a column of a layout table, which draws no header row and no table cell', function (): void {
    $layout = fn (TextColumn $column): Table => Table::make('cards')->columns([LayoutSplit::make([$column])])->records([['_key' => '1', 'name' => 'Ada']]);

    expect(fn () => $layout(TextColumn::make('name')->extraHeaderAttributes(['data-a' => '1']))->toNode())
        ->toThrow(InvalidArgumentException::class, 'layout columns')
        ->and(fn () => $layout(TextColumn::make('name')->extraCellAttributes(['data-a' => '1']))->toNode())
        ->toThrow(InvalidArgumentException::class, 'layout columns');

    // POSITIVE CONTROL: the same layout without a bag builds.
    expect($layout(TextColumn::make('name'))->toNode()['type'])->toBe('table');
});

// ---- extraInputAttributes() on the editable columns v5 gives it ----

dataset('editable input bag columns', [
    'text input column' => [fn () => TextInputColumn::make('estimate')->updateStateUsing('/cell')],
    'checkbox column' => [fn () => CheckboxColumn::make('done')->updateStateUsing('/cell')],
    'select column' => [fn () => SelectColumn::make('status')->updateStateUsing('/cell')->options(['a' => 'A'])],
]);

function editableBagProps(Column $column): array
{
    $table = Table::make('tasks')->columns([$column])->records([['_key' => '1', 'estimate' => '3', 'done' => true, 'status' => 'a']]);

    return json_decode((string) json_encode($table->toNode()['props']), true)['columns'][0];
}

it('carries an input bag on an editable column and omits it when the author set none', function (Closure $make): void {
    expect(editableBagProps($make()))->not->toHaveKey('extraInputAttributes')
        ->and(editableBagProps($make()->extraInputAttributes(['data-testid' => 'control']))['extraInputAttributes'])->toBe(['data-testid' => 'control']);
})->with('editable input bag columns');

it('keeps the input bag apart from the cell bag and the header bag', function (Closure $make): void {
    $column = editableBagProps($make()->extraInputAttributes(['data-a' => 'control'])->extraCellAttributes(['data-b' => 'cell'])->extraHeaderAttributes(['data-c' => 'header']));

    expect($column['extraInputAttributes'])->toBe(['data-a' => 'control'])
        ->and($column['extraCellAttributes'])->toBe(['data-b' => 'cell'])
        ->and($column['extraHeaderAttributes'])->toBe(['data-c' => 'header']);
})->with('editable input bag columns');

it('passes hostile attributes through raw on the editable control', function (Closure $make): void {
    $hostile = ['onfocus' => 'alert(1)', 'style' => 'position:fixed;inset:0', 'form' => 'other', 'formaction' => 'https://evil.test/', 'name' => 'admin', 'value' => 'forged', 'disabled' => 'false'];

    expect(editableBagProps($make()->extraInputAttributes($hostile))['extraInputAttributes'])->toBe($hostile);
})->with('editable input bag columns');

it('refuses an input bag closure that asks for the record', function (): void {
    $column = TextInputColumn::make('estimate')->updateStateUsing('/cell')->extraInputAttributes(fn (array $record): array => ['data-id' => $record['id']]);

    expect(fn () => editableBagProps($column))->toThrow(InvalidArgumentException::class, 'cannot read a record');
});

it('has no input bag on the columns v5 gives none', function (): void {
    foreach ([ToggleColumn::class, TextColumn::class, ImageColumn::class] as $class) {
        expect(method_exists($class, 'extraInputAttributes'))->toBeFalse($class);
    }

    expect(method_exists(TextInputColumn::class, 'extraInputAttributes'))->toBeTrue();
});
