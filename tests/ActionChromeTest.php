<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Enums\Width;

// ADR-0082, the actions half: the trigger's chrome, the group's dropdown
// geometry, and the seventh preset.

it('carries the trigger chrome and omits every member at its default', function () {
    $bare = Action::make('Save')->action('/save')->toNode()['props'];

    expect($bare)->not->toHaveKey('outlined')
        ->and($bare)->not->toHaveKey('badge')
        ->and($bare)->not->toHaveKey('badgeColor')
        ->and($bare)->not->toHaveKey('keyBindings');

    $dressed = Action::make('Save')
        ->action('/save')
        ->outlined()
        ->badge(3)
        ->badgeColor('danger')
        ->keyBindings('mod+s')
        ->toNode()['props'];

    expect($dressed['outlined'])->toBeTrue()
        ->and($dressed['badge'])->toBe(3)
        ->and($dressed['badgeColor'])->toBe('danger')
        ->and($dressed['keyBindings'])->toBe(['mod+s']);
});

it('refuses a badge colour with no badge to colour', function () {
    Action::make('Save')->action('/save')->badgeColor('danger')->toNode();
})->throws(InvalidArgumentException::class, 'badgeColor()');

it('clears a badge rather than drawing an empty one', function () {
    expect(Action::make('Save')->action('/save')->badge(3)->badge(null)->toNode()['props'])
        ->not->toHaveKey('badge');
});

it('takes one binding or a list, and validates each where it is written', function () {
    expect(Action::make('Save')->action('/save')->keyBindings(['mod+s', 'ctrl+enter'])->toNode()['props']['keyBindings'])
        ->toBe(['mod+s', 'ctrl+enter']);
});

it('refuses a sequence, an unknown modifier, an unknown key, and an empty binding', function (string $binding, string $needle) {
    expect(fn () => Action::make('Save')->action('/save')->keyBindings($binding))
        ->toThrow(InvalidArgumentException::class, $needle);
})->with([
    ['g i', 'SEQUENCE'],
    ['hyper+s', 'Unknown modifier'],
    ['mod+banana', 'Unknown key'],
    ['mod+', 'names modifiers and no key'],
    ['   ', 'non-empty string'],
]);

it('splits a placement into the side and alignment the panel takes', function () {
    $group = fn (): ActionGroup => ActionGroup::make([Action::make('One')->action('/one')]);

    expect($group()->dropdownPlacement('top-start')->toNode()['props'])
        ->toMatchArray(['dropdownSide' => 'top', 'dropdownAlign' => 'start'])
        // A bare side centres, which is v5's meaning and the panel's own
        // default, so the alignment carries no key.
        ->and($group()->dropdownPlacement('left')->toNode()['props'])
        ->toMatchArray(['dropdownSide' => 'left'])
        ->and($group()->dropdownPlacement('left')->toNode()['props'])->not->toHaveKey('dropdownAlign');
});

it('refuses a placement outside the vocabulary', function () {
    ActionGroup::make([Action::make('One')->action('/one')])->dropdownPlacement('diagonal');
})->throws(InvalidArgumentException::class, 'Unknown dropdown placement');

it('carries the rest of the dropdown geometry, each omitted at its default', function () {
    $props = ActionGroup::make([Action::make('One')->action('/one')])
        ->dropdownAutoPlacement()
        ->dropdownWidth(Width::Small)
        ->dropdownMaxHeight('20rem')
        ->dropdownOffset(12)
        ->tooltip('More actions')
        ->buttonGroup()
        ->toNode()['props'];

    expect($props)->toMatchArray([
        'dropdownAutoPlacement' => true,
        'dropdownWidth' => 'sm',
        'dropdownMaxHeight' => '20rem',
        'dropdownOffset' => 12,
        'tooltip' => 'More actions',
        'buttonGroup' => true,
    ]);

    $bare = ActionGroup::make([Action::make('One')->action('/one')])->toNode()['props'];

    foreach (['dropdownAutoPlacement', 'dropdownWidth', 'dropdownMaxHeight', 'dropdownOffset', 'tooltip', 'buttonGroup'] as $key) {
        expect($bare)->not->toHaveKey($key);
    }
});

it('refuses a negative dropdown offset', function () {
    ActionGroup::make([Action::make('One')->action('/one')])->dropdownOffset(-1);
})->throws(InvalidArgumentException::class, 'cannot be negative');

it('refuses geometry on a group that draws no menu', function () {
    // dropdown(false) is legal only on a NESTED group, where it flattens into
    // the parent's menu, so the group under test is reached through a parent.
    // A flattened group draws no panel of its own, which is what makes a width
    // on one a prop nothing reads.
    ActionGroup::make([
        ActionGroup::make([Action::make('One')->action('/one')])
            ->dropdown(false)
            ->dropdownWidth(Width::Small),
    ])->toNode();
})->throws(InvalidArgumentException::class, 'draws no menu');

it('ships the replicate preset as a label, a key and a verb, leaving the copy to the app', function () {
    $node = ReplicateAction::make()->action('/projects/{key}/replicate')->toNode();
    $props = $node['props'];

    // The key is the NODE's own, beside type and props, which is where a row
    // reads it from when it hides an action by name (ADR-0080 D1a).
    expect($props['label'])->toBe('Replicate')
        ->and($node['key'])->toBe('replicate')
        // POST is the default verb, so the preset names none and the wire
        // carries none, which is canonical form rather than an omission.
        ->and($props)->not->toHaveKey('method')
        ->and($props['action'])->toBe('/projects/{key}/replicate')
        // No icon: Action has no icon surface to give one (Action.php:294).
        ->and($props)->not->toHaveKey('icon')
        // No confirmation by default, matching v5, which opens no dialog for a
        // copy the way it does for a delete.
        ->and($props)->not->toHaveKey('modal');
});

it('lets an application configure the replicate preset the way it configures the others', function () {
    $node = ReplicateAction::make()->action('/x')->label('Duplicate')->color('gray')->toNode();

    expect($node['props'])->toMatchArray(['label' => 'Duplicate', 'color' => 'gray'])
        ->and($node['key'])->toBe('replicate');
});
