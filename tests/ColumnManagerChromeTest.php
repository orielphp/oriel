<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\ColumnManagerTrigger;
use Oriel\Oriel\Schema\Enums\ColumnManagerLayout;
use Oriel\Oriel\Schema\Enums\ColumnManagerResetPosition;

function managerTable(): Table
{
    return Table::make('projects')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('budget')->label('Budget')->toggleable(),
        ])
        ->records([['_key' => '1', 'name' => 'Ada', 'budget' => 5]]);
}

/** The manager's chrome without its stored-preference key, which every manager carries (ADR-0025, decision D19). */
function managerChrome(Table $table): array
{
    return array_diff_key($table->toNode()['props']['columnManager'] ?? [], ['key' => true]);
}

it('emits no chrome beyond the stored-preference key on a table whose manager asks for nothing', function () {
    expect(managerChrome(managerTable()))->toBe([])
        ->and(managerTable()->toNode()['props']['columnManager'])->toHaveKey('key')
        // POSITIVE CONTROL: the manager IS there, it simply has no chrome of
        // its own, so the absence is emptiness rather than no manager.
        ->and(managerTable()->toNode()['props']['translations'])->toHaveKey('columnManager');
});

it('stages by default and carries only the opt-out', function () {
    // Deferred is the default, v5's shape, so the canonical form omits it.
    expect(managerChrome(managerTable()))->toBe([])
        ->and(managerChrome(managerTable()->deferColumnManager(false)))->toBe(['deferred' => false])
        ->and(managerChrome(managerTable()->deferColumnManager()))->toBe([]);
});

it('carries the Apply word only in the staged mode, reusing the filters string', function () {
    // One word, one key: "Apply" means the same thing on both surfaces, and a
    // second key would be a second thing to translate and keep in step.
    expect(managerTable()->toNode()['props']['translations']['filtersApply'])->toBe('Apply')
        ->and(managerTable()->deferColumnManager(false)->toNode()['props']['translations'])
        ->not->toHaveKey('filtersApply');
});

it('carries the layout and the reset position at their non-defaults only', function () {
    expect(managerChrome(managerTable()->columnManagerLayout(ColumnManagerLayout::Modal)))
        ->toBe(['layout' => 'modal'])
        ->and(managerChrome(managerTable()->columnManagerLayout(ColumnManagerLayout::Dropdown)))->toBe([])
        // The reset default is Header, v5's, so only the footer rides the wire.
        ->and(managerChrome(managerTable()->columnManagerResetActionPosition(ColumnManagerResetPosition::Header)))->toBe([])
        ->and(managerChrome(managerTable()->columnManagerResetActionPosition(ColumnManagerResetPosition::Footer)))
        ->toBe(['resetPosition' => 'footer']);
});

// v5's modal puts the reset in its footer after Apply whatever the setting says, so naming a
// position on a modal manager would be an inert control.
it('refuses a reset position on the modal layout, and keeps it on the dropdown', function () {
    expect(fn () => managerTable()->columnManagerLayout(ColumnManagerLayout::Modal)
        ->columnManagerResetActionPosition(ColumnManagerResetPosition::Footer)->toNode())
        ->toThrow(InvalidArgumentException::class, 'has no effect on ColumnManagerLayout::Modal')
        ->and(fn () => managerTable()->columnManagerResetActionPosition(ColumnManagerResetPosition::Header)
            ->columnManagerLayout(ColumnManagerLayout::Modal)->toNode())
        ->toThrow(InvalidArgumentException::class, 'has no effect on ColumnManagerLayout::Modal')
        // POSITIVE CONTROL: the same setter on the dropdown is honoured.
        ->and(managerChrome(managerTable()->columnManagerLayout(ColumnManagerLayout::Dropdown)
            ->columnManagerResetActionPosition(ColumnManagerResetPosition::Footer)))
        ->toBe(['resetPosition' => 'footer']);
});

it('lays the list out in a grid only where there is room for one', function () {
    expect(managerChrome(managerTable()->columnManagerLayout(ColumnManagerLayout::Modal)->columnManagerColumns(2)))
        ->toBe(['layout' => 'modal', 'columns' => 2]);

    // The dropdown panel is a narrow popover, too narrow for a multi-column grid.
    expect(fn () => managerTable()->columnManagerColumns(2)->toNode())
        ->toThrow(InvalidArgumentException::class, 'needs the room a modal has');
});

it('takes a breakpoint map for the list, over the shared grid vocabulary', function () {
    // The shared normaliser drops an implicit base of 1: a map restating the default says nothing
    // its absence did not.
    expect(managerTable()->columnManagerLayout(ColumnManagerLayout::Modal)->columnManagerColumns(['default' => 1, 'md' => 2])->toNode()['props']['columnManager']['columns'])
        ->toBe(['md' => 2]);

    expect(fn () => managerTable()->columnManagerColumns(13))
        ->toThrow(InvalidArgumentException::class);
});

it('replaces the trigger label in place and carries only a changed icon', function () {
    $relabelledTable = managerTable()
        ->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger->label('Fields'));
    $relabelled = $relabelledTable->toNode()['props'];

    // The label replaces the localized string in the translations bag, so it needs no key of its
    // own.
    expect($relabelled['translations']['columnManager'])->toBe('Fields')
        ->and(managerChrome($relabelledTable))->toBe([]);

    $reiconed = managerTable()
        ->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger->icon('columns-3'));

    expect(managerChrome($reiconed))->toBe(['triggerIcon' => 'columns-3'])
        // The default icon is the renderer's own, so restating it changes
        // nothing on the wire.
        ->and(managerChrome(managerTable()->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger->icon('sliders-horizontal'))))
        ->toBe([]);
});

it('refuses a trigger closure that returns something else', function () {
    managerTable()->columnManagerTriggerAction(fn (): string => 'Fields')->toNode();
})->throws(InvalidArgumentException::class, 'returns the trigger it was given');

it('has no persistColumnsInSession to call', function () {
    // Refused rather than missing: it needs an automatic write on every state change, which the
    // saved-views design refused, and this preference already lives in localStorage rather than a
    // session copy.
    expect(method_exists(Table::class, 'persistColumnsInSession'))->toBeFalse()
        // POSITIVE CONTROL: its siblings on the same concern do exist.
        ->and(method_exists(Table::class, 'deferColumnManager'))->toBeTrue();
});

it('carries the manager chrome on a reorderable table with no toggleable column, whose manager the renderer draws', function () {
    $table = Table::make('projects')
        ->reorderableColumns()
        ->columnManagerLayout(ColumnManagerLayout::Modal)
        ->columns([TextColumn::make('name')->label('Name'), TextColumn::make('budget')->label('Budget')])
        ->records([['_key' => '1', 'name' => 'Ada', 'budget' => 5]]);
    $props = $table->toNode()['props'];

    expect(managerChrome($table))->toBe(['layout' => 'modal'])
        ->and($props['translations'])->toHaveKeys(['columnManager', 'columnManagerReset', 'toggleColumn'])
        // POSITIVE CONTROL for the gate: neither switch, no manager chrome.
        ->and(Table::make('plain')->columns([TextColumn::make('name')])->records([])->toNode()['props']['translations'] ?? [])->not->toHaveKey('columnManager');
});
