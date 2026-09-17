<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\Layout\Stack as LayoutStack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

// ADR-0082, the table-level half: the search box's own words and timing, the
// columns-layout sort control's "no sort" option, and the empty state's icon
// and actions.

function chromeTable(): Table
{
    return Table::make('projects')
        ->columns([TextColumn::make('name')->searchable()])
        ->records([['_key' => '1', 'name' => 'Ada']]);
}

it('replaces the search chrome string in place rather than adding a second one', function () {
    $props = chromeTable()->searchPlaceholder('Find a project')->toNode()['props'];

    expect($props['translations']['search'])->toBe('Find a project')
        // No second key: the placeholder and the input's accessible name are one
        // string, so there is nothing for them to disagree about.
        ->and($props)->not->toHaveKey('searchPlaceholder')
        // POSITIVE CONTROL: without the setter the localized default is there.
        ->and(chromeTable()->toNode()['props']['translations']['search'])->toBe('Search');
});

it('omits the search timing levers at their defaults and carries them when set', function () {
    expect(chromeTable()->toNode()['props']['search'])->toBe(['enabled' => true])
        ->and(chromeTable()->searchDebounce(750)->toNode()['props']['search'])
        ->toBe(['enabled' => true, 'debounce' => 750])
        ->and(chromeTable()->searchOnBlur()->toNode()['props']['search'])
        ->toBe(['enabled' => true, 'onBlur' => true])
        ->and(chromeTable()->searchOnBlur(false)->toNode()['props']['search'])
        ->toBe(['enabled' => true]);
});

it('accepts a zero debounce and refuses a negative one', function () {
    expect(chromeTable()->searchDebounce(0)->toNode()['props']['search']['debounce'])->toBe(0);

    chromeTable()->searchDebounce(-1)->toNode();
})->throws(InvalidArgumentException::class, 'cannot be negative');

it('emits no search block at all on a table with nothing searchable', function () {
    // POSITIVE CONTROL for the gate: the levers ride the search object, so a
    // table that offers no search carries neither them nor it.
    $props = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->searchDebounce(750)
        ->searchOnBlur()
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode()['props'];

    expect($props)->not->toHaveKey('search');
});

it('replaces the columns-layout default sort label in place', function () {
    // The sort control only exists in columns-layout mode, which a table enters
    // by declaring a layout container rather than by a flag (ADR-0034 L1).
    $table = fn (): Table => Table::make('projects')
        ->columns([LayoutStack::make([TextColumn::make('name')->sortable()])])
        ->records([['_key' => '1', 'name' => 'Ada']]);

    expect($table()->defaultSortOptionLabel('No order')->toNode()['props']['translations']['sortNone'])->toBe('No order')
        ->and($table()->toNode()['props']['translations']['sortNone'])->toBe('Default order');
});

it('carries an empty-state icon and actions, and omits both when unset', function () {
    $props = chromeTable()
        ->emptyStateIcon('folder-plus')
        ->emptyStateActions([Action::make('New project')->url('/projects/create')])
        ->toNode()['props'];

    expect($props['emptyStateIcon'])->toBe('folder-plus')
        ->and($props['emptyStateActions'])->toHaveCount(1)
        ->and($props['emptyStateActions'][0]['type'])->toBe('action')
        ->and($props['emptyStateActions'][0]['props']['label'])->toBe('New project');

    $bare = chromeTable()->toNode()['props'];

    expect($bare)->not->toHaveKey('emptyStateIcon')
        ->and($bare)->not->toHaveKey('emptyStateActions')
        // POSITIVE CONTROL: the heading this pair sits with is always present.
        ->and($bare['emptyStateHeading'])->toBe('No records');
});

it('refuses a non-action in the empty state', function () {
    chromeTable()->emptyStateActions([TextColumn::make('name')]);
})->throws(InvalidArgumentException::class, 'empty-state action');

it('resolves closures for every table-level chrome member at serialization', function () {
    $props = chromeTable()
        ->searchPlaceholder(fn (): string => 'Resolved placeholder')
        ->searchDebounce(fn (): int => 900)
        ->searchOnBlur(fn (): bool => true)
        ->emptyStateIcon(fn (): string => 'inbox')
        ->toNode()['props'];

    expect($props['translations']['search'])->toBe('Resolved placeholder')
        ->and($props['search']['debounce'])->toBe(900)
        ->and($props['search']['onBlur'])->toBeTrue()
        ->and($props['emptyStateIcon'])->toBe('inbox');
});
