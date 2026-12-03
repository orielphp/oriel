<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A write posted to the page is drawn only when every group around its action draws. The walk the
 * authorization checks share (Table::walkActions) asks a group before it descends, so an action
 * under a hidden group is refused and found by no drawn match.
 */
function tagTable(bool $groupHidden): Table
{
    return Table::make('rows')->headerActions([
        ActionGroup::make([Action::make('Remove')->key('remove')->action('/rows/remove')])->hidden($groupHidden),
    ]);
}

it('refuses the write of an action whose group draws hidden, and allows it once the group draws', function (): void {
    expect(tagTable(groupHidden: true)->refusesUnauthorizedWrite('/rows/remove', 'post'))->toBeTrue()
        ->and(tagTable(groupHidden: false)->refusesUnauthorizedWrite('/rows/remove', 'post'))->toBeFalse();
});

it('finds no drawn action under a hidden group, and finds it once the group draws', function (): void {
    expect(tagTable(groupHidden: true)->drawnActionFor('/rows/remove', 'post'))->toBeNull()
        ->and(tagTable(groupHidden: false)->drawnActionFor('/rows/remove', 'post'))->toBeInstanceOf(Action::class);
});
