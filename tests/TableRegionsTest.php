<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Enums\TableRegion;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

function regionsTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records(fn (): array => [['_key' => '1', 'name' => 'Ada Lovelace']]);
}

it('carries no slots when no region is filled', function () {
    expect(regionsTable()->toNode())->not->toHaveKey('slots');

    expect(regionsTable()->footer([Text::make('Synced nightly.')])->toNode()['slots'])
        ->toBe(['footer' => [['type' => 'text', 'props' => ['content' => 'Synced nightly.']]]]);
});

it('drops a region whose nodes are all hidden', function () {
    $node = regionsTable()->toolbarEnd([Action::make('Export')->url('/export')->hidden()])->toNode();

    expect($node)->not->toHaveKey('slots');
});

it('refuses a bulk action in a region, as the header does', function (string $region) {
    expect(fn () => regionsTable()->{$region}([BulkAction::make('Archive')->action('/archive')]))
        ->toThrow(InvalidArgumentException::class, 'cannot go in the table\'s');

    expect(fn () => regionsTable()->{$region}([ActionGroup::make([BulkAction::make('Archive')->action('/archive')])]))
        ->toThrow(InvalidArgumentException::class);
})->with(['toolbarStart', 'toolbarEnd', 'aboveContent', 'belowContent', 'footer']);

it('hands a region action to the page\'s reactive search beside the table\'s own actions', function () {
    $export = Action::make('Export')->url('/export');

    expect(regionsTable()->aboveContent([$export])->actionSearchChildren())->toContain($export);
});

it('sends a filter\'s placement as its region\'s slot name, and nothing when it has none', function () {
    $filters = regionsTable()->filters([
        TernaryFilter::make('verified')->placement(fn (): TableRegion => TableRegion::ToolbarEnd),
        TernaryFilter::make('archived'),
    ])->toNode()['props']['filters'];

    expect($filters[0]['placement'])->toBe('toolbar-end')
        ->and($filters[1])->not->toHaveKey('placement');
});

it('refuses a placement that names no region of the table', function () {
    expect(fn () => TernaryFilter::make('verified')->placement('sidebar'))
        ->toThrow(InvalidArgumentException::class, 'is not one of the table\'s regions');

    expect(fn () => regionsTable()->filters([TernaryFilter::make('verified')->placement(fn (): string => 'sidebar')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'is not one of the table\'s regions');
});
