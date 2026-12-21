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
 * ADR-0181: the NavigationItem builder, getNavigationItems() on a Page or Resource, the active
 * icon, isActiveWhen() and custom items registered with Oriel::navigationItems().
 */

class NiPage extends Page
{
    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $navigationGroup = 'Work';

    protected static ?string $navigationIcon = 'chart-bar';

    protected static ?string $activeNavigationIcon = 'chart-pie';

    protected function content(): array
    {
        return [Text::make('reports')];
    }
}

/** One page, two items. */
class NiManyPage extends Page
{
    protected static ?string $navigationLabel = 'Billing';

    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make('Invoices')->url('/ni-many')->group('Money')->sort(2),
            NavigationItem::make('Refunds')->url('/ni-many?refunds')->group('Money')->sort(1),
        ];
    }

    protected function content(): array
    {
        return [Text::make('billing')];
    }
}

/** @return array<string, mixed> */
function niPayload(): array
{
    return OrielNavigation::share()['orielNavigation']();
}

/**
 * @return list<array<string, mixed>>
 */
function niItems(?string $group = null): array
{
    foreach (niPayload()['groups'] as $entry) {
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
    Page::route('ni-reports', NiPage::class);
    Page::route('ni-many', NiManyPage::class);
    Route::getRoutes()->refreshNameLookups();
    Oriel::pages([NiPage::class, NiManyPage::class]);
});

afterEach(function (): void {
    Oriel::flush();
    SearchRegistry::flush();
    OrielNavigation::flush();
});

it('serialises an item to the canonical item shape', function (): void {
    expect(NavigationItem::make('Docs')->url('/docs')->toArray())->toBe(['label' => 'Docs', 'url' => '/docs'])
        ->and(NavigationItem::make('Docs')->url('https://example.com/docs', true)
            ->icon('book')->activeIcon('book-open')->badge('3', 'warning')->badgeTooltip('Open')
            ->isActiveWhen(fn (): bool => true)->toArray())
        ->toBe([
            'label' => 'Docs',
            'url' => 'https://example.com/docs',
            'icon' => 'book',
            'activeIcon' => 'book-open',
            'badge' => ['value' => '3', 'color' => 'warning', 'tooltip' => 'Open'],
            'active' => true,
            'external' => true,
        ]);
});

it('omits the keys an item does not use, and skips an item with no url or that is hidden', function (): void {
    expect(NavigationItem::make('Docs')->url('/d')->badge(null)->toArray())->toBe(['label' => 'Docs', 'url' => '/d'])
        ->and(NavigationItem::make('Docs')->toArray())->toBeNull()
        ->and(NavigationItem::make('Docs')->url('/d')->hidden()->toArray())->toBeNull()
        ->and(NavigationItem::make('Docs')->url('/d')->visible(false)->toArray())->toBeNull()
        ->and(NavigationItem::make('Docs')->url('/d')->visible(fn (): bool => true)->hidden(fn (): bool => true)->toArray())->toBeNull()
        ->and(NavigationItem::make('Docs')->url('/d')->visible(fn (): bool => true)->toArray())->toBe(['label' => 'Docs', 'url' => '/d']);
});

it('resolves every closure when the payload is built, not when the item is declared', function (): void {
    $calls = 0;
    $item = NavigationItem::make(function () use (&$calls): string {
        $calls++;

        return 'Live '.$calls;
    })->url(fn (): string => '/live')->icon(fn (): string => 'zap')->badge(fn (): string => 'new', fn (): string => 'info')
        ->group(fn (): string => 'Closures')->sort(fn (): int => 5);

    expect($calls)->toBe(0);

    Oriel::navigationItems([$item]);

    expect(niItems('Closures'))->toBe([['label' => 'Live 1', 'url' => '/live', 'icon' => 'zap', 'badge' => ['value' => 'new', 'color' => 'info']]])
        ->and(niItems('Closures')[0]['label'])->toBe('Live 2');
});

it('rejects a badge colour the way a resource badge does', function (): void {
    expect(fn () => NavigationItem::make('Docs')->url('/d')->badge('1', 'Not A Color')->toArray())
        ->toThrow(InvalidArgumentException::class, 'Not A Color');
});

it('lists a registered custom item among the others, ordered by sort then label, in its group', function (): void {
    Oriel::navigationItems([
        NavigationItem::make('Changelog')->url('/changelog')->group('Work')->sort(-5),
        NavigationItem::make('Status')->url('https://status.example.com', true)->icon('activity')->group('Work')->sort(99),
    ]);

    expect(niItems('Work'))->toBe([
        ['label' => 'Changelog', 'url' => '/changelog'],
        ['label' => 'Reports', 'url' => '/ni-reports', 'icon' => 'chart-bar', 'activeIcon' => 'chart-pie'],
        ['label' => 'Status', 'url' => 'https://status.example.com', 'icon' => 'activity', 'external' => true],
    ]);
});

it('puts an ungrouped custom item in the ungrouped group, which stays first', function (): void {
    Oriel::navigationItems([NavigationItem::make('Home')->url('/home')]);

    expect(niPayload()['groups'][0])->toBe(['items' => [['label' => 'Home', 'url' => '/home']]]);
});

it('leaves a hidden custom item and a group that empties out of the payload', function (): void {
    Oriel::navigationItems([NavigationItem::make('Secret')->url('/secret')->group('Ghosts')->hidden()]);

    expect(array_column(niPayload()['groups'], 'label'))->not->toContain('Ghosts');
});

it('draws the active icon from the static, and several items from getNavigationItems()', function (): void {
    expect(niItems('Work')[0])->toBe(['label' => 'Reports', 'url' => '/ni-reports', 'icon' => 'chart-bar', 'activeIcon' => 'chart-pie'])
        ->and(niItems('Money'))->toBe([
            ['label' => 'Refunds', 'url' => '/ni-many?refunds'],
            ['label' => 'Invoices', 'url' => '/ni-many'],
        ]);
});

it('sends an active flag only for an item that declares isActiveWhen, resolved per payload', function (): void {
    $active = false;
    Oriel::navigationItems([
        NavigationItem::make('Live')->url('/live')->group('Flags')->isActiveWhen(function () use (&$active): bool {
            return $active;
        }),
        NavigationItem::make('Plain')->url('/plain')->group('Flags'),
    ]);

    expect(niItems('Flags'))->toBe([['label' => 'Live', 'url' => '/live', 'active' => false], ['label' => 'Plain', 'url' => '/plain']]);

    $active = true;

    expect(niItems('Flags')[0]['active'])->toBeTrue();
});

it('ends a registration made during a request with that request', function (): void {
    Oriel::navigationItems([NavigationItem::make('Extra')->url('/extra')->group('Scoped')]);

    expect(niItems('Scoped'))->not->toBe([]);

    app()->forgetScopedInstances();

    expect(niItems('Scoped'))->toBe([]);
});

it('adds no key to an item or a group an application declared nothing on', function (): void {
    foreach (niPayload()['groups'] as $group) {
        expect(array_keys($group))->toBeIn([['label', 'items'], ['items']]);

        foreach ($group['items'] as $item) {
            expect($item)->not->toHaveKeys(['active', 'external']);
        }
    }
});
