<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

// ADR-0025 (table-level reorder amendment): toggleable and toggledHiddenByDefault
// ride the column definition; reordering is a single table-level switch,
// reorderableColumns(), with fixed() the per-column opt out. Every manager flag
// is omitted when at its default, so a plain column and a plain table carry none
// of it.

afterEach(function () {
    TextColumn::flushConfiguration();
});

it('omits every manager flag from a plain column', function () {
    $wire = TextColumn::make('name')->toArray();

    expect($wire)->not->toHaveKey('toggleable')
        ->and($wire)->not->toHaveKey('toggledHiddenByDefault')
        ->and($wire)->not->toHaveKey('fixed');
});

it('carries toggleable and sets hidden-by-default through the second argument', function () {
    expect(TextColumn::make('name')->toggleable()->toArray())
        ->toHaveKey('toggleable', true)
        ->and(TextColumn::make('name')->toggleable()->toArray())->not->toHaveKey('toggledHiddenByDefault')
        ->and(TextColumn::make('name')->toggleable(isToggledHiddenByDefault: true)->toArray())
        ->toHaveKey('toggleable', true)
        ->toHaveKey('toggledHiddenByDefault', true);
});

it('emits toggledHiddenByDefault only nested under toggleable', function () {
    // Hidden-by-default is meaningless without toggleable, so a lone
    // toggledHiddenByDefault() emits nothing.
    expect(TextColumn::make('name')->toggledHiddenByDefault()->toArray())
        ->not->toHaveKey('toggleable')
        ->not->toHaveKey('toggledHiddenByDefault');
});

it('carries fixed when pinned and omits it by default (the reorderable default)', function () {
    // Columns are reorderable by default once the table opts in; fixed() is the
    // per-column opt out, the only per-column reorder key on the wire.
    expect(TextColumn::make('name')->fixed()->toArray())->toHaveKey('fixed', true)
        ->and(TextColumn::make('name')->toArray())->not->toHaveKey('fixed')
        ->and(TextColumn::make('name')->fixed(false)->toArray())->not->toHaveKey('fixed');
});

it('evaluates a closure fixed condition at serialization', function () {
    expect(TextColumn::make('name')->toggleable(fn (): bool => true)->toArray())->toHaveKey('toggleable', true)
        ->and(TextColumn::make('name')->fixed(fn (): bool => false)->toArray())->not->toHaveKey('fixed')
        ->and(TextColumn::make('name')->fixed(fn (): bool => true)->toArray())->toHaveKey('fixed', true);
});

it('exposes the evaluated manager state as public-read hooks', function () {
    $column = TextColumn::make('name')->toggleable()->fixed();

    expect($column->isToggleable)->toBeTrue()
        ->and($column->isFixed)->toBeTrue()
        ->and(TextColumn::make('other')->isToggleable)->toBeFalse()
        ->and(TextColumn::make('other')->isFixed)->toBeFalse();
});

it('pins a column type globally through configureUsing, still overridable per column', function () {
    // ADR-0025 / ADR-0013: an app that wants a column type always pinned registers
    // it once; a single column opts back into the reorderable region with fixed(false).
    TextColumn::configureUsing(fn (TextColumn $column) => $column->fixed());

    expect(TextColumn::make('name')->toArray())->toHaveKey('fixed', true)
        ->and(TextColumn::make('movable')->fixed(false)->toArray())->not->toHaveKey('fixed');
});

it('carries the table-level reorderableColumns flag when opted in and omits it by default', function () {
    $on = Table::make('users')
        ->reorderableColumns()
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props'];

    $off = Table::make('users')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props'];

    expect($on)->toHaveKey('reorderableColumns', true)
        ->and($off)->not->toHaveKey('reorderableColumns');
});

it('evaluates a closure reorderableColumns condition at serialization', function () {
    $props = Table::make('users')
        ->reorderableColumns(fn (): bool => false)
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props'];

    expect($props)->not->toHaveKey('reorderableColumns');
});

it('emits the keyboard reorder announcement chrome when the table is reorderable (ADR-0025 D5)', function () {
    // The live-region strings the renderer interpolates client side with the
    // column :label and its :position of :total, so the grab-and-move path is
    // announced without a mouse and the axe gate stays green.
    $translations = Table::make('users')
        ->reorderableColumns()
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada Lovelace']])
        ->toNode()['props']['translations'];

    expect($translations)
        ->toHaveKey('reorderColumn', 'Reorder :label')
        ->toHaveKey('reorderGrabbed', 'Grabbed :label. Position :position of :total. Use arrow keys to move, space to drop, escape to cancel.')
        ->toHaveKey('reorderMoved', 'Moved :label to position :position of :total.')
        ->toHaveKey('reorderDropped', 'Dropped :label at position :position of :total.')
        ->toHaveKey('reorderCancelled', 'Reordering cancelled. :label returned to position :position of :total.');
});

it('splits the manager gate: toggle chrome rides a toggleable column, reorder chrome rides the table flag', function () {
    // Reorderable-only: the reorder chrome is present, but there is no column
    // manager dropdown or toggle chrome, since no column is toggleable.
    $reorderOnly = Table::make('users')
        ->reorderableColumns()
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props']['translations'];

    expect($reorderOnly)->toHaveKey('reorderColumn')
        ->and($reorderOnly)->not->toHaveKey('columnManager')
        ->and($reorderOnly)->not->toHaveKey('toggleColumn');

    // Toggle-only: the manager and toggle chrome are present, but no reorder
    // chrome, since the table did not opt into reordering.
    $toggleOnly = Table::make('users')
        ->columns([TextColumn::make('name')->toggleable()])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props']['translations'];

    expect($toggleOnly)->toHaveKey('columnManager')
        ->toHaveKey('columnManagerReset')
        ->toHaveKey('toggleColumn')
        ->and($toggleOnly)->not->toHaveKey('reorderColumn')
        ->and($toggleOnly)->not->toHaveKey('reorderGrabbed');
});
