<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

it('serializes a group as an action-group node carrying its actions in children', function () {
    $node = ActionGroup::make([
        Action::make('Send reminder')->action('/remind'),
        Action::make('Archive')->action('/archive'),
    ])->toNode();

    expect($node['type'])->toBe('action-group')
        ->and($node['children'])->toHaveCount(2)
        ->and($node['children'][0])->toBe(['type' => 'action', 'props' => ['label' => 'Send reminder', 'action' => '/remind']])
        ->and($node['children'][1]['props']['label'])->toBe('Archive');
});

it('always carries the localized open-menu trigger label on a top-level group', function () {
    $node = ActionGroup::make([Action::make('A')->action('/a')])->toNode();

    expect($node['props']['translations'])->toBe(['openMenu' => 'Open menu']);
});

it('renders a visible text trigger through label while keeping the trigger bag', function () {
    $node = ActionGroup::make([Action::make('A')->action('/a')])->label('Manage')->toNode();

    expect($node['props']['label'])->toBe('Manage')
        ->and($node['props']['translations'])->toBe(['openMenu' => 'Open menu']);
});

// hiddenLabel() reaches ActionGroup through the shared HasLabel concern, but
// its trigger is drawn from label() and an action group has no icon() API
// either, so suppressing the label would leave an invisible trigger.
it('rejects hiddenLabel on an action group, since its trigger has no icon to fall back on', function () {
    ActionGroup::make([Action::make('A')->action('/a')])->hiddenLabel();
})->throws(InvalidArgumentException::class, 'icon');

it('names a section header with label and suppresses the section trigger bag', function () {
    $node = ActionGroup::make([
        Action::make('A')->action('/a'),
        ActionGroup::make([Action::make('B')->action('/b')])->label('Danger zone'),
    ])->toNode();

    $section = $node['children'][1];

    expect($section['type'])->toBe('action-group')
        ->and($section['props'])->toBe(['label' => 'Danger zone'])
        ->and($section['props'])->not->toHaveKey('translations');
});

it('rejects an empty group at construction', function () {
    ActionGroup::make([]);
})->throws(InvalidArgumentException::class, 'An action group must contain at least one action.');

it('rejects an empty section at construction', function () {
    ActionGroup::make([
        ActionGroup::make([])->label('Empty section'),
    ]);
})->throws(InvalidArgumentException::class, 'An action group must contain at least one action.');

it('rejects nesting deeper than one section level', function () {
    ActionGroup::make([
        ActionGroup::make([
            ActionGroup::make([
                Action::make('Too deep')->action('/deep'),
            ]),
        ])->label('Section'),
    ]);
})->throws(InvalidArgumentException::class, 'nests at most one section level');

it('rejects an entry that is neither an action nor a group', function () {
    ActionGroup::make([Text::make('not an action')]);
})->throws(InvalidArgumentException::class, 'only actions and nested groups');

it('rejects a grouped action that declares both url and action', function () {
    ActionGroup::make([Action::make('Both')->url('/a')->action('/b')]);
})->throws(InvalidArgumentException::class);

it('accepts a mix of actions and groups in record actions', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('View')->url('/members/{key}'),
            ActionGroup::make([Action::make('Archive')->action('/members/{key}/archive')]),
        ])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    $actions = $node['props']['recordActions'];

    expect($actions)->toHaveCount(2)
        ->and($actions[0]['type'])->toBe('action')
        ->and($actions[1]['type'])->toBe('action-group')
        ->and($actions[1]['children'][0]['props']['action'])->toBe('/members/{key}/archive');
});

it('substitutes only the key placeholder through a grouped row action', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            ActionGroup::make([Action::make('Edit')->url('/members/{key}/edit')]),
        ])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props']['recordActions'][0]['children'][0]['props']['url'])->toBe('/members/{key}/edit');
});

it('rejects a grouped row action placeholder other than key', function () {
    Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            ActionGroup::make([Action::make('Edit')->url('/members/{id}/edit')]),
        ]);
})->throws(InvalidArgumentException::class, 'may only use the {key} placeholder');

it('rejects an illegal placeholder nested inside a section', function () {
    Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            ActionGroup::make([
                ActionGroup::make([Action::make('Delete')->action('/members/{slug}')])->label('Danger zone'),
            ]),
        ]);
})->throws(InvalidArgumentException::class, 'may only use the {key} placeholder');

it('omits a group in a page whose actions are all hidden', function () {
    $node = Stack::make()->schema([
        Text::make('kept'),
        ActionGroup::make([
            Action::make('Archive')->action('/archive')->hidden(),
            Action::make('Delete')->action('/delete')->visible(false),
        ]),
    ])->toNode();

    expect($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['type'])->toBe('text');
});

it('omits a group in record actions when every action is hidden, keeping visible siblings', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('View')->url('/members/{key}'),
            ActionGroup::make([
                Action::make('Archive')->action('/members/{key}/archive')->hidden(),
            ]),
        ])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    $actions = $node['props']['recordActions'];

    expect($actions)->toHaveCount(1)
        ->and($actions[0]['type'])->toBe('action')
        ->and($actions[0]['props']['label'])->toBe('View');
});

it('omits a section whose actions are all hidden while its visible siblings remain', function () {
    $node = ActionGroup::make([
        Action::make('Edit')->action('/edit'),
        ActionGroup::make([
            Action::make('Delete')->action('/delete')->hidden(),
        ])->label('Danger zone'),
    ])->toNode();

    expect($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['props']['label'])->toBe('Edit');
});

it('omits the record actions prop when every record action is hidden', function () {
    $node = Table::make('members')
        ->columns([TextColumn::make('name')])
        ->recordActions([
            ActionGroup::make([
                Action::make('Archive')->action('/members/{key}/archive')->hidden(),
            ]),
        ])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();

    expect($node['props'])->not->toHaveKey('recordActions');
});
