<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Navigation\NavigationItem;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Oriel;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Search\SearchRegistry;

/*
 * ADR-0181 slice 3: $navigationParentItem and NavigationItem::parentItem() nest an item one level
 * under another item of the same group, named by its label, as v5 does.
 */

class NpParentPage extends Page
{
    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $navigationIcon = 'settings';

    protected static ?string $navigationGroup = 'Admin';

    protected function content(): array
    {
        return [Text::make('settings')];
    }
}

class NpChildPage extends Page
{
    protected static ?string $navigationLabel = 'Security';

    protected static ?string $navigationGroup = 'Admin';

    protected static ?string $navigationParentItem = 'Settings';

    protected function content(): array
    {
        return [Text::make('security')];
    }
}

/** @return list<array<string, mixed>> */
function npItems(?string $group = null): array
{
    foreach (OrielNavigation::share()['orielNavigation']()['groups'] as $entry) {
        if (($entry['label'] ?? null) === $group) {
            return $entry['items'];
        }
    }

    return [];
}

beforeEach(function (): void {
    config()->set('oriel.search.resources', []);
    config()->set('oriel.search.path', __DIR__.'/Fixtures/NoResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\NoResources');
    config()->set('oriel.navigation.pages', []);
    Oriel::flush();
    Page::route('np-settings', NpParentPage::class);
    Page::route('np-security', NpChildPage::class);
    Route::getRoutes()->refreshNameLookups();
    Oriel::pages([NpParentPage::class, NpChildPage::class]);
});

afterEach(function (): void {
    Oriel::flush();
    SearchRegistry::flush();
    OrielNavigation::flush();
});

it('nests a page that declares a parent item under it, from the static', function (): void {
    expect(npItems('Admin'))->toBe([
        ['label' => 'Settings', 'url' => '/np-settings', 'icon' => 'settings', 'children' => [
            ['label' => 'Security', 'url' => '/np-security'],
        ]],
    ]);
});

it('nests a custom item through parentItem(), ordered by sort then label, and sends no children key otherwise', function (): void {
    Oriel::navigationItems([
        NavigationItem::make('Billing')->url('/np-billing')->group('Admin')->parentItem('Settings')->sort(5),
        NavigationItem::make('Audit')->url('/np-audit')->group('Admin')->parentItem(fn (): string => 'Settings')->sort(5),
        NavigationItem::make('Alone')->url('/np-alone')->group('Admin'),
    ]);

    $items = npItems('Admin');

    expect(array_column($items, 'label'))->toBe(['Alone', 'Settings'])
        ->and(array_key_exists('children', $items[0]))->toBeFalse()
        ->and(array_column($items[1]['children'], 'label'))->toBe(['Security', 'Audit', 'Billing']);
});

it('leaves a hidden child out of its parent', function (): void {
    Oriel::navigationItems([NavigationItem::make('Billing')->url('/np-billing')->group('Admin')->parentItem('Settings')->hidden()]);

    expect(array_column(npItems('Admin')[0]['children'], 'label'))->toBe(['Security']);
});

it('throws when a parent item names no item of the group, saying where it looked', function (): void {
    Oriel::navigationItems([NavigationItem::make('Billing')->url('/np-billing')->group('Admin')->parentItem('Setings')]);

    expect(fn () => npItems())->toThrow(InvalidArgumentException::class, 'The navigation item "Billing" names the parent item "Setings", but no item in the "Admin" group has that label.');
});

it('says when the parent exists in another group, since a child stays in its parent group', function (): void {
    Oriel::navigationItems([NavigationItem::make('Billing')->url('/np-billing')->group('Money')->parentItem('Settings')]);

    expect(fn () => npItems())->toThrow(InvalidArgumentException::class, 'The "Settings" item is in the "Admin" group');
});

it('throws for a second level of nesting', function (): void {
    Oriel::navigationItems([NavigationItem::make('Keys')->url('/np-keys')->group('Admin')->parentItem('Security')]);

    expect(fn () => npItems())->toThrow(InvalidArgumentException::class, 'parent items nest one level');
});

it('throws for a parent with no icon, as v5 does', function (): void {
    Oriel::navigationItems([
        NavigationItem::make('Plain')->url('/np-plain')->group('Admin'),
        NavigationItem::make('Sub')->url('/np-sub')->group('Admin')->parentItem('Plain'),
    ]);

    expect(fn () => npItems())->toThrow(InvalidArgumentException::class, 'The navigation item "Plain" has child items but no icon.');
});
