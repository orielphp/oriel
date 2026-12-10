<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;
use Oriel\Oriel\Support\TablesRenderHook;
use Oriel\Oriel\Testing\CallsActions;

/*
 * Typed render hooks (ADR-0179): a package places nodes at named points of pages and tables it
 * does not own, and a hook never returns markup.
 */

uses(CallsActions::class);

final class RhLog
{
    /** @var list<string> */
    public static array $ran = [];
}

class RhPost extends Model
{
    protected $table = 'rh_posts';

    protected $guarded = [];

    public $timestamps = false;
}

class RhPage extends Page
{
    use InteractsWithHeader;

    protected function content(): array
    {
        return $this->withHeader([
            Text::make('body'),
            Table::make('posts')->queryStringIdentifier('posts')->records(fn (): array => [['_key' => '1', 'title' => 'One']])->columns([TextColumn::make('title')])
                ->toolbarEnd([Text::make('authored')]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('Own')->key('own')->url('/own')];
    }
}

/** Hands the same table to every walk, as a page that memoizes its table does. */
class RhMemoPage extends Page
{
    private ?Table $table = null;

    protected function content(): array
    {
        return [$this->table ??= Table::make('posts')->records(fn (): array => [])->columns([TextColumn::make('title')])];
    }
}

class RhOtherPage extends Page
{
    protected function content(): array
    {
        return [Text::make('other')];
    }
}

class RhRegionPage extends Page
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

class RhResource extends Resource
{
    protected static ?string $model = RhPost::class;

    protected static ?string $slug = 'rh-posts';

    public static function table(Table $table): Table
    {
        return $table->query(RhPost::query())->columns([TextColumn::make('title')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

/** @return list<string> Every text node's content under $node, in document order, slots included. */
function rhTexts(array $node): array
{
    $found = ($node['type'] ?? null) === 'text' ? [$node['props']['content']] : [];

    foreach ([...($node['children'] ?? []), ...array_merge([], ...array_values($node['slots'] ?? []))] as $child) {
        $found = [...$found, ...rhTexts($child)];
    }

    return $found;
}

function rhPage(string $uri = '/rh'): array
{
    return invokePage(new RhPage, inertiaRequest($uri))['props']['envelope']['schema'];
}

beforeEach(function (): void {
    RhLog::$ran = [];
    Route::middleware('web')->group(function (): void {
        Page::route('rh', RhPage::class);
        Page::route('rh-other', RhOtherPage::class);
    });
});

afterEach(fn () => OrielView::flushRenderHooks());

it('draws a page hook around the page content, in registration order', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Text => Text::make('first'));
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): array => [Text::make('second'), Text::make('third')]);
    OrielView::registerRenderHook(PanelsRenderHook::PageEnd, fn (): Text => Text::make('last'));

    $texts = rhTexts(rhPage());

    expect(array_slice($texts, 0, 3))->toBe(['first', 'second', 'third'])
        ->and(end($texts))->toBe('last');
});

it('refuses a hook that returns markup, at the moment it resolves, naming the rule', function (mixed $returned): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): mixed => $returned);

    expect(fn () => rhPage())->toThrow(RuntimeException::class, 'never returns markup');
})->with(['a string' => '<b>hi</b>', 'a list holding one' => [['<b>hi</b>']], 'an int' => 3]);

it('refuses a scope that is not a class', function (): void {
    expect(fn () => OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Text => Text::make('x'), 'not a class'))
        ->toThrow(InvalidArgumentException::class, 'is not a class');
});

it('limits a hook to its scopes, a page class or a resource class', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Text => Text::make('scoped'), RhOtherPage::class);
    OrielView::registerRenderHook(PanelsRenderHook::PageEnd, fn (): Text => Text::make('listed'), [RhPage::class, RhOtherPage::class]);

    expect(rhTexts(rhPage()))->not->toContain('scoped')->toContain('listed')
        ->and(rhTexts(invokePage(new RhOtherPage, inertiaRequest('/rh-other'))['props']['envelope']['schema']))->toContain('scoped');
});

it('hands a closure the page and the table', function (): void {
    $seen = [];
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, function (Page $page) use (&$seen): null {
        $seen[] = $page::class;

        return null;
    });
    OrielView::registerRenderHook(TablesRenderHook::ToolbarEnd, function (Table $table, $page) use (&$seen): Text {
        $seen[] = $table->getQueryStringIdentifier().'@'.$page::class;

        return Text::make('t');
    });

    rhPage();

    expect($seen)->toBe([RhPage::class, 'posts@'.RhPage::class]);
});

it('places the header hooks around the heading, the actions and each widget band', function (): void {
    foreach ([
        PanelsRenderHook::PageHeaderHeadingBefore, PanelsRenderHook::PageHeaderHeadingAfter,
        PanelsRenderHook::PageHeaderActionsBefore, PanelsRenderHook::PageHeaderActionsAfter,
        PanelsRenderHook::PageHeaderWidgetsBefore, PanelsRenderHook::PageHeaderWidgetsStart, PanelsRenderHook::PageHeaderWidgetsEnd, PanelsRenderHook::PageHeaderWidgetsAfter,
        PanelsRenderHook::PageFooterWidgetsBefore, PanelsRenderHook::PageFooterWidgetsStart, PanelsRenderHook::PageFooterWidgetsEnd, PanelsRenderHook::PageFooterWidgetsAfter,
    ] as $hook) {
        OrielView::registerRenderHook($hook, fn (): Text => Text::make($hook->value));
    }

    expect(rhTexts(rhPage()))->toBe([
        'page.header.heading.before',
        'page.header.heading.after',
        'page.header.actions.before',
        'page.header.actions.after',
        'page.header-widgets.before',
        'page.header-widgets.start',
        'page.header-widgets.end',
        'page.header-widgets.after',
        'body',
        'authored',
        'page.footer-widgets.before',
        'page.footer-widgets.start',
        'page.footer-widgets.end',
        'page.footer-widgets.after',
    ]);
});

it('fills a table region after the author\'s nodes, once per table, handing the closure the table', function (): void {
    $tables = [];
    OrielView::registerRenderHook(TablesRenderHook::ToolbarEnd, function (Table $table) use (&$tables): Text {
        $tables[] = $table->getQueryStringIdentifier();

        return Text::make('hooked');
    });
    OrielView::registerRenderHook(TablesRenderHook::ContentBefore, fn (): Text => Text::make('above'));

    $page = new RhPage;
    $request = inertiaRequest('/rh');
    $first = invokePage($page, $request)['props']['envelope']['schema'];
    $texts = rhTexts($first);

    $table = firstChildNodeOfType($first, 'table');

    expect(rhTexts(['slots' => ['toolbar-end' => $table['slots']['toolbar-end']]]))->toBe(['authored', 'hooked'])
        ->and(rhTexts(['slots' => ['above-content' => $table['slots']['above-content']]]))->toBe(['above'])
        ->and(array_count_values($texts)['hooked'])->toBe(1);
});

it('fills a table the page hands to a second walk once', function (): void {
    OrielView::registerRenderHook(TablesRenderHook::ToolbarEnd, fn (): Text => Text::make('hooked'));

    $page = new RhMemoPage;
    invokePage($page, inertiaRequest('/'));
    $again = $page->envelope()->toArray()['schema'];

    expect(array_count_values(rhTexts($again))['hooked'])->toBe(1);
});

it('refuses a bulk action in a hooked table region as the author\'s own region does', function (): void {
    OrielView::registerRenderHook(TablesRenderHook::ToolbarEnd, fn (): BulkAction => BulkAction::make('Archive')->action('/archive'));

    expect(fn () => rhPage())->toThrow(InvalidArgumentException::class, 'cannot go in the table\'s');
});

it('routes and calls an action a page hook returns, as the author\'s own', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Action => Action::make('Hooked')->key('hooked')->action(function (): void {
        RhLog::$ran[] = 'page hook';
    }));
    OrielView::registerRenderHook(PanelsRenderHook::PageHeaderActionsAfter, fn (): Action => Action::make('Beside')->key('beside')->action(function (): void {
        RhLog::$ran[] = 'header hook';
    }));
    OrielView::registerRenderHook(TablesRenderHook::ToolbarEnd, fn (): Action => Action::make('Export')->key('export')->action(function (): void {
        RhLog::$ran[] = 'table hook';
    }));

    $drawn = json_encode($this->get('/rh', ['X-Inertia' => 'true'])->json('props.envelope.schema'), JSON_UNESCAPED_SLASHES);

    expect($drawn)->toContain('/rh/'.Page::CALL_SEGMENT.'/hooked')->toContain('/rh/'.Page::CALL_SEGMENT.'/beside')->toContain('/rh/'.Page::CALL_SEGMENT.'/export');

    $this->callAction('/rh', 'hooked')->assertRedirect();
    $this->callAction('/rh', 'beside')->assertRedirect();
    $this->callAction('/rh', 'export')->assertRedirect();

    expect(RhLog::$ran)->toBe(['page hook', 'header hook', 'table hook']);
});

it('refuses the call of a hooked action the reader may not see or run, as for the author\'s own', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): array => [
        Action::make('Hidden')->key('hidden')->hidden()->action(function (): void {
            RhLog::$ran[] = 'hidden';
        }),
        Action::make('Denied')->key('denied')->authorize(false)->action(function (): void {
            RhLog::$ran[] = 'denied';
        }),
    ]);

    $this->callAction('/rh', 'hidden')->assertNotFound();
    $this->callAction('/rh', 'denied')->assertForbidden();

    expect(RhLog::$ran)->toBe([]);
});

it('keeps a table hook\'s node through a region reload', function (): void {
    OrielView::registerRenderHook(TablesRenderHook::ToolbarEnd, fn (): Text => Text::make('hooked'));

    $page = new RhRegionPage;
    $full = invokePage($page, inertiaRequest('/'))['props']['regions']['posts'];
    $sorted = invokePage($page, regionPartialRequest(['regions.posts'], ['posts' => ['sort' => '-title']]))['props']['regions']['posts'];

    expect(rhTexts($full[0]))->toContain('hooked')
        ->and(rhTexts($sorted[0]))->toContain('hooked');
});

it('matches a resource scope, and draws the list page table hooks around its table', function (): void {
    Schema::create('rh_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    RhResource::routes();
    OrielView::registerRenderHook(PanelsRenderHook::ResourcePagesListRecordsTableBefore, fn (): Text => Text::make('before table'), RhResource::class);
    OrielView::registerRenderHook(PanelsRenderHook::ResourcePagesListRecordsTableAfter, fn (): Text => Text::make('after table'), RhResource::class);
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Text => Text::make('wrong resource'), RhPage::class);
    OrielView::registerRenderHook(TablesRenderHook::ToolbarEnd, fn (): Text => Text::make('toolbar hook'), RhResource::class);

    $texts = rhTexts(inertiaPage('/rh-posts')['props']['envelope']['schema']);

    expect($texts)->toContain('before table')->toContain('after table')->not->toContain('wrong resource')
        ->and(array_count_values($texts)['toolbar hook'])->toBe(1);
});

it('draws nothing and changes no wire when no hook is registered', function (): void {
    $bare = rhPage();

    expect(rhTexts($bare))->toBe(['body', 'authored'])
        ->and(json_encode($bare))->not->toContain('hook');
});

it('keeps a registration to its lifecycle: the next scope starts from the boot-time registry', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Text => Text::make('request only'));

    expect(rhTexts(rhPage()))->toContain('request only');

    app()->forgetScopedInstances();

    expect(rhTexts(rhPage()))->not->toContain('request only');
});

it('clears every registration with flushRenderHooks', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Text => Text::make('gone'));
    OrielView::flushRenderHooks();

    expect(rhTexts(rhPage()))->not->toContain('gone');
});
