<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Enums\Width;

// ADR-0148: buttonGroup() draws the group's actions inline as one segmented run, as v5's
// ActionGroup::toEmbeddedHtml() does, so it carries no trigger and no menu, and refuses what would
// reach either.

function abgGroup(): ActionGroup
{
    return ActionGroup::make([
        Action::make('Edit')->action('/posts/1/edit'),
        Action::make('Duplicate')->action('/posts/1/duplicate'),
    ]);
}

/** @return array<string, mixed> */
function abgNode(ActionGroup $group): array
{
    return json_decode((string) json_encode($group->toNode()), true);
}

it('draws a button group as its actions with no trigger chrome on the wire', function (): void {
    $node = abgNode(abgGroup()->buttonGroup());

    expect($node['props'])->toBe(['buttonGroup' => true])
        ->and(array_column(array_column($node['children'], 'props'), 'label'))->toBe(['Edit', 'Duplicate']);
});

it('carries the group label as the run\'s accessible name, and omits the flag by default', function (): void {
    expect(abgNode(abgGroup()->label('Post actions')->buttonGroup())['props'])->toBe(['label' => 'Post actions', 'buttonGroup' => true])
        ->and(abgNode(abgGroup()->buttonGroup(fn (): bool => false))['props'])->not->toHaveKey('buttonGroup')
        ->and(abgNode(abgGroup())['props'])->toHaveKey('translations');
});

it('refuses trigger chrome on a button group, which draws no trigger', function (string $setter, mixed $value): void {
    $group = abgGroup();
    $value === null ? $group->{$setter}() : $group->{$setter}($value);

    expect(fn () => $group->buttonGroup()->toNode())
        ->toThrow(InvalidArgumentException::class, 'A button group draws its actions inline and has no trigger, so its icon(), iconPosition(), iconButton(), size() and tooltip() would reach nothing. Drop buttonGroup(), or drop them.');
})->with([
    'icon' => ['icon', 'check'],
    'iconPosition' => ['iconPosition', 'after'],
    'iconButton' => ['iconButton', null],
    'size' => ['size', 'sm'],
    'tooltip' => ['tooltip', 'More'],
]);

it('refuses the trigger bag and the menu geometry on a button group', function (): void {
    expect(fn () => abgGroup()->extraAttributes(['data-testid' => 'x'])->buttonGroup()->toNode())
        ->toThrow(InvalidArgumentException::class, 'A button group draws its actions inline and has no trigger, so extraAttributes() would reach nothing. Drop buttonGroup(), or drop the attributes.')
        ->and(fn () => abgGroup()->dropdownPlacement('top')->dropdownWidth(Width::Small)->buttonGroup()->toNode())
        ->toThrow(InvalidArgumentException::class, 'A button group draws its actions inline and has no menu, so its geometry (dropdownSide, dropdownWidth) would reach nothing. Drop buttonGroup(), or drop the geometry.');
});

it('takes the same chrome and geometry on the same group drawn as a dropdown', function (): void {
    // POSITIVE CONTROL for the two refusals above: without buttonGroup() each option serializes.
    $props = abgNode(abgGroup()->label('Post actions')->icon('check')->size('sm')->tooltip('More')->extraAttributes(['data-testid' => 'x'])->dropdownPlacement('top')->dropdownWidth(Width::Small))['props'];

    expect($props)->toMatchArray(['label' => 'Post actions', 'icon' => 'check', 'size' => 'sm', 'tooltip' => 'More', 'extraAttributes' => ['data-testid' => 'x'], 'dropdownSide' => 'top', 'dropdownWidth' => 'sm'])
        ->and(abgNode(abgGroup()->iconButton()->label('Post actions'))['props'])->toHaveKey('variant', 'iconButton');
});

it('refuses buttonGroup() on a nested group, a flattened entry and a bulk action inside one', function (): void {
    expect(fn () => ActionGroup::make([abgGroup()->label('More')->buttonGroup()])->toNode())
        ->toThrow(InvalidArgumentException::class, 'buttonGroup() draws a root group inline')
        ->and(fn () => ActionGroup::make([Action::make('Edit')->action('/edit'), abgGroup()->dropdown(false)])->buttonGroup()->toNode())
        ->toThrow(InvalidArgumentException::class, 'A button group draws each entry as a button')
        ->and(fn () => ActionGroup::make([Action::make('Edit')->action('/edit'), BulkAction::make('Delete')->action('/delete')])->buttonGroup()->toNode())
        ->toThrow(InvalidArgumentException::class, 'A button group cannot hold a bulk action');
});

it('draws a labelled nested group inside a button group as its own menu trigger, chrome and all', function (): void {
    $node = abgNode(ActionGroup::make([
        Action::make('Edit')->action('/edit'),
        abgGroup()->label('More')->icon('ellipsis')->tooltip('More actions')->dropdownPlacement('bottom-end'),
    ])->buttonGroup());

    expect($node['props'])->toBe(['buttonGroup' => true])
        ->and($node['children'][1]['props'])->toMatchArray(['label' => 'More', 'icon' => 'ellipsis', 'tooltip' => 'More actions', 'dropdownSide' => 'bottom', 'dropdownAlign' => 'end']);
});
