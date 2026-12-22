<?php

declare(strict_types=1);

use Oriel\Oriel\Navigation\NavigationGroup;
use Oriel\Oriel\Navigation\NavigationItem;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Oriel;
use Oriel\Oriel\Search\SearchRegistry;

/*
 * ADR-0181 slice 2: groups declared with Oriel::navigationGroups(), which fix a group's icon,
 * collapse behaviour and place, and the panel-wide collapsible switch.
 */

/** @return list<array<string, mixed>> */
function ngGroups(): array
{
    return OrielNavigation::share()['orielNavigation']()['groups'];
}

/** @return list<string|null> */
function ngLabels(): array
{
    return array_map(fn (array $group): ?string => $group['label'] ?? null, ngGroups());
}

function ngItem(string $label, string $group, int $sort = 0): NavigationItem
{
    return NavigationItem::make($label)->url('/'.strtolower($label))->group($group)->sort($sort);
}

beforeEach(function (): void {
    config()->set('oriel.search.resources', []);
    config()->set('oriel.search.path', __DIR__.'/Fixtures/NoResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\NoResources');
    config()->set('oriel.navigation.pages', []);
    Oriel::flush();
});

afterEach(function (): void {
    Oriel::flush();
    SearchRegistry::flush();
    OrielNavigation::flush();
});

it('sends a declared group with its icon and collapse flags, and nothing for what it did not set', function (): void {
    Oriel::navigationItems([ngItem('One', 'Plain'), ngItem('Two', 'Iconic'), ngItem('Three', 'Shut'), ngItem('Four', 'Fixed')]);
    Oriel::navigationGroups([
        NavigationGroup::make('Plain'),
        NavigationGroup::make('Iconic')->icon('shopping-bag'),
        NavigationGroup::make('Shut')->collapsed(),
        NavigationGroup::make('Fixed')->collapsible(false),
    ]);

    expect(array_map(fn (array $group): array => array_diff_key($group, ['items' => 1]), ngGroups()))->toBe([
        ['label' => 'Plain'],
        ['label' => 'Iconic', 'icon' => 'shopping-bag'],
        ['label' => 'Shut', 'collapsed' => true],
        ['label' => 'Fixed', 'collapsible' => false],
    ]);
});

it('lets collapsible(false) after collapsed() win, as v5 does', function (): void {
    Oriel::navigationItems([ngItem('One', 'Shut')]);
    Oriel::navigationGroups([NavigationGroup::make('Shut')->collapsed()->collapsible(false)]);

    expect(ngGroups()[0])->toBe(['label' => 'Shut', 'collapsible' => false, 'items' => [['label' => 'One', 'url' => '/one']]]);
});

it('orders declared groups as declared, before the groups only items name, whatever the item sort', function (): void {
    Oriel::navigationItems([ngItem('A', 'Alpha', -9), ngItem('B', 'Beta', 5), ngItem('C', 'Gamma', 1), ngItem('D', 'Delta', 3)]);

    expect(ngLabels())->toBe(['Alpha', 'Gamma', 'Delta', 'Beta']);

    Oriel::navigationGroups(['Beta', NavigationGroup::make('Gamma')]);

    expect(ngLabels())->toBe(['Beta', 'Gamma', 'Alpha', 'Delta']);
});

it('keeps the ungrouped list first and leaves a declared group with no items out', function (): void {
    Oriel::navigationItems([NavigationItem::make('Home')->url('/home'), ngItem('A', 'Alpha')]);
    Oriel::navigationGroups(['Empty', 'Alpha']);

    expect(ngLabels())->toBe([null, 'Alpha']);
});

it('resolves a group closure when the navigation is built', function (): void {
    $shut = false;
    Oriel::navigationItems([ngItem('A', 'Alpha')]);
    Oriel::navigationGroups([NavigationGroup::make(fn (): string => 'Alpha')->icon(fn (): string => 'star')->collapsed(function () use (&$shut): bool {
        return $shut;
    })]);

    expect(ngGroups()[0])->toMatchArray(['label' => 'Alpha', 'icon' => 'star'])->not->toHaveKey('collapsed');

    $shut = true;

    expect(ngGroups()[0]['collapsed'])->toBeTrue();
});

it('turns collapsing off panel wide, for declared and undeclared groups, but never for the ungrouped list', function (): void {
    Oriel::navigationItems([NavigationItem::make('Home')->url('/home'), ngItem('A', 'Alpha'), ngItem('B', 'Beta'), ngItem('C', 'Gamma')]);
    Oriel::navigationGroups([NavigationGroup::make('Beta')->collapsible(), NavigationGroup::make('Gamma')]);
    Oriel::collapsibleNavigationGroups(false);

    expect(array_map(fn (array $group): array => array_diff_key($group, ['items' => 1]), ngGroups()))->toBe([
        [],
        ['label' => 'Beta'],
        ['label' => 'Gamma', 'collapsible' => false],
        ['label' => 'Alpha', 'collapsible' => false],
    ]);
});

it('ends a group declaration and the panel switch with the request that made them', function (): void {
    Oriel::navigationItems([ngItem('A', 'Alpha')]);
    Oriel::navigationGroups([NavigationGroup::make('Alpha')->icon('star')]);
    Oriel::collapsibleNavigationGroups(false);

    expect(ngGroups()[0])->toHaveKey('icon');

    app()->forgetScopedInstances();
    Oriel::navigationItems([ngItem('A', 'Alpha')]);

    expect(array_diff_key(ngGroups()[0], ['items' => 1]))->toBe(['label' => 'Alpha']);
});

it('sends a group\'s sidebar and topbar bags as the author wrote them, folded in declaration order, and nothing when unset', function (): void {
    Oriel::navigationItems([ngItem('A', 'Alpha'), ngItem('B', 'Beta')]);
    Oriel::navigationGroups([
        NavigationGroup::make('Alpha')
            ->extraSidebarAttributes(['class' => 'one', 'data-a' => '1'])
            ->extraSidebarAttributes(['class' => 'two'], merge: true)
            ->extraTopbarAttributes(fn (): array => ['data-top' => 'yes']),
        NavigationGroup::make('Beta'),
    ]);

    $groups = ngGroups();

    expect($groups[0])->toMatchArray(['extraSidebarAttributes' => ['class' => 'two', 'data-a' => '1'], 'extraTopbarAttributes' => ['data-top' => 'yes']])
        ->and($groups[1])->not->toHaveKey('extraSidebarAttributes')->not->toHaveKey('extraTopbarAttributes');
});

it('replaces earlier bags without merge, and refuses a name that cannot be an attribute or a closure that returns no array', function (): void {
    Oriel::navigationItems([ngItem('A', 'Alpha')]);
    Oriel::navigationGroups([NavigationGroup::make('Alpha')->extraSidebarAttributes(['data-a' => '1'])->extraSidebarAttributes(['data-b' => '2'])]);

    expect(ngGroups()[0]['extraSidebarAttributes'])->toBe(['data-b' => '2'])
        ->and(fn () => NavigationGroup::make('X')->extraTopbarAttributes(['bad name' => '1']))->toThrow(InvalidArgumentException::class, 'cannot be an HTML attribute name')
        ->and(fn () => NavigationGroup::make('X')->extraSidebarAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');

    Oriel::navigationGroups([NavigationGroup::make('Alpha')->extraSidebarAttributes(fn (): string => 'nope')]);

    expect(fn () => ngGroups())->toThrow(InvalidArgumentException::class, 'must return an array');

    Oriel::navigationGroups([NavigationGroup::make('Alpha')->extraTopbarAttributes(fn (): array => ['bad name' => '1'])]);

    expect(fn () => ngGroups())->toThrow(InvalidArgumentException::class, 'cannot be an HTML attribute name');
});
