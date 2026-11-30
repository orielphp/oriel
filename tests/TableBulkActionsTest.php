<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/**
 * Records-based so it needs no request.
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
    BulkAction::make('Deactivate selected')->url('/users')->toNode();
})->throws(InvalidArgumentException::class, 'cannot navigate with url()');

// BulkAction adds no override of its own: this pins that Action's hiddenLabel
// refusal is inherited rather than silently bypassed by the subclass.
it('rejects hiddenLabel on a bulk action too, inherited from Action', function () {
    BulkAction::make('Deactivate selected')->hiddenLabel();
})->throws(InvalidArgumentException::class, 'icon');

it('serializes a bulk action with a form modal schema (ADR-0026 D1)', function () {
    $node = BulkAction::make('Change role')
        ->action('/members/change-role')
        ->modalHeading('Change role')
        ->modalSubmitActionLabel('Change role')
        ->schema([
            Select::make('role')->label('Role')->options(['member' => 'Member', 'admin' => 'Admin']),
        ])
        ->toNode();

    expect($node['type'])->toBe('bulk-action')
        ->and($node['props']['action'])->toBe('/members/change-role')
        ->and($node['props']['modal']->heading)->toBe('Change role')
        ->and($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['type'])->toBe('select')
        ->and($node['children'][0]['props']['name'])->toBe('role');
});

it('rejects a bulk action form field that collides with a selection key (ADR-0026 D2)', function (string $reserved) {
    BulkAction::make('Change')->action('/x')->schema([TextInput::make($reserved)]);
})->throws(InvalidArgumentException::class, 'collides with the selection payload')
    ->with(['records', 'mode', 'deselected']);

it('rejects a reserved field name nested inside a layout in a bulk action schema', function () {
    BulkAction::make('Change')->action('/x')->schema([
        Stack::make()->schema([TextInput::make('mode')]),
    ]);
})->throws(InvalidArgumentException::class, 'collides with the selection payload');

it('requires an action on a bulk action form modal, inheriting the Action rule', function () {
    BulkAction::make('Change')->schema([TextInput::make('reason')])->toNode();
})->throws(InvalidArgumentException::class, 'declares the action() it submits to');

it('rejects combining a confirmation and a form modal on a bulk action', function () {
    BulkAction::make('Change')->action('/x')->requiresConfirmation()->schema([TextInput::make('reason')]);
})->throws(InvalidArgumentException::class, 'either a confirmation or a form modal');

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

it('rejects a placeholder a toolbar action closure resolves to, at serialization', function () {
    bulkActionsTableNode([Action::make('Edit')->url(fn (): string => '/users/{key}')->postToUrl()]);
})->throws(InvalidArgumentException::class, 'cannot use the {key} placeholder');

it('rejects a placeholder a grouped toolbar action closure resolves to', function () {
    bulkActionsTableNode([
        ActionGroup::make([
            BulkAction::make('Deactivate')->url(fn (): string => '/users/{id}/deactivate')->postToUrl(),
        ])->label('More'),
    ]);
})->throws(InvalidArgumentException::class, 'cannot use the {id} placeholder');

it('accepts a toolbar action url a closure resolves to with no placeholder', function () {
    $node = bulkActionsTableNode([Action::make('Export')->url(fn (): string => '/users/export')->postToUrl()]);

    expect($node['props']['toolbarActions'][0]['props']['action'])->toBe('/users/export');
});

it('pulls the selection chrome into translations when a bulk action exists', function () {
    $node = bulkActionsTableNode([BulkAction::make('Deactivate')->action('/users/deactivate')]);

    $translations = $node['props']['translations'];

    expect($translations)->toHaveKeys(['selectedCount', 'clearSelection', 'selectRow', 'selectPage', 'bulkActions'])
        ->and($translations['selectedCount'])->toBe(':count selected')
        ->and($translations['bulkActions'])->toBe('Bulk actions');
});

it('pulls the select-all-matching chrome into translations when a bulk action exists', function () {
    // The select-all cluster rides the same hasBulkAction() gate, interpolated client side with
    // :total (the grand total).
    $node = bulkActionsTableNode([BulkAction::make('Deactivate')->action('/users/deactivate')]);

    $translations = $node['props']['translations'];

    expect($translations)->toHaveKeys(['selectAllMatching', 'allSelected'])
        ->and($translations['selectAllMatching'])->toBe('Select all :total')
        ->and($translations['allSelected'])->toBe('All :total selected');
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

it('lets a bulk action declare a reactive form, still refusing a field named like the selection', function (): void {
    expect(BulkAction::make('Archive')->action('/a')->schema([
        TextInput::make('reason')->visible(fn (Get $get): bool => $get('scope') === 'all'),
    ]))->toBeInstanceOf(BulkAction::class)
        ->and(fn () => BulkAction::make('Archive')->action('/a')->schema([TextInput::make('records')]))->toThrow(InvalidArgumentException::class, 'records');
});

it('deselects the records after completion on the three bulk presets, as v5 does', function (string $preset) {
    // v5 DeleteBulkAction.php:118, ForceDeleteBulkAction.php:118, RestoreBulkAction.php:122
    expect($preset::make()->action('/bulk')->toNode()['props']['deselectRecordsAfterCompletion'] ?? null)->toBeTrue()
        ->and(BulkAction::make('Close')->action('/bulk')->toNode()['props'])->not->toHaveKey('deselectRecordsAfterCompletion');
})->with([DeleteBulkAction::class, ForceDeleteBulkAction::class, RestoreBulkAction::class]);
