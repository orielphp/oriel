<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Serializes a one-column records table with the given toolbar actions
 * (ADR-0019). Records-based so it needs no request.
 *
 * @param  array<Action|ActionGroup>  $toolbarActions
 * @return array<string, mixed>
 */
function bulkActionsTableNode(array $toolbarActions): array
{
    return Table::make('users')
        ->columns([TextColumn::make('name')->label('Name')])
        ->toolbarActions($toolbarActions)
        ->records([['_key' => '1', 'name' => 'Ada Lovelace']])
        ->toNode();
}

it('serializes a bulk action as a distinct bulk-action node', function () {
    $node = BulkAction::make('Deactivate selected')->action('/users/deactivate')->toNode();

    expect($node['type'])->toBe('bulk-action')
        ->and($node['props']['label'])->toBe('Deactivate selected')
        ->and($node['props']['action'])->toBe('/users/deactivate');
});

it('rejects url() on a bulk action, since a selection cannot navigate', function () {
    BulkAction::make('Deactivate selected')->url('/users');
})->throws(InvalidArgumentException::class, 'cannot navigate with url()');

it('rejects a form modal on a bulk action in v1', function () {
    BulkAction::make('Deactivate selected')->schema([TextInput::make('reason')]);
})->throws(InvalidArgumentException::class, 'does not open a form modal');

it('accepts a plain action, a bulk action, and a group in one toolbar', function () {
    $node = bulkActionsTableNode([
        Action::make('New user')->action('/users'),
        BulkAction::make('Deactivate selected')->action('/users/deactivate'),
        ActionGroup::make([
            BulkAction::make('Archive selected')->action('/users/archive'),
        ])->label('More'),
    ]);

    $types = array_map(static fn (array $action): string => $action['type'], $node['props']['toolbarActions']);

    expect($types)->toBe(['action', 'bulk-action', 'action-group']);
});

it('rejects a {key} placeholder in a flat toolbar action', function () {
    bulkActionsTableNode([Action::make('Edit')->action('/users/{key}')]);
})->throws(InvalidArgumentException::class, 'cannot use the {key} placeholder');

it('rejects a {key} placeholder in a grouped toolbar action', function () {
    bulkActionsTableNode([
        ActionGroup::make([
            BulkAction::make('Deactivate')->action('/users/{key}/deactivate'),
        ])->label('More'),
    ]);
})->throws(InvalidArgumentException::class, 'cannot use the {key} placeholder');

it('rejects a placeholder in a toolbar action modal prefill url', function () {
    bulkActionsTableNode([
        Action::make('Edit')
            ->action('/users/edit')
            ->schema([TextInput::make('name')])
            ->prefill('/users/{key}/edit'),
    ]);
})->throws(InvalidArgumentException::class, 'cannot use the {key} placeholder');

it('pulls the selection chrome into translations when a bulk action exists', function () {
    $node = bulkActionsTableNode([BulkAction::make('Deactivate')->action('/users/deactivate')]);

    $translations = $node['props']['translations'];

    expect($translations)->toHaveKeys(['selectedCount', 'clearSelection', 'selectRow', 'selectPage', 'bulkActions'])
        ->and($translations['selectedCount'])->toBe(':count selected')
        ->and($translations['bulkActions'])->toBe('Bulk actions');
});

it('pulls the select-all-matching chrome into translations when a bulk action exists', function () {
    // The ADR-0022 D6 cluster rides the same hasBulkAction() gate, interpolated
    // client side with :total (the grand total).
    $node = bulkActionsTableNode([BulkAction::make('Deactivate')->action('/users/deactivate')]);

    $translations = $node['props']['translations'];

    expect($translations)->toHaveKeys(['selectAllMatching', 'allSelected', 'deselectAll'])
        ->and($translations['selectAllMatching'])->toBe('Select all :total')
        ->and($translations['allSelected'])->toBe('All :total selected')
        ->and($translations['deselectAll'])->toBe('Deselect all');
});

it('omits the selection chrome when the toolbar has only plain actions', function () {
    $node = bulkActionsTableNode([Action::make('New user')->action('/users')]);

    expect($node['props'])->toHaveKey('toolbarActions')
        ->and($node['props']['translations'])->not->toHaveKey('selectedCount');
});

it('detects a bulk action nested in a group for the selection chrome', function () {
    $node = bulkActionsTableNode([
        ActionGroup::make([
            BulkAction::make('Archive selected')->action('/users/archive'),
        ])->label('More'),
    ]);

    expect($node['props']['translations'])->toHaveKey('selectedCount');
});
