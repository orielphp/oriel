<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\TablesRenderHook;
use Oriel\Oriel\Testing\CallsActions;

/*
 * The table control hooks (ADR-0179 amendment): the header, toolbar, search, reorder, grouping,
 * column manager and selection indicator points, each a named slot of the table node.
 */

uses(CallsActions::class);

class RtcPage extends Page
{
    protected function content(): array
    {
        return [Table::make('posts')->queryStringIdentifier('posts')->records(fn (): array => [['_key' => '1', 'title' => 'One']])
            ->columns([TextColumn::make('title')])->toolbarEnd([Text::make('authored')])];
    }
}

class RtcOtherPage extends Page
{
    protected function content(): array
    {
        return [Table::make('posts')->queryStringIdentifier('posts')->records(fn (): array => [])->columns([TextColumn::make('title')])];
    }
}

class RtcRegionPage extends Page
{
    protected function content(): array
    {
        return [Region::make('posts')];
    }

    protected function regions(): array
    {
        return ['posts' => static fn (): array => [Table::make('posts')->queryStringIdentifier('posts')
            ->records(fn (): array => [['_key' => '1', 'title' => 'One']])->columns([TextColumn::make('title')->sortable()])]];
    }
}

final class RtcLog
{
    /** @var list<string> */
    public static array $ran = [];
}

/** @return array<string, array{string, string}> */
function rtcHooks(): array
{
    return [
        'header before' => ['table.header.before', 'header-before'],
        'header after' => ['table.header.after', 'header-after'],
        'toolbar before' => ['table.toolbar.before', 'toolbar-before'],
        'toolbar after' => ['table.toolbar.after', 'toolbar-after'],
        'search before' => ['table.toolbar.search.before', 'search-before'],
        'search after' => ['table.toolbar.search.after', 'search-after'],
        'reorder before' => ['table.toolbar.reorder-trigger.before', 'reorder-before'],
        'reorder after' => ['table.toolbar.reorder-trigger.after', 'reorder-after'],
        'grouping before' => ['table.toolbar.grouping-selector.before', 'grouping-before'],
        'grouping after' => ['table.toolbar.grouping-selector.after', 'grouping-after'],
        'column manager before' => ['table.toolbar.column-manager-trigger.before', 'column-manager-before'],
        'column manager after' => ['table.toolbar.column-manager-trigger.after', 'column-manager-after'],
        'selection actions before' => ['table.selection-indicator.actions.before', 'selection-actions-before'],
        'selection actions after' => ['table.selection-indicator.actions.after', 'selection-actions-after'],
    ];
}

function rtcTable(string $uri = '/rtc'): array
{
    return firstChildNodeOfType(invokePage(new RtcPage, inertiaRequest($uri))['props']['envelope']['schema'], 'table') ?? [];
}

beforeEach(function (): void {
    RtcLog::$ran = [];
    Route::middleware('web')->group(function (): void {
        Page::route('rtc', RtcPage::class);
        Page::route('rtc-other', RtcOtherPage::class);
    });
});

afterEach(fn () => OrielView::flushRenderHooks());

it('has a case for each of the fourteen table control hooks v5 names', function (): void {
    expect(array_column(array_values(rtcHooks()), 1))->toHaveCount(14)
        ->and(count(TablesRenderHook::cases()))->toBe(18);
});

it('fills the slot each control hook names', function (string $hook, string $slot): void {
    OrielView::registerRenderHook(TablesRenderHook::from($hook), fn (): Text => Text::make('hooked'));

    $table = rtcTable();

    expect(rhpTextsOf($table['slots'][$slot] ?? []))->toBe(['hooked'])
        ->and($table['slots'])->toHaveKey('toolbar-end');
})->with(rtcHooks());

it('draws a hook after what the author put in the same slot', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [Table::make('posts')->queryStringIdentifier('posts')->records(fn (): array => [])->columns([TextColumn::make('title')])
                ->slot('search-before', [Text::make('authored')])];
        }
    };

    OrielView::registerRenderHook(TablesRenderHook::from('table.toolbar.search.before'), fn (): Text => Text::make('first'));
    OrielView::registerRenderHook(TablesRenderHook::from('table.toolbar.search.before'), fn (): Text => Text::make('second'));

    $table = firstChildNodeOfType(invokePage($page, inertiaRequest('/'))['props']['envelope']['schema'], 'table');

    expect(rhpTextsOf($table['slots']['search-before']))->toBe(['authored', 'first', 'second']);
});

it('sends no new slot and changes no byte when no control hook is registered', function (): void {
    $without = json_encode(rtcTable(), JSON_THROW_ON_ERROR);
    OrielView::registerRenderHook(TablesRenderHook::from('table.toolbar.search.before'), fn (): ?Text => null);
    $nothing = json_encode(rtcTable(), JSON_THROW_ON_ERROR);
    OrielView::flushRenderHooks();

    expect(array_keys(json_decode($without, true)['slots']))->toBe(['toolbar-end'])
        ->and($nothing)->toBe($without);
});

it('refuses a string from a control hook when it resolves, as every hook does', function (string $hook): void {
    OrielView::registerRenderHook(TablesRenderHook::from($hook), fn (): string => '<b>markup</b>');

    expect(fn () => rtcTable())->toThrow(RuntimeException::class, 'never returns markup');
})->with(array_map(static fn (array $row): array => [$row[0]], array_values(rtcHooks())));

it('refuses a bulk action in a control slot, and says plain actions only in the selection slots', function (string $hook, string $slot): void {
    OrielView::registerRenderHook(TablesRenderHook::from($hook), fn (): BulkAction => BulkAction::make('Archive')->action('/archive'));

    expect(fn () => rtcTable())->toThrow(InvalidArgumentException::class, "cannot go in the table's {$slot} region");
})->with(rtcHooks());

it('explains the selection slots take a plain action, not a bulk one', function (): void {
    OrielView::registerRenderHook(TablesRenderHook::from('table.selection-indicator.actions.after'), fn (): BulkAction => BulkAction::make('Archive')->action('/archive'));

    expect(fn () => rtcTable())->toThrow(InvalidArgumentException::class, 'plain action');
});

it('limits a control hook to the page that draws the table', function (): void {
    OrielView::registerRenderHook(TablesRenderHook::from('table.toolbar.search.before'), fn (): Text => Text::make('only here'), RtcPage::class);

    $other = firstChildNodeOfType(invokePage(new RtcOtherPage, inertiaRequest('/rtc-other'))['props']['envelope']['schema'], 'table');

    expect(rtcTable()['slots'])->toHaveKey('search-before')
        ->and($other['slots'] ?? [])->not->toHaveKey('search-before');
});

it('hands a control hook its table, by name or by class', function (): void {
    $seen = [];
    OrielView::registerRenderHook(TablesRenderHook::from('table.toolbar.reorder-trigger.before'), function (Table $drawn, Page $page) use (&$seen): null {
        $seen[] = [$drawn->getQueryStringIdentifier(), $page::class];

        return null;
    });

    rtcTable();

    expect($seen)->toBe([['posts', RtcPage::class]]);
});

it('routes and calls an action a control slot holds, as the author\'s own', function (string $hook): void {
    OrielView::registerRenderHook(TablesRenderHook::from($hook), fn (): Action => Action::make('Sync')->key('sync')->action(function (): void {
        RtcLog::$ran[] = 'sync';
    }));

    expect(json_encode($this->get('/rtc', ['X-Inertia' => 'true'])->json('props.envelope.schema'), JSON_UNESCAPED_SLASHES))
        ->toContain('/rtc/'.Page::CALL_SEGMENT.'/sync');

    $this->callAction('/rtc', 'sync')->assertRedirect();

    expect(RtcLog::$ran)->toBe(['sync']);
})->with([
    'header' => ['table.header.before'],
    'toolbar' => ['table.toolbar.after'],
    'search' => ['table.toolbar.search.after'],
    'selection' => ['table.selection-indicator.actions.before'],
]);

it('keeps a control hook\'s node through a region reload of the table', function (): void {
    OrielView::registerRenderHook(TablesRenderHook::from('table.toolbar.grouping-selector.after'), fn (): Text => Text::make('grouped'));

    $reload = invokePage(new RtcRegionPage, regionPartialRequest(['regions.posts'], ['posts' => ['sort' => 'title']]))['props']['regions']['posts'];

    expect(rhpTextsOf($reload[0]['slots']['grouping-after']))->toBe(['grouped']);
});

/** @param  list<array<string, mixed>>  $nodes */
function rhpTextsOf(array $nodes): array
{
    return array_values(array_map(static fn (array $node): string => $node['props']['content'], array_filter($nodes, static fn (array $node): bool => $node['type'] === 'text')));
}
