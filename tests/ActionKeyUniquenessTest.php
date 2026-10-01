<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Two actions of one scope with one key collide silently (the last wins), so the table refuses
 * them when it builds, naming the key and the scope (ADR-0123 D5).
 */
function akuTable(): Table
{
    return Table::make('aku')->records(fn (): array => [])->columns([TextColumn::make('name')]);
}

it('refuses a duplicate key among header actions, groups included', function (Closure $actions) {
    expect(fn () => akuTable()->headerActions($actions())->toNode())
        ->toThrow(InvalidArgumentException::class, 'Two header actions share the key "go"');
})->with([
    'flat' => [fn (): array => [Action::make('A')->key('go')->url('/a'), Action::make('B')->key('go')->url('/b')]],
    'in a group' => [fn (): array => [Action::make('A')->key('go')->url('/a'), ActionGroup::make([Action::make('B')->key('go')->url('/b')])->key('g')]],
]);

it('refuses two import actions on one table that keep the default key', function () {
    expect(fn () => akuTable()->headerActions([ImportAction::make(), ImportAction::make()])->toNode())
        ->toThrow(InvalidArgumentException::class, 'share the key "import"');
});

it('refuses a duplicate key among toolbar actions', function () {
    expect(fn () => akuTable()->toolbarActions([
        BulkAction::make('A')->key('mass')->action('/a'),
        BulkAction::make('B')->key('mass')->action('/b'),
    ])->toNode())->toThrow(InvalidArgumentException::class, 'Two toolbar actions share the key "mass"');
});

it('refuses a duplicate key among row actions that do not vary by record', function () {
    expect(fn () => akuTable()->recordActions([
        Action::make('A')->key('open')->url('/a/{key}'),
        Action::make('B')->key('open')->url('/b/{key}'),
    ])->toNode())->toThrow(InvalidArgumentException::class, 'Two row actions share the key "open"');
});

it('refuses an export key shared between a header and a toolbar action', function () {
    expect(fn () => akuTable()
        ->headerActions([ExportAction::make()->key('dump')])
        ->toolbarActions([ExportAction::make()->key('dump')])
        ->toNode())->toThrow(InvalidArgumentException::class, 'Two export actions share the key "dump"');
});

it('accepts distinct keys, unkeyed actions and one key used in different regions', function () {
    $props = akuTable()
        ->headerActions([Action::make('A')->key('go')->url('/a'), Action::make('B')->url('/b'), Action::make('C')->url('/c')])
        ->selectCurrentPageOnly()
        ->toolbarActions([BulkAction::make('D')->key('go')->action('/d')])
        ->recordActions([Action::make('E')->key('go')->url('/e/{key}')])
        ->toNode()['props'];

    expect($props)->toBeArray();
});
