<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\ColumnManagerTrigger;
use Oriel\Oriel\Schema\Enums\ColumnManagerLayout;
use Oriel\Oriel\Schema\Enums\ColumnManagerResetPosition;

// ADR-0082, the column manager's own chrome.

function managerTable(): Table
{
    return Table::make('projects')
        ->columns([
            TextColumn::make('name')->label('Name'),
            TextColumn::make('budget')->label('Budget')->toggleable(),
        ])
        ->records([['_key' => '1', 'name' => 'Ada', 'budget' => 5]]);
}

it('emits no manager block on a table whose manager asks for nothing', function () {
    expect(managerTable()->toNode()['props'])->not->toHaveKey('columnManager')
        // POSITIVE CONTROL: the manager IS there, it simply has no chrome of
        // its own, so the absence is emptiness rather than no manager.
        ->and(managerTable()->toNode()['props']['translations'])->toHaveKey('columnManager');
});

it('stages by default and carries only the opt-out', function () {
    // The DEFAULT is deferred since ADR-0082, which is v5's shape and a break
    // with what Oriel shipped, so canonical form carries the departure.
    expect(managerTable()->toNode()['props'])->not->toHaveKey('columnManager')
        ->and(managerTable()->deferColumnManager(false)->toNode()['props']['columnManager'])
        ->toBe(['deferred' => false])
        ->and(managerTable()->deferColumnManager()->toNode()['props'])->not->toHaveKey('columnManager');
});

it('carries the Apply word only in the staged mode, reusing the filters string', function () {
    // One word, one key: "Apply" means the same thing on both surfaces, and a
    // second key would be a second thing to translate and keep in step.
    expect(managerTable()->toNode()['props']['translations']['filtersApply'])->toBe('Apply')
        ->and(managerTable()->deferColumnManager(false)->toNode()['props']['translations'])
        ->not->toHaveKey('filtersApply');
});

it('carries the layout and the reset position at their non-defaults only', function () {
    expect(managerTable()->columnManagerLayout(ColumnManagerLayout::Modal)->toNode()['props']['columnManager'])
        ->toBe(['layout' => 'modal'])
        ->and(managerTable()->columnManagerLayout(ColumnManagerLayout::Dropdown)->toNode()['props'])
        ->not->toHaveKey('columnManager')
        // The reset default is HEADER, v5's, since the ADR-0082 amendment of
        // 2026-09-23 (BREAKING): only the footer rides the wire now.
        ->and(managerTable()->columnManagerResetActionPosition(ColumnManagerResetPosition::Header)->toNode()['props'])
        ->not->toHaveKey('columnManager')
        ->and(managerTable()->columnManagerResetActionPosition(ColumnManagerResetPosition::Footer)->toNode()['props']['columnManager'])
        ->toBe(['resetPosition' => 'footer']);
});

// ADR-0097: v5's modal puts the reset in its footer after Apply whatever the
// setting says, so naming a position on a modal manager is an inert control.
it('refuses a reset position on the modal layout, and keeps it on the dropdown', function () {
    expect(fn () => managerTable()->columnManagerLayout(ColumnManagerLayout::Modal)
        ->columnManagerResetActionPosition(ColumnManagerResetPosition::Footer)->toNode())
        ->toThrow(InvalidArgumentException::class, 'has no effect on ColumnManagerLayout::Modal')
        ->and(fn () => managerTable()->columnManagerResetActionPosition(ColumnManagerResetPosition::Header)
            ->columnManagerLayout(ColumnManagerLayout::Modal)->toNode())
        ->toThrow(InvalidArgumentException::class, 'has no effect on ColumnManagerLayout::Modal')
        // POSITIVE CONTROL: the same setter on the dropdown is honoured.
        ->and(managerTable()->columnManagerLayout(ColumnManagerLayout::Dropdown)
            ->columnManagerResetActionPosition(ColumnManagerResetPosition::Footer)->toNode()['props']['columnManager'])
        ->toBe(['resetPosition' => 'footer']);
});

it('lays the list out in a grid only where there is room for one', function () {
    expect(managerTable()->columnManagerLayout(ColumnManagerLayout::Modal)->columnManagerColumns(2)->toNode()['props']['columnManager'])
        ->toBe(['layout' => 'modal', 'columns' => 2]);

    // The dropdown panel is a narrow popover, and a multi-column grid inside
    // one is the picker ADR-0063 had to shed once already.
    expect(fn () => managerTable()->columnManagerColumns(2)->toNode())
        ->toThrow(InvalidArgumentException::class, 'needs the room a modal has');
});

it('takes a breakpoint map for the list, over the shared grid vocabulary', function () {
    // The shared normaliser drops an implicit base of 1, which is ADR-0028's
    // own rule rather than a quirk of this member: a map that restates the
    // default says nothing the absence did not.
    expect(managerTable()->columnManagerLayout(ColumnManagerLayout::Modal)->columnManagerColumns(['default' => 1, 'md' => 2])->toNode()['props']['columnManager']['columns'])
        ->toBe(['md' => 2]);

    expect(fn () => managerTable()->columnManagerColumns(13))
        ->toThrow(InvalidArgumentException::class);
});

it('replaces the trigger label in place and carries only a changed icon', function () {
    $relabelled = managerTable()
        ->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger->label('Fields'))
        ->toNode()['props'];

    // The label REPLACES the localized string in the translations bag, the
    // ADR-0014 node-owned-default shape, so it needs no key of its own.
    expect($relabelled['translations']['columnManager'])->toBe('Fields')
        ->and($relabelled)->not->toHaveKey('columnManager');

    $reiconed = managerTable()
        ->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger->icon('columns-3'))
        ->toNode()['props'];

    expect($reiconed['columnManager'])->toBe(['triggerIcon' => 'columns-3'])
        // The default icon is the renderer's own, so restating it changes
        // nothing on the wire.
        ->and(managerTable()->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger->icon('sliders-horizontal'))->toNode()['props'])
        ->not->toHaveKey('columnManager');
});

it('refuses a trigger closure that returns something else', function () {
    managerTable()->columnManagerTriggerAction(fn (): string => 'Fields')->toNode();
})->throws(InvalidArgumentException::class, 'returns the trigger it was given');

it('has no persistColumnsInSession to call', function () {
    // REFUSED rather than missing (ADR-0082): it needs the automatic write on
    // every state change that ADR-0069 D5 refused by name, and ADR-0025 D4 had
    // already chosen localStorage over a session copy for this preference.
    expect(method_exists(Table::class, 'persistColumnsInSession'))->toBeFalse()
        // POSITIVE CONTROL: its siblings on the same concern do exist.
        ->and(method_exists(Table::class, 'deferColumnManager'))->toBeTrue();
});
