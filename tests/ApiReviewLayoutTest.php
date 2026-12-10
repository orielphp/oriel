<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Icon;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\UnorderedList;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Enums\Alignment;

it('names a flex alignment the way v5 does, and keeps align() as its deprecated alias', function (): void {
    expect(Flex::make([Text::make('x')])->alignment('end')->toNode()['props'])->toBe(['align' => 'end'])
        ->and(Flex::make([Text::make('x')])->alignment(Alignment::Center)->toNode()['props'])->toBe(['align' => 'center'])
        ->and(Flex::make([Text::make('x')])->align('between')->toNode())
        ->toBe(Flex::make([Text::make('x')])->alignment('between')->toNode());
});

it('omits the start default and folds null onto it, literal or resolved', function (): void {
    expect(Flex::make([Text::make('x')])->alignment('start')->toNode())->not->toHaveKey('props')
        ->and(Flex::make([Text::make('x')])->alignment(null)->toNode())->not->toHaveKey('props')
        ->and(Flex::make([Text::make('x')])->alignment(fn (): ?string => null)->toNode())->not->toHaveKey('props')
        ->and(Flex::make([Text::make('x')])->alignment(fn (): Alignment => Alignment::End)->toNode()['props'])->toBe(['align' => 'end']);
});

it('refuses justify, which is a text treatment, by name and by enum', function (): void {
    expect(fn (): Flex => Flex::make([Text::make('x')])->alignment('justify'))
        ->toThrow(InvalidArgumentException::class, 'cannot be "justify"')
        ->and(fn (): Flex => Flex::make([Text::make('x')])->alignment(Alignment::Justify))
        ->toThrow(InvalidArgumentException::class, 'cannot be "justify"')
        ->and(Flex::make([Text::make('x')])->alignment('between')->toNode()['props'])->toBe(['align' => 'between']);
});

it('lets columns(1) reach the wire, since the renderer draws two from sm when the prop is absent', function (): void {
    $props = static fn (UnorderedList $list): array => $list->toNode()['props'] ?? [];

    expect($props(UnorderedList::make([Text::make('x')])->columns(1)))->toBe(['columns' => 1])
        ->and($props(UnorderedList::make([Text::make('x')])->columns(3)))->toBe(['columns' => 3])
        ->and($props(UnorderedList::make([Text::make('x')])->columns(['md' => 2])))->toBe(['columns' => ['md' => 2]]);
});

it('keeps an lg only array keyed, since the list renderer reads a bare number as every width', function (): void {
    expect(UnorderedList::make([Text::make('x')])->columns(['lg' => 3])->toNode()['props'])->toBe(['columns' => ['lg' => 3]])
        ->and(UnorderedList::make([Text::make('x')])->columns(['default' => 1, 'lg' => 3])->toNode()['props'])->toBe(['columns' => ['lg' => 3]]);
});

it('omits the two column from sm default it is the same as, however it is spelled', function (): void {
    expect(UnorderedList::make([Text::make('x')])->toNode())->not->toHaveKey('props')
        ->and(UnorderedList::make([Text::make('x')])->columns(['sm' => 2])->toNode())->not->toHaveKey('props')
        ->and(UnorderedList::make([Text::make('x')])->columns(1)->columns(['sm' => 2])->toNode())->not->toHaveKey('props');
});

it('resolves a Text or Badge color closure once, omitting the Badge primary default', function (): void {
    expect(Text::make('x')->color(fn (): string => 'danger')->toNode()['props']['color'])->toBe('danger')
        ->and(Text::make('x')->color(fn (): string => 'primary')->toNode()['props']['color'])->toBe('primary')
        ->and(Text::make('x')->badge()->color(fn (): string => 'primary')->toNode())->toBe(Badge::make('x')->toNode())
        ->and(Text::make('x')->color('danger')->toNode()['props']['color'])->toBe('danger')
        ->and(Badge::make('x')->color(fn (): string => 'success')->toNode()['props']['color'])->toBe('success')
        ->and(Badge::make('x')->color(fn (): string => 'primary')->toNode())->not->toHaveKey('props');
});

it('resolves a Heading level closure, and drops a null the way an unset level is', function (): void {
    expect(Heading::make('x')->level(fn (): int => 3)->toNode()['props'])->toBe(['content' => 'x', 'level' => 3])
        ->and(Heading::make('x')->level(2)->toNode()['props']['level'])->toBe(2)
        ->and(Heading::make('x')->level(fn (): ?int => null)->toNode()['props'])->toBe(['content' => 'x']);
});

it('resolves a Tab icon closure, and drops a null the way an unset icon is', function (): void {
    $tab = static fn (Tab $tab): array => Tabs::make('Settings')->tabs([$tab])->toNode()['children'][0]['props'];

    expect($tab(Tab::make('One')->icon(fn (): string => 'settings')))->toBe(['label' => 'One', 'icon' => 'settings'])
        ->and($tab(Tab::make('One')->icon('settings'))['icon'])->toBe('settings')
        ->and($tab(Tab::make('One')->icon(fn (): ?string => null)))->toBe(['label' => 'One']);
});

it('reads the page record a Text color closure asks for as no record, as every layout closure does', function (): void {
    expect(Text::make('x')->color(fn (?string $record = null): string => $record === null ? 'gray' : 'danger')->toNode()['props']['color'])
        ->toBe('gray');
});

it('refuses a collapsible section with no heading, whichever setter asked for the collapse', function (Closure $section): void {
    expect(fn (): array => $section()->schema([Text::make('x')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'A collapsible section needs a heading');
})->with([
    'collapsible' => [fn (): Section => Section::make()->collapsible()],
    'collapsed' => [fn (): Section => Section::make()->collapsed()],
    'persistCollapsed' => [fn (): Section => Section::make()->persistCollapsed()],
    'an empty heading' => [fn (): Section => Section::make('')->collapsible()],
    'a heading that resolves empty' => [fn (): Section => Section::make()->heading(fn (): string => '')->collapsible()],
    'a collapsible closure that resolves true' => [fn (): Section => Section::make()->collapsible(fn (): bool => true)],
]);

it('accepts the same collapse once the section has a heading, in either declaration order', function (): void {
    $props = static fn (Section $section): array => $section->schema([Text::make('x')])->toNode()['props'];

    expect($props(Section::make('Billing')->collapsible()))->toBe(['heading' => 'Billing', 'collapsible' => true])
        ->and($props(Section::make()->collapsible()->heading('Billing')))->toEqual(['heading' => 'Billing', 'collapsible' => true])
        ->and($props(Section::make('Billing')->collapsed()))->toBe(['heading' => 'Billing', 'collapsible' => true, 'collapsed' => true])
        ->and(Section::make()->collapsible(fn (): bool => false)->schema([Text::make('x')])->toNode())->not->toHaveKey('props');
});

it('keys a deferred section from its heading, so the key reaches the wire the renderer reads', function (): void {
    $node = Section::make('Recent Activity')->deferLoading()->schema([Text::make('x')])->toNode();

    expect($node['key'])->toBe('recent-activity')
        ->and(Section::make('Recent Activity')->deferLoading()->toNode()['key'])->toBe($node['key']);
});

it('keys the same section whichever of heading() and deferLoading() came first', function (): void {
    expect(Section::make()->deferLoading()->heading('Recent Activity')->toNode()['key'])->toBe('recent-activity')
        ->and(Section::make()->heading('Recent Activity')->deferLoading()->toNode()['key'])->toBe('recent-activity');
});

it('lets an explicit key win over the derived one, set before or after', function (): void {
    expect(Section::make('Recent Activity')->key('activity')->deferLoading()->toNode()['key'])->toBe('activity')
        ->and(Section::make('Recent Activity')->deferLoading()->key('activity')->toNode()['key'])->toBe('activity')
        ->and(Section::make()->key('activity')->deferLoading()->heading('Recent Activity')->toNode()['key'])->toBe('activity');
});

it('derives nothing for a section that does not defer, or has no literal heading to derive from', function (): void {
    expect(Section::make('Recent Activity')->toNode())->not->toHaveKey('key')
        ->and(Section::make('Recent Activity')->deferLoading(false)->toNode())->not->toHaveKey('key')
        ->and(Section::make()->heading(fn (): string => 'Recent Activity')->deferLoading()->toNode())->not->toHaveKey('key')
        ->and(Section::make()->deferLoading()->toNode())->not->toHaveKey('key')
        ->and(Section::make('!!!')->deferLoading()->toNode())->not->toHaveKey('key');
});

it('lays a tab out in one column unless the tab or its Tabs says otherwise', function (): void {
    $columns = static fn (Tabs $tabs): array => array_map(
        static fn (array $tab): mixed => $tab['props']['columns'] ?? null,
        $tabs->toNode()['children'],
    );

    expect($columns(Tabs::make('S')->tabs([Tab::make('One'), Tab::make('Two')])))->toBe([null, null])
        ->and($columns(Tabs::make('S')->columns(2)->tabs([Tab::make('One'), Tab::make('Two')])))->toBe([2, 2])
        ->and($columns(Tabs::make('S')->tabs([Tab::make('One'), Tab::make('Two')])->columns(2)))->toBe([2, 2])
        ->and($columns(Tabs::make('S')->columns(['md' => 3])->tabs([Tab::make('One')])))->toBe([['md' => 3]]);
});

it('keeps a tab\'s own columns over the Tabs one, the default one included', function (): void {
    $tabs = Tabs::make('S')->columns(2)->tabs([
        Tab::make('Inherits'),
        Tab::make('Wider')->columns(3),
        Tab::make('Single')->columns(1),
    ]);

    $columns = array_map(static fn (array $tab): mixed => $tab['props']['columns'] ?? null, $tabs->toNode()['children']);

    expect($columns)->toBe([2, 3, null]);
});

it('does not put the Tabs columns on the tabs node itself', function (): void {
    expect(Tabs::make('S')->columns(2)->tabs([Tab::make('One')])->toNode()['props'])->not->toHaveKey('columns');
});

it('lays a wizard step out in one column unless the step or its Wizard says otherwise', function (): void {
    $columns = static fn (Wizard $wizard): array => array_map(
        static fn (array $step): mixed => $step['props']['columns'] ?? null,
        $wizard->toNode()['children'],
    );

    expect($columns(Wizard::make([Step::make('One'), Step::make('Two')])))->toBe([null, null])
        ->and($columns(Wizard::make([Step::make('One'), Step::make('Two')])->columns(2)))->toBe([2, 2])
        ->and($columns(Wizard::make([Step::make('One'), Step::make('Wide')->columns(4), Step::make('Single')->columns(1)])->columns(2)))->toBe([2, 4, null]);
});

it('does not put the Wizard columns on the wizard node itself', function (): void {
    expect(Wizard::make([Step::make('One')])->columns(2)->toNode()['props'])->not->toHaveKey('columns');
});

it('carries an explicit primary on Text and Icon, and omits an unset color', function (): void {
    expect(Text::make('x')->color('primary')->toNode()['props']['color'])->toBe('primary')
        ->and(Text::make('x')->color('danger')->color('primary')->toNode()['props']['color'])->toBe('primary')
        ->and(Text::make('x')->toNode()['props'])->not->toHaveKey('color')
        ->and(Icon::make('info')->color('primary')->toNode()['props']['color'])->toBe('primary')
        ->and(Icon::make('info')->color(fn (): string => 'primary')->toNode()['props']['color'])->toBe('primary')
        ->and(Icon::make('info')->toNode()['props'])->not->toHaveKey('color');
});
