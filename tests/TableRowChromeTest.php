<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\RecordActionsPosition;

/**
 * ADR-0071's table-level row chrome: striping, the append form of the column
 * and row-action setters, and the build-time modifier v5 hangs off the latter.
 */
function rowChromeTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')->label('Name')])
        ->records([['_key' => '1', 'name' => 'Ada']]);
}

function rowChromeProps(Table $table): array
{
    return $table->toNode()['props'];
}

// ---- striped() ----

it('omits the striped prop by default, which is v5s default too', function () {
    expect(rowChromeProps(rowChromeTable()))->not->toHaveKey('striped');
});

it('emits striped as a bare true, since the renderer owns which rows carry it', function () {
    expect(rowChromeProps(rowChromeTable()->striped())['striped'])->toBeTrue();
});

it('omits the prop again for an explicitly false flag, per canonical minimisation', function () {
    expect(rowChromeProps(rowChromeTable()->striped(false)))->not->toHaveKey('striped');
});

it('resolves a striped closure once at serialization, with no record in scope', function () {
    expect(rowChromeProps(rowChromeTable()->striped(fn (): bool => true))['striped'])->toBeTrue();
    expect(rowChromeProps(rowChromeTable()->striped(fn (): bool => false)))->not->toHaveKey('striped');
});

it('refuses striping a columns-layout table, where Filament accepts the call and draws nothing', function () {
    Table::make('members')
        ->columns([Stack::make([TextColumn::make('name')])])
        ->striped()
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();
})->throws(InvalidArgumentException::class, 'columns-layout mode renders no table rows to stripe');

it('still serializes a columns-layout table that is NOT striped, the control for the refusal above', function () {
    $props = Table::make('members')
        ->columns([Stack::make([TextColumn::make('name')])])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props'];

    expect($props['columnsLayout'])->toBeTrue();
});

// ---- pushColumns() ----

it('appends to a declared column set rather than replacing it', function () {
    $props = Table::make('members')
        ->columns([TextColumn::make('name')->label('Name')])
        ->pushColumns([TextColumn::make('created_at')->label('Created')])
        ->records([['_key' => '1', 'name' => 'Ada', 'created_at' => 'today']])
        ->toNode()['props'];

    expect(array_column($props['columns'], 'key'))->toBe(['name', 'created_at']);
});

it('lets columns() reset a pushed set, which is the ordering Filament has too', function () {
    $props = Table::make('members')
        ->pushColumns([TextColumn::make('created_at')->label('Created')])
        ->columns([TextColumn::make('name')->label('Name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props'];

    expect(array_column($props['columns'], 'key'))->toBe(['name']);
});

it('accepts repeated pushes, appending each in turn', function () {
    $props = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->pushColumns([TextColumn::make('email')])
        ->pushColumns([TextColumn::make('role')])
        ->records([['_key' => '1', 'name' => 'Ada', 'email' => 'a@x', 'role' => 'Owner']])
        ->toNode()['props'];

    expect(array_column($props['columns'], 'key'))->toBe(['name', 'email', 'role']);
});

it('refuses a pushed column that collides with a declared one, where Filament silently replaces it', function () {
    Table::make('members')
        ->columns([TextColumn::make('name')->label('Name')])
        ->pushColumns([TextColumn::make('name')->label('Full name')]);
})->throws(InvalidArgumentException::class);

it('reaches a pushed columns-layout container the same way a declared one is reached', function () {
    $props = Table::make('members')
        ->pushColumns([Stack::make([TextColumn::make('name')])])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props'];

    expect($props['columnsLayout'])->toBeTrue();
});

// ---- pushRecordActions() and modifyUngroupedRecordActionsUsing() ----

it('appends row actions rather than replacing them', function () {
    $props = rowChromeTable()
        ->recordActions([Action::make('View')->url('/members/{key}')])
        ->pushRecordActions([Action::make('Edit')->url('/members/{key}/edit')])
        ->toNode()['props'];

    expect(array_column(array_column($props['recordActions'], 'props'), 'label'))->toBe(['View', 'Edit']);
});

it('runs the modifier over every ungrouped row action as it is declared', function () {
    $props = rowChromeTable()
        ->modifyUngroupedRecordActionsUsing(fn (Action $action) => $action->color('danger'))
        ->recordActions([
            Action::make('View')->url('/members/{key}'),
            Action::make('Edit')->url('/members/{key}/edit'),
        ])
        ->toNode()['props'];

    expect(array_column(array_column($props['recordActions'], 'props'), 'color'))->toBe(['danger', 'danger']);
});

it('leaves a per-action setter free to override the modifier, because the author writes it last', function () {
    $props = rowChromeTable()
        ->modifyUngroupedRecordActionsUsing(fn (Action $action) => $action->color('danger'))
        ->recordActions([Action::make('View')->url('/members/{key}')])
        ->toNode()['props'];

    expect($props['recordActions'][0]['props']['color'])->toBe('danger');

    // ...and the control: with no modifier the same action carries no color at
    // all, so the assertion above is reading the modifier's work rather than a
    // default that was always there.
    $bare = rowChromeTable()
        ->recordActions([Action::make('View')->url('/members/{key}')])
        ->toNode()['props'];

    expect($bare['recordActions'][0]['props'])->not->toHaveKey('color');
});

it('skips an action group, which is exactly what ungrouped names', function () {
    $props = rowChromeTable()
        ->modifyUngroupedRecordActionsUsing(fn (Action $action) => $action->color('danger'))
        ->recordActions([
            ActionGroup::make([Action::make('Archive')->url('/members/{key}/archive')]),
            Action::make('View')->url('/members/{key}'),
        ])
        ->toNode()['props'];

    // The group's own child is untouched, and the ungrouped sibling is not.
    expect($props['recordActions'][0]['children'][0]['props'])->not->toHaveKey('color');
    expect($props['recordActions'][1]['props']['color'])->toBe('danger');
});

it('re-checks the placeholder scope on a url the modifier introduced', function () {
    rowChromeTable()
        ->modifyUngroupedRecordActionsUsing(fn (Action $action) => $action->url('/members/{team}'))
        ->recordActions([Action::make('View')]);
})->throws(InvalidArgumentException::class);

it('accepts a url the modifier introduces that carries only {key}, the control for the refusal above', function () {
    $props = rowChromeTable()
        ->modifyUngroupedRecordActionsUsing(fn (Action $action) => $action->url('/members/{key}'))
        ->recordActions([Action::make('View')])
        ->toNode()['props'];

    expect($props['recordActions'][0]['props']['url'])->toBe('/members/{key}');
});

// ---- recordClasses() ----
//
// The union is the point. v5 accepts a literal string, a literal CONDITIONAL
// class array, a Closure returning either, and null, and the array form is the
// one the fifth election's falsifier turned on. Every form is exercised, and
// each suppression ships beside the control that proves the same table can put
// a class on a row at all.

function classedTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')->label('Name')])
        ->records([
            ['_key' => '1', 'name' => 'Ada', 'role' => 'owner'],
            ['_key' => '2', 'name' => 'Grace', 'role' => 'member'],
        ]);
}

function classesOf(Table $table): array
{
    return array_map(
        static fn (array $row): ?string => $row['_class'] ?? null,
        $table->toNode()['props']['rows'],
    );
}

it('emits no reserved class key at all without recordClasses()', function () {
    expect(classesOf(classedTable()))->toBe([null, null]);
});

it('accepts a literal string, applying it to every row', function () {
    expect(classesOf(classedTable()->recordClasses('font-bold')))->toBe(['font-bold', 'font-bold']);
});

it('accepts a closure and injects the record, which is the ADR-0017 closure category', function () {
    $classes = classesOf(classedTable()->recordClasses(
        fn (array $record): string => 'role-'.$record['role'],
    ));

    expect($classes)->toBe(['role-owner', 'role-member']);
});

it('accepts the CONDITIONAL class array, which is the shape the falsifier turned on', function () {
    $classes = classesOf(classedTable()->recordClasses(
        fn (array $record): array => ['font-bold', 'text-destructive' => $record['role'] === 'owner'],
    ));

    // A string key applies its class only when the value is truthy, which is
    // Laravel's own @class contract and what v5's Blade compiles to.
    expect($classes)->toBe(['font-bold text-destructive', 'font-bold']);
});

it('accepts a literal conditional array, not only one a closure returned', function () {
    expect(classesOf(classedTable()->recordClasses(['a', 'b' => true, 'c' => false])))
        ->toBe(['a b', 'a b']);
});

it('omits the key for a closure that answers null, and for one that answers nothing applicable', function () {
    expect(classesOf(classedTable()->recordClasses(fn (): ?string => null)))->toBe([null, null]);
    expect(classesOf(classedTable()->recordClasses(fn (): array => ['x' => false])))->toBe([null, null]);
});

it('applies per row rather than per table, which is what makes it a record concern', function () {
    $classes = classesOf(classedTable()->recordClasses(
        fn (array $record): ?string => $record['role'] === 'owner' ? 'ring-1' : null,
    ));

    expect($classes)->toBe(['ring-1', null]);
});

it('refuses a resolved value that is not a class list, rather than writing "Array" into an attribute', function () {
    classedTable()->recordClasses(fn (): array => [['nested']])->toNode();
})->throws(InvalidArgumentException::class, 'a class list holds strings');

it('accepts an integer, since Laravel numbers a class list happily', function () {
    expect(classesOf(classedTable()->recordClasses(fn (): array => ['ok'])))->toBe(['ok', 'ok']);
});

// ---- recordActionsPosition() (ADR-0071's four cases, built by the amendment) ----

function positionedTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')->label('Name')])
        ->recordActions([Action::make('Edit')->url('/members/{key}/edit')])
        ->records([['_key' => '1', 'name' => 'Ada']]);
}

it('omits the position on a classic table, because after-columns is the mode default', function () {
    expect(rowChromeProps(positionedTable()))->not->toHaveKey('recordActionsPosition');
});

it('emits it for each of the three positions a classic table can honour', function () {
    foreach (['before-cells', 'before-columns', 'after-columns'] as $case) {
        $props = rowChromeProps(positionedTable()->recordActionsPosition($case));

        // after-columns is the default, so its absence IS its emission.
        $case === 'after-columns'
            ? expect($props)->not->toHaveKey('recordActionsPosition')
            : expect($props['recordActionsPosition'])->toBe($case);
    }
});

it('accepts the enum as well as the string, since v5s own setter takes both shapes', function () {
    $props = rowChromeProps(positionedTable()->recordActionsPosition(RecordActionsPosition::BeforeCells));

    expect($props['recordActionsPosition'])->toBe('before-cells');
});

it('resolves a closure, exactly as v5s position parameter does', function () {
    $props = rowChromeProps(positionedTable()->recordActionsPosition(fn (): RecordActionsPosition => RecordActionsPosition::BeforeColumns));

    expect($props['recordActionsPosition'])->toBe('before-columns');
});

it('refuses after-cells BY NAME, and says why it is not on offer', function () {
    expect(fn () => positionedTable()->recordActionsPosition('after-cells'))
        ->toThrow(InvalidArgumentException::class, 'differs from "after-columns" only when the checkbox moves to the trailing edge');
});

it('refuses a value that is not a case at all, listing the four that are', function () {
    expect(fn () => positionedTable()->recordActionsPosition('beside-cells'))
        ->toThrow(InvalidArgumentException::class, 'is not one of before-cells, before-columns, after-columns, after-content');
});

it('omits the position entirely on a table with no record actions to place', function () {
    // The positive control for every pin above is positionedTable() itself. A
    // table with nowhere to put actions must not carry a placement for them.
    $props = rowChromeProps(rowChromeTable()->recordActionsPosition('before-cells'));

    expect($props)->not->toHaveKey('recordActionsPosition')
        ->and($props)->not->toHaveKey('recordActions');
});

// The mode split, which is v5's own: its getter derives the default from the
// render mode rather than from a constant, and Oriel refuses a case its mode
// cannot honour where v5 accepts it and draws the nearest thing.

function layoutPositionedTable(): Table
{
    return Table::make('members')
        ->columns([Stack::make([TextColumn::make('name')->label('Name')])])
        ->recordActions([Action::make('Edit')->url('/members/{key}/edit')])
        ->records([['_key' => '1', 'name' => 'Ada']]);
}

it('defaults a columns-layout table to after-content, and omits that too', function () {
    $props = rowChromeProps(layoutPositionedTable());

    expect($props)->not->toHaveKey('recordActionsPosition')
        ->and(layoutPositionedTable()->getRecordActionsPosition())->toBe(RecordActionsPosition::AfterContent);
});

it('emits before-columns in columns-layout mode, the one case that means something there', function () {
    $props = rowChromeProps(layoutPositionedTable()->recordActionsPosition('before-columns'));

    expect($props['recordActionsPosition'])->toBe('before-columns');
});

it('refuses a cell position in columns-layout mode, where there are no cells', function () {
    expect(fn () => layoutPositionedTable()->recordActionsPosition('before-cells')->toNode())
        ->toThrow(InvalidArgumentException::class, 'columns-layout mode renders no table cells');

    expect(fn () => layoutPositionedTable()->recordActionsPosition('after-columns')->toNode())
        ->toThrow(InvalidArgumentException::class, 'columns-layout mode renders no table cells');
});

it('refuses after-content on a classic table, where there is no content flow to follow', function () {
    expect(fn () => positionedTable()->recordActionsPosition('after-content')->toNode())
        ->toThrow(InvalidArgumentException::class, 'which is the columns-layout position');
});

it('runs the mode guard at SERIALIZATION, so the call order cannot slip past it', function () {
    // columns() may be called after recordActionsPosition(), so the mode is not
    // known when the setter runs. This is the striped() precedent: its guard is
    // re-run in resolveProps() for the same reason.
    $table = Table::make('members')
        ->recordActionsPosition('before-cells')
        ->columns([Stack::make([TextColumn::make('name')->label('Name')])])
        ->recordActions([Action::make('Edit')->url('/members/{key}/edit')])
        ->records([['_key' => '1', 'name' => 'Ada']]);

    expect(fn () => $table->toNode())
        ->toThrow(InvalidArgumentException::class, 'columns-layout mode renders no table cells');
});
