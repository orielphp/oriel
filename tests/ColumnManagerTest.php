<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

// ADR-0025: the column manager wire. toggleable, toggledHiddenByDefault, and
// reorderable ride the column definition and are omitted when at their default,
// so a plain column carries none of them.

afterEach(function () {
    TextColumn::flushConfiguration();
});

it('omits every manager flag from a plain column', function () {
    $wire = TextColumn::make('name')->toArray();

    expect($wire)->not->toHaveKey('toggleable')
        ->and($wire)->not->toHaveKey('toggledHiddenByDefault')
        ->and($wire)->not->toHaveKey('reorderable');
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

it('carries reorderable when opted in and omits it when fixed (the default)', function () {
    expect(TextColumn::make('name')->reorderable()->toArray())->toHaveKey('reorderable', true)
        ->and(TextColumn::make('name')->toArray())->not->toHaveKey('reorderable')
        ->and(TextColumn::make('name')->fixed()->toArray())->not->toHaveKey('reorderable')
        ->and(TextColumn::make('name')->reorderable()->fixed()->toArray())->not->toHaveKey('reorderable');
});

it('evaluates a closure manager condition at serialization', function () {
    expect(TextColumn::make('name')->toggleable(fn (): bool => true)->toArray())->toHaveKey('toggleable', true)
        ->and(TextColumn::make('name')->reorderable(fn (): bool => false)->toArray())->not->toHaveKey('reorderable');
});

it('exposes the evaluated manager state as public-read hooks', function () {
    $column = TextColumn::make('name')->toggleable()->reorderable();

    expect($column->isToggleable)->toBeTrue()
        ->and($column->isReorderable)->toBeTrue()
        ->and(TextColumn::make('other')->isToggleable)->toBeFalse();
});

it('flips the reorderable default globally through configureUsing, still overridable per column', function () {
    // ADR-0025 / ADR-0013: an app that prefers reorderable-by-default registers
    // it once; a single column opts back out with fixed().
    TextColumn::configureUsing(fn (TextColumn $column) => $column->reorderable());

    expect(TextColumn::make('name')->toArray())->toHaveKey('reorderable', true)
        ->and(TextColumn::make('pinned')->fixed()->toArray())->not->toHaveKey('reorderable');
});

it('emits the keyboard reorder announcement chrome for a manageable table (ADR-0025 D5)', function () {
    // The live-region strings the renderer interpolates client side with the
    // column :label and its :position of :total, so the grab-and-move path is
    // announced without a mouse and the axe gate stays green.
    $translations = Table::make('users')
        ->columns([TextColumn::make('name')->reorderable()])
        ->records([['_key' => '1', 'name' => 'Ada Lovelace']])
        ->toNode()['props']['translations'];

    expect($translations)
        ->toHaveKey('reorderGrabbed', 'Grabbed :label. Position :position of :total. Use arrow keys to move, space to drop, escape to cancel.')
        ->toHaveKey('reorderMoved', 'Moved :label to position :position of :total.')
        ->toHaveKey('reorderDropped', 'Dropped :label at position :position of :total.')
        ->toHaveKey('reorderCancelled', 'Reordering cancelled. :label returned to position :position of :total.');
});

it('omits the reorder announcement chrome when no column is manageable', function () {
    $translations = Table::make('users')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada Lovelace']])
        ->toNode()['props']['translations'];

    expect($translations)->not->toHaveKey('reorderGrabbed');
});
