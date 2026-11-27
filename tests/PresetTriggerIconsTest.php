<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\ViewAction;

/*
 * v5's built in actions carry a trigger icon by where they are drawn (ADR-0163 amendment 4): a
 * `tableIcon()` in a table, a `groupedIcon()` in a group's menu, an `icon()` everywhere for the bulk
 * twins, detach and dissociate. An app's own icon() wins and icon(null) draws none.
 */

/** @return array<string, mixed> */
function ptiNode(Action|ActionGroup|Table $component): array
{
    return json_decode(json_encode($component->toNode(), JSON_THROW_ON_ERROR), associative: true, flags: JSON_THROW_ON_ERROR);
}

function ptiRowIcon(Action $action): ?string
{
    return ptiNode(Table::make('items')->records([['_key' => '1', 'name' => 'A']])->columns([TextColumn::make('name')])->recordActions([$action]))['props']['recordActions'][0]['props']['icon'] ?? null;
}

function ptiGroupedIcon(Action $action): ?string
{
    return ptiNode(ActionGroup::make([$action]))['children'][0]['props']['icon'] ?? null;
}

it('draws a record preset\'s table icon in a row and its grouped icon in a menu, as v5 does', function (Action $action, string $icon): void {
    expect(ptiRowIcon($action))->toBe($icon)
        ->and(ptiGroupedIcon($action))->toBe($icon);
})->with([
    'view' => [fn () => ViewAction::make()->modalContent([Text::make('A task')]), 'eye'],
    'delete' => [fn () => DeleteAction::make()->action('/x/{key}'), 'trash-2'],
    'force delete' => [fn () => ForceDeleteAction::make()->action('/x/{key}'), 'trash-2'],
    'restore' => [fn () => RestoreAction::make()->action('/x/{key}'), 'undo-2'],
    'replicate' => [fn () => ReplicateAction::make()->action('/x/{key}'), 'copy'],
]);

it('draws no icon on a record preset outside a table and a group, as v5 does (positive control above)', function (): void {
    expect(ptiNode(DeleteAction::make()->action('/x/1'))['props'])->not->toHaveKey('icon');
});

it('draws the bulk twins\' icon wherever they are drawn', function (BulkAction $action, string $icon): void {
    expect(ptiNode($action)['props']['icon'])->toBe($icon);
})->with([
    'delete' => [fn () => DeleteBulkAction::make()->action('/x'), 'trash-2'],
    'force delete' => [fn () => ForceDeleteBulkAction::make()->action('/x'), 'trash-2'],
    'restore' => [fn () => RestoreBulkAction::make()->action('/x'), 'undo-2'],
]);

it('draws the import action\'s grouped icon in a menu only', function (): void {
    $import = fn (): ImportAction => ImportAction::make()->action('/x');

    expect(ptiGroupedIcon($import()))->toBe('upload')
        ->and(ptiNode($import())['props'])->not->toHaveKey('icon')
        ->and(ptiGroupedIcon(ExportAction::make()->action('/x')))->toBeNull();
});

it('keeps an app\'s own icon over the preset\'s, and draws none for icon(null)', function (): void {
    expect(ptiRowIcon(DeleteAction::make()->action('/x/{key}')->icon('mail')))->toBe('mail')
        ->and(ptiGroupedIcon(DeleteAction::make()->action('/x/{key}')->icon('mail')))->toBe('mail')
        ->and(ptiRowIcon(DeleteAction::make()->action('/x/{key}')->icon(null)))->toBeNull()
        ->and(ptiGroupedIcon(DeleteAction::make()->action('/x/{key}')->icon(null)))->toBeNull()
        ->and(ptiNode(DeleteBulkAction::make()->action('/x')->icon(null))['props'])->not->toHaveKey('icon');
});

it('lets an app set or clear a table and grouped icon on any action', function (): void {
    expect(ptiRowIcon(Action::make('Open')->url('/x/{key}')->tableIcon('eye')))->toBe('eye')
        ->and(ptiGroupedIcon(Action::make('Open')->url('/x')->groupedIcon('eye')))->toBe('eye')
        ->and(ptiRowIcon(DeleteAction::make()->action('/x/{key}')->tableIcon(null)))->toBeNull();
});
