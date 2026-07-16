<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;

it('omits a child whose visible() closure resolves false', function () {
    $node = Stack::make()->schema([
        Text::make('shown'),
        Text::make('hidden')->visible(fn () => false),
    ])->toNode();

    expect($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['props']['content'])->toBe('shown');
});

it('omits a child marked hidden()', function () {
    $node = Stack::make()->schema([
        Text::make('shown'),
        Text::make('hidden')->hidden(),
    ])->toNode();

    expect($node['children'])->toHaveCount(1);
});

it('combines visible and hidden as visible AND NOT hidden', function () {
    // hidden() wins when both are set true, since a component must be both
    // visible and not hidden to serialize.
    $node = Stack::make()->schema([
        Text::make('a')->visible()->hidden(),
    ])->toNode();

    expect($node)->toBe(['type' => 'stack']);
});

it('never evaluates a hidden component\'s own subtree', function () {
    $spyCalled = false;

    $node = Stack::make()->schema([
        Stack::make()
            ->hidden()
            ->schema([
                Text::make('never')->visible(function () use (&$spyCalled): bool {
                    $spyCalled = true;

                    return true;
                }),
            ]),
        Text::make('kept'),
    ])->toNode();

    expect($spyCalled)->toBeFalse()
        ->and($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['props']['content'])->toBe('kept');
});

it('does not gate the root component\'s own visibility', function () {
    expect(Text::make('root')->hidden()->toNode())->toBe([
        'type' => 'text',
        'props' => ['content' => 'root'],
    ]);
});

it('omits an invisible slot entry', function () {
    $node = Card::make()
        ->header([Text::make('hidden')->hidden()])
        ->toNode();

    expect($node)->toBe(['type' => 'card']);
});

it('still emits an action group node whose every child resolves invisible', function () {
    $node = ActionGroup::make([
        Action::make('Gone')->action('/x')->hidden(),
    ])->toNode();

    expect($node)->not->toHaveKey('children');
});
