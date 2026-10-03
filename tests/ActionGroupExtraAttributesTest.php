<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

// An action group's own bag lands on its trigger: the button a root group opens its menu from, and
// the submenu trigger a nested group draws inside its parent. A group that dropdown(false) flattens
// has no trigger, so it refuses the bag rather than dropping it.

function groupProps(ActionGroup $group): array
{
    return json_decode((string) json_encode($group->toNode()['props'] ?? []), true);
}

it('carries a trigger bag and omits it when the author set none', function (): void {
    expect(groupProps(ActionGroup::make([Action::make('A')->action('/a')])))->not->toHaveKey('extraAttributes')
        ->and(groupProps(ActionGroup::make([Action::make('A')->action('/a')])->extraAttributes(['data-testid' => 'menu']))['extraAttributes'])
        ->toBe(['data-testid' => 'menu']);
});

it('replaces by default, merges on request, and resolves a closure once', function (): void {
    $props = groupProps(
        ActionGroup::make([Action::make('A')->action('/a')])
            ->extraAttributes(['data-a' => '1'])
            ->extraAttributes(['data-b' => '2'])
            ->extraAttributes(fn (): array => ['data-c' => '3'], merge: true),
    );

    expect($props['extraAttributes'])->toBe(['data-b' => '2', 'data-c' => '3']);
});

it('carries the bag on a nested group, which draws a submenu trigger', function (): void {
    $node = ActionGroup::make([
        ActionGroup::make([Action::make('B')->action('/b')])->label('More')->extraAttributes(['data-testid' => 'submenu']),
        Action::make('A')->action('/a'),
    ])->toNode();

    expect($node['children'][0]['props']['extraAttributes'])->toEqual((object) ['data-testid' => 'submenu'])
        ->and($node['props'] ?? [])->not->toHaveKey('extraAttributes');
});

it('passes hostile attributes through raw, which is the rule of the channel', function (): void {
    $hostile = ['onclick' => 'alert(1)', 'style' => 'position:fixed;inset:0', 'formaction' => 'https://evil.test/', 'href' => 'javascript:alert(2)', 'srcdoc' => '<script>alert(3)</script>'];

    expect(groupProps(ActionGroup::make([Action::make('A')->action('/a')])->extraAttributes($hostile))['extraAttributes'])->toBe($hostile);
});

it('refuses a list where a map was meant', function (): void {
    expect(fn () => ActionGroup::make([Action::make('A')->action('/a')])->extraAttributes(['data-flag']))
        ->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('refuses the bag on a flattened group, which draws no trigger, and builds the same group without it', function (): void {
    $flattened = fn (): ActionGroup => ActionGroup::make([Action::make('B')->action('/b')])->dropdown(false);

    $parent = fn (ActionGroup $inner): ActionGroup => ActionGroup::make([$inner, Action::make('A')->action('/a')]);

    expect(fn () => $parent($flattened()->extraAttributes(['data-testid' => 'x']))->toNode())
        ->toThrow(InvalidArgumentException::class, 'flattened');

    // POSITIVE CONTROL: the same flattened group with no bag builds.
    expect($parent($flattened())->toNode()['type'])->toBe('action-group');
});
