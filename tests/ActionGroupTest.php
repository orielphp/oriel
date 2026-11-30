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

it('names a submenu trigger with label and suppresses the nested trigger bag', function () {
    $node = ActionGroup::make([
        Action::make('A')->action('/a'),
        ActionGroup::make([Action::make('B')->action('/b')])->label('Danger zone'),
    ])->toNode();

    $submenu = $node['children'][1];

    expect($submenu['type'])->toBe('action-group')
        ->and($submenu['props'])->toBe(['label' => 'Danger zone'])
        ->and($submenu['props'])->not->toHaveKey('translations');
});

it('rejects an empty group at construction', function () {
    ActionGroup::make([]);
})->throws(InvalidArgumentException::class, 'An action group must contain at least one action.');

it('rejects an empty nested group at construction', function () {
    ActionGroup::make([
        ActionGroup::make([])->label('Empty submenu'),
    ]);
})->throws(InvalidArgumentException::class, 'An action group must contain at least one action.');

// Depth is unbounded, as v5 recurses. The assertion walks all the way down rather than only
// checking construction survived, since a silently truncated tree would look the same from there.
it('nests submenus to any depth, as v5 recurses', function () {
    $node = ActionGroup::make([
        ActionGroup::make([
            ActionGroup::make([
                ActionGroup::make([
                    Action::make('Deep')->action('/deep'),
                ])->label('Third'),
            ])->label('Second'),
        ])->label('First'),
    ])->toNode();

    $first = $node['children'][0];
    $second = $first['children'][0];
    $third = $second['children'][0];

    expect($first['props'])->toBe(['label' => 'First'])
        ->and($second['props'])->toBe(['label' => 'Second'])
        ->and($third['props'])->toBe(['label' => 'Third'])
        ->and($third['children'][0]['props']['label'])->toBe('Deep');
});

it('flattens a nested group with dropdown(false), emitting only the explicit false', function () {
    $node = ActionGroup::make([
        Action::make('A')->action('/a'),
        ActionGroup::make([Action::make('B')->action('/b')])->dropdown(false),
    ])->toNode();

    $flat = $node['children'][1];

    expect($flat['props'])->toBe(['dropdown' => false])
        ->and($node['props'])->not->toHaveKey('dropdown');
});

it('rejects a submenu with no label, since its trigger is drawn from one', function () {
    ActionGroup::make([
        ActionGroup::make([Action::make('B')->action('/b')]),
    ])->toNode();
})->throws(InvalidArgumentException::class, 'whose trigger is drawn from label()');

it('rejects a label on a flattened group, which renders no heading', function () {
    ActionGroup::make([
        ActionGroup::make([Action::make('B')->action('/b')])->dropdown(false)->label('Danger zone'),
    ])->toNode();
})->throws(InvalidArgumentException::class, 'would never render');

it('rejects dropdown(false) on a root group, which has no parent to flatten into', function () {
    ActionGroup::make([Action::make('A')->action('/a')])->dropdown(false)->toNode();
})->throws(InvalidArgumentException::class, 'nothing to flatten into');

// The flag is a Closure like any other prop, resolved at serialization, so the guards see the
// resolved value.
it('resolves a Closure dropdown flag at serialization', function () {
    $node = ActionGroup::make([
        ActionGroup::make([Action::make('B')->action('/b')])->dropdown(fn (): bool => false),
    ])->toNode();

    expect($node['children'][0]['props'])->toBe(['dropdown' => false]);
});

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

it('carries a primary a color() closure resolves to on a grouped item, as a string primary, and only that', function () {
    $items = ActionGroup::make([
        Action::make('Feature')->action('/feature')->color(fn (): string => 'primary'),
        Action::make('Danger')->action('/danger')->color(fn (): string => 'danger'),
        Action::make('Gray')->action('/gray')->color('gray'),
    ])->toNode()['children'];

    expect($items[0]['props']['color'] ?? null)->toBe('primary')
        ->and($items[1]['props']['color'] ?? null)->toBe('danger')
        ->and($items[2]['props']['color'] ?? null)->toBe('gray')
        ->and(Action::make('Feature')->action('/feature')->color(fn (): string => 'primary')->toNode()['props'])->not->toHaveKey('color');
});

it('carries an explicit primary on a grouped item, which v5 tints, and still omits it outside a menu', function () {
    $items = ActionGroup::make([
        Action::make('Feature')->action('/feature')->color('primary'),
        Action::make('Plain')->action('/plain'),
    ])->toNode()['children'];

    expect($items[0]['props']['color'] ?? null)->toBe('primary')
        ->and($items[1]['props'])->not->toHaveKey('color')
        ->and(Action::make('Feature')->action('/feature')->color('primary')->toNode()['props'])->not->toHaveKey('color')
        ->and(ActionGroup::make([Action::make('Feature')->action('/feature')->color('primary')])->buttonGroup()->toNode()['children'][0]['props'])->not->toHaveKey('color');
});
