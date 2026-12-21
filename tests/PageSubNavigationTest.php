<?php

declare(strict_types=1);

use Oriel\Oriel\Navigation\NavigationGroup;
use Oriel\Oriel\Navigation\NavigationItem;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;

/*
 * ADR-0181 slice 4: getSubNavigation() and getSubNavigationPosition() on a plain page, groups and
 * badges inside it, and the hook slots of the sub navigation node on that page.
 */

class PsnPage extends Page
{
    use InteractsWithHeader;

    public static ?SubNavigationPosition $placed = null;

    /** @var list<NavigationItem|NavigationGroup> */
    public static array $members = [];

    public function getSubNavigation(): array
    {
        return self::$members;
    }

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return self::$placed ?? parent::getSubNavigationPosition();
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('Body')]);
    }
}

class PsnBarePage extends Page
{
    use InteractsWithHeader;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::End;

    protected function content(): array
    {
        return $this->withHeader([Text::make('Body')]);
    }
}

/** @return array<string, mixed>|null */
function psnNode(string $page = PsnPage::class): ?array
{
    foreach ((new $page)->envelope()->toArray()['schema']['children'] as $child) {
        if (($child['type'] ?? null) === 'sub-navigation') {
            return $child;
        }
    }

    return null;
}

beforeEach(function (): void {
    PsnPage::$members = [];
    PsnPage::$placed = null;
});

afterEach(fn () => OrielView::flushRenderHooks());

it('draws no sub navigation, and no node, for a page that declares none', function (): void {
    expect(psnNode())->toBeNull()
        ->and(psnNode(PsnBarePage::class))->toBeNull();
});

it('draws the declared items in a sub navigation node, the current url marked active', function (): void {
    PsnPage::$members = [
        NavigationItem::make('Profile')->url('/psn/profile')->icon('user'),
        NavigationItem::make('Billing')->url('/'.request()->path())->badge('2', 'danger'),
    ];

    $node = psnNode();

    expect($node['props']['items'])->toBe([
        ['label' => 'Profile', 'url' => '/psn/profile', 'icon' => 'user'],
        ['label' => 'Billing', 'url' => '/'.request()->path(), 'badge' => ['value' => '2', 'color' => 'danger'], 'active' => true],
    ])->and($node['props'])->not->toHaveKey('position');
});

it('leaves out the keys a sub navigation has no use for', function (): void {
    PsnPage::$members = [NavigationItem::make('Docs')->url('https://example.com')->openUrlInNewTab()->icon('book')->activeIcon('book-open')];

    expect(psnNode()['props']['items'])->toBe([['label' => 'Docs', 'url' => 'https://example.com', 'icon' => 'book']]);
});

it('puts the ungrouped items first, then each group in the order of its first item, items sorted', function (): void {
    PsnPage::$members = [
        NavigationItem::make('Security')->url('/s')->group('Account')->sort(2),
        NavigationItem::make('Home')->url('/h')->sort(5),
        NavigationGroup::make('Team')->items([NavigationItem::make('Members')->url('/m'), NavigationItem::make('Roles')->url('/r')]),
        NavigationItem::make('Profile')->url('/p')->group('Account')->sort(1),
    ];

    $items = psnNode()['props']['items'];

    expect(array_map(fn (array $i): string => $i['label'], $items))->toBe(['Home', 'Members', 'Roles', 'Profile', 'Security'])
        ->and(array_map(fn (array $i): ?string => $i['group'] ?? null, $items))->toBe([null, 'Team', 'Team', 'Account', 'Account']);
});

it('leaves out an item that is hidden or has no url', function (): void {
    PsnPage::$members = [NavigationItem::make('Gone')->url('/g')->hidden(), NavigationItem::make('No url'), NavigationItem::make('Here')->url('/h')];

    expect(array_column(psnNode()['props']['items'], 'label'))->toBe(['Here']);
});

it('places the sub navigation by the page, the static default being the start', function (): void {
    PsnPage::$members = [NavigationItem::make('A')->url('/a')];
    PsnPage::$placed = SubNavigationPosition::Top;

    expect(psnNode()['props']['position'])->toBe('top')
        ->and(PsnBarePage::getSubNavigationPosition())->toBe(SubNavigationPosition::End)
        ->and(Page::getSubNavigationPosition())->toBe(SubNavigationPosition::Start);
});

it('throws for a sub navigation item that names a parent item', function (): void {
    PsnPage::$members = [NavigationItem::make('Child')->url('/c')->parentItem('Parent')];

    psnNode();
})->throws(InvalidArgumentException::class, 'does not nest items');

it('fills the hook slots of the node on a plain page, the sidebar pair not at the top', function (): void {
    PsnPage::$members = [NavigationItem::make('A')->url('/a')];

    foreach (['start.before' => 'before', 'start.after' => 'after', 'sidebar.before' => 'sidebar-before', 'sidebar.after' => 'sidebar-after', 'mobile-menu.before' => 'mobile-before', 'mobile-menu.after' => 'mobile-after'] as $hook => $slot) {
        OrielView::registerRenderHook(PanelsRenderHook::from("page.sub-navigation.{$hook}"), fn (): Text => Text::make($slot));
    }

    $slots = psnNode()['slots'];

    expect(array_keys($slots))->toEqualCanonicalizing(['before', 'after', 'sidebar-before', 'sidebar-after', 'mobile-before', 'mobile-after']);

    PsnPage::$placed = SubNavigationPosition::Top;

    expect(array_keys(psnNode()['slots'] ?? []))->not->toContain('sidebar-before');
});
