<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;

/**
 * recordAction(), as v5's: a row click opens the named row action, resolved per row onto `_recordAction`
 * for a row the action is drawn and enabled on, while a record url wins where both resolve.
 */
function recordActionTable(): Table
{
    return Table::make('comments')
        ->columns([TextColumn::make('title')])
        ->recordActions([
            Action::make('View')->key('view')->action('/comments/{key}')->requiresConfirmation()
                ->hidden(fn (array $record): bool => $record['locked']),
            ActionGroup::make([
                Action::make('Edit')->key('edit')->action('/comments/{key}/edit')->requiresConfirmation()
                    ->disabled(fn (array $record): bool => $record['locked']),
            ]),
        ])
        ->records([
            ['_key' => '1', 'title' => 'First', 'locked' => false],
            ['_key' => '2', 'title' => 'Second', 'locked' => true],
        ]);
}

it('names the row action a row click opens, per row', function () {
    $rows = recordActionTable()->recordAction('view')->toNode()['props']['rows'];

    expect($rows[0]['_recordAction'])->toBe('view')
        ->and($rows[1])->not->toHaveKey('_recordAction');
});

it('reaches a grouped action and leaves out a row the action is disabled on', function () {
    $rows = recordActionTable()->recordAction('edit')->toNode()['props']['rows'];

    expect($rows[0]['_recordAction'])->toBe('edit')
        ->and($rows[1])->not->toHaveKey('_recordAction');
});

it('takes a closure over the record, and null leaves the row unclickable', function () {
    $rows = recordActionTable()->recordAction(fn (array $record): ?string => $record['_key'] === '1' ? 'edit' : null)->toNode()['props']['rows'];

    expect($rows[0]['_recordAction'])->toBe('edit')
        ->and($rows[1])->not->toHaveKey('_recordAction');
});

it('lets a record url win over the record action, as v5 does', function () {
    $rows = recordActionTable()->recordAction('view')->recordUrl('/comments/{key}')->toNode()['props']['rows'];

    expect($rows[0]['_url'])->toBe('/comments/1')
        ->and($rows[0])->not->toHaveKey('_recordAction');
});

it('refuses a record action no row action carries', function () {
    recordActionTable()->recordAction('delete')->toNode();
})->throws(InvalidArgumentException::class, 'recordAction() names "delete"');

it('defaults to the first of view and edit drawn for the row with no url, as v5\'s list page and manager do', function () {
    $table = static fn (): Table => Table::make('payments')
        ->columns([TextColumn::make('title')])
        ->recordActions([
            Action::make('View')->key('view')->url('/payments/{key}'),
            Action::make('Edit')->key('edit')->action('/payments/{key}/edit')->requiresConfirmation(),
        ])
        ->records([['_key' => '1', 'title' => 'First']]);

    expect($table()->defaultRecordAction()->toNode()['props']['rows'][0]['_recordAction'])->toBe('edit')
        ->and($table()->recordAction(null)->defaultRecordAction()->toNode()['props']['rows'][0])->not->toHaveKey('_recordAction')
        ->and($table()->recordAction('view')->defaultRecordAction()->toNode()['props']['rows'][0]['_recordAction'])->toBe('view');
});
