<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;
use Oriel\Oriel\Support\PersistedTableState;
use Oriel\Oriel\Testing\CallsActions;
use Oriel\Oriel\Testing\TestAction;

/*
 * The chrome hooks (ADR-0179 amendment): body, layout, simple layout, content and footer points,
 * drawn by the shell the page sits in, so the server carries their nodes as reserved regions
 * named hook-<point>, which no partial reload asks for unless the shell does.
 */

uses(CallsActions::class);

class RchMember extends Model
{
    protected $table = 'rch_members';

    protected $guarded = [];

    public $timestamps = false;
}

final class RchLog
{
    /** @var list<string> */
    public static array $ran = [];
}

class RchPage extends Page
{
    protected function content(): array
    {
        return [Text::make('body'), Table::make('posts')->queryStringIdentifier('posts')->records(fn (): array => [['_key' => '1', 'title' => 'One']])->columns([TextColumn::make('title')->sortable()])];
    }
}

class RchOtherPage extends Page
{
    protected function content(): array
    {
        return [Text::make('other')];
    }
}

class RchRegionPage extends Page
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

class RchResource {}

class RchResourcePage extends RchOtherPage
{
    public function renderHookResource(): ?string
    {
        return RchResource::class;
    }
}

class RchMemberPage extends Page
{
    protected function content(): array
    {
        return [Table::make('members')->query(RchMember::query())->columns([TextColumn::make('name')->sortable()])->persistSortInSession()];
    }
}

/** @return array<string, array{string, string}> */
function rchPoints(): array
{
    return [
        'body start' => ['body.start', 'body-start'],
        'body end' => ['body.end', 'body-end'],
        'layout start' => ['layout.start', 'layout-start'],
        'layout end' => ['layout.end', 'layout-end'],
        'simple layout start' => ['simple-layout.start', 'simple-layout-start'],
        'simple layout end' => ['simple-layout.end', 'simple-layout-end'],
        'content before' => ['content.before', 'content-before'],
        'content after' => ['content.after', 'content-after'],
        'content start' => ['content.start', 'content-start'],
        'content end' => ['content.end', 'content-end'],
        'footer' => ['footer', 'footer'],
        'sidebar start' => ['sidebar.start', 'sidebar-start'],
        'sidebar logo before' => ['sidebar.logo.before', 'sidebar-logo-before'],
        'sidebar logo after' => ['sidebar.logo.after', 'sidebar-logo-after'],
        'sidebar nav start' => ['sidebar.nav.start', 'sidebar-nav-start'],
        'sidebar nav end' => ['sidebar.nav.end', 'sidebar-nav-end'],
        'sidebar footer' => ['sidebar.footer', 'sidebar-footer'],
        'topbar before' => ['topbar.before', 'topbar-before'],
        'topbar after' => ['topbar.after', 'topbar-after'],
        'topbar start' => ['topbar.start', 'topbar-start'],
        'topbar end' => ['topbar.end', 'topbar-end'],
        'topbar logo before' => ['topbar.logo.before', 'topbar-logo-before'],
        'topbar logo after' => ['topbar.logo.after', 'topbar-logo-after'],
        'user menu before' => ['user-menu.before', 'user-menu-before'],
        'user menu after' => ['user-menu.after', 'user-menu-after'],
        'user menu profile before' => ['user-menu.profile.before', 'user-menu-profile-before'],
        'user menu profile after' => ['user-menu.profile.after', 'user-menu-profile-after'],
        'global search before' => ['global-search.before', 'global-search-before'],
        'global search after' => ['global-search.after', 'global-search-after'],
        'global search start' => ['global-search.start', 'global-search-start'],
        'global search end' => ['global-search.end', 'global-search-end'],
    ];
}

/** @return array<string, mixed> */
function rchProps(Page $page = new RchPage, string $uri = '/rch'): array
{
    return invokePage($page, inertiaRequest($uri))['props'];
}

function rchTexts(array $nodes): array
{
    return array_values(array_map(static fn (array $node): string => $node['props']['content'], $nodes));
}

beforeEach(function (): void {
    RchLog::$ran = [];
    Schema::create('rch_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    RchMember::insert([['name' => 'Ada'], ['name' => 'Grace']]);
    Route::middleware('web')->group(function (): void {
        Page::route('rch', RchPage::class);
        Page::route('rch-other', RchOtherPage::class);
        Page::route('rch-region', RchRegionPage::class);
        Page::route('rch-members', RchMemberPage::class);
    });
});

afterEach(fn () => OrielView::flushRenderHooks());

it('carries each chrome point as a reserved region leaf named after it', function (string $hook, string $point): void {
    $profile = str_contains($hook, 'profile');
    OrielView::registerRenderHook(PanelsRenderHook::from($hook), fn (): Text|Action => $profile ? Action::make('Hooked')->key('hooked')->action(fn () => null) : Text::make('hooked'));

    $nodes = rchProps()['regions']["hook-{$point}"];

    expect($profile ? $nodes[0]['props']['label'] : rchTexts($nodes)[0])->toBe($profile ? 'Hooked' : 'hooked')
        ->and(PanelsRenderHook::from($hook)->isChrome())->toBeTrue();
})->with(rchPoints());

it('keeps the 31 shell points chrome and the page points not', function (): void {
    $chrome = array_filter(PanelsRenderHook::cases(), fn (PanelsRenderHook $hook): bool => $hook->isChrome());

    expect($chrome)->toHaveCount(31)
        ->and(PanelsRenderHook::PageStart->isChrome())->toBeFalse();
});

it('takes actions only in the user menu profile points, and says so', function (string $hook): void {
    OrielView::registerRenderHook(PanelsRenderHook::from($hook), fn (): Text => Text::make('not an action'));

    expect(fn () => rchProps())->toThrow(RuntimeException::class, 'takes actions only');
})->with(['before' => 'user-menu.profile.before', 'after' => 'user-menu.profile.after']);

it('refuses a confirming action in a user menu profile point, and names the way out', function (string $hook): void {
    OrielView::registerRenderHook(PanelsRenderHook::from($hook), fn (): Action => Action::make('Wipe')->key('wipe')->requiresConfirmation()->action(fn () => null));

    expect(fn () => rchProps())->toThrow(RuntimeException::class, 'cannot require confirmation');
})->with(['before' => 'user-menu.profile.before', 'after' => 'user-menu.profile.after']);

it('refuses a table in a new shell point too, and a form', function (string $hook): void {
    OrielView::registerRenderHook(PanelsRenderHook::from($hook), fn (): Table => Table::make('t')->records(fn (): array => []));

    expect(fn () => rchProps())->toThrow(RuntimeException::class, 'cannot go in a chrome hook');
})->with(['sidebar' => 'sidebar.nav.start', 'topbar' => 'topbar.end', 'search' => 'global-search.start', 'user menu' => 'user-menu.before']);

it('adds no key and no byte when no chrome hook matches the page', function (): void {
    $without = json_encode(rchProps(), JSON_THROW_ON_ERROR);

    OrielView::registerRenderHook(PanelsRenderHook::ContentStart, fn (): Text => Text::make('elsewhere'), RchOtherPage::class);

    expect(rchProps())->not->toHaveKey('regions')
        ->and(json_encode(rchProps(), JSON_THROW_ON_ERROR))->toBe($without);
});

it('draws a hook only on the page or resource it is scoped to', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::Footer, fn (): Text => Text::make('page only'), RchOtherPage::class);
    OrielView::registerRenderHook(PanelsRenderHook::ContentEnd, fn (): Text => Text::make('resource only'), RchResource::class);

    expect(rchProps(new RchPage))->not->toHaveKey('regions')
        ->and(rchTexts(rchProps(new RchOtherPage, '/rch-other')['regions']['hook-footer']))->toBe(['page only'])
        ->and(rchProps(new RchOtherPage, '/rch-other')['regions'])->not->toHaveKey('hook-content-end')
        ->and(rchTexts(rchProps(new RchResourcePage, '/rch-other')['regions']['hook-content-end']))->toBe(['resource only']);
});

it('keeps several hooks on a point in registration order', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::Footer, fn (): Text => Text::make('first'));
    OrielView::registerRenderHook(PanelsRenderHook::Footer, fn (): Text => Text::make('second'));

    expect(rchTexts(rchProps()['regions']['hook-footer']))->toBe(['first', 'second']);
});

it('never runs a chrome hook for a table\'s own reload, a poll or an envelope reload', function (): void {
    $calls = 0;
    OrielView::registerRenderHook(PanelsRenderHook::ContentStart, function () use (&$calls): Text {
        $calls++;

        return Text::make('hooked');
    });

    rchProps();
    expect($calls)->toBe(1);

    $calls = 0;
    invokePage(new RchPage, regionPartialRequest(['envelope'], ['posts' => ['sort' => 'title']], 'OrielPage', '/rch'));
    invokePage(new RchRegionPage, regionPartialRequest(['regions.posts'], ['posts' => ['sort' => 'title']], 'OrielPage', '/rch-region'));
    invokePage(new RchRegionPage, regionPartialRequest(['regions.posts'], [], 'OrielPage', '/rch-region'));

    expect($calls)->toBe(0);

    invokePage(new RchPage, regionPartialRequest(['regions.hook-content-start'], [], 'OrielPage', '/rch'));

    expect($calls)->toBe(1);
});

it('keeps the hook regions out of the declared regions, so the envelope check holds both ways', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::ContentStart, fn (): Text => Text::make('hooked'));

    $page = invokePage(new RchRegionPage, inertiaRequest('/rch-region'))['props'];

    expect(array_keys($page['regions']))->toContain('posts', 'hook-content-start')
        ->and(fn () => Region::make('hook-content-start'))->toThrow(InvalidArgumentException::class, 'reserved');

    $undeclared = new class extends Page
    {
        protected function content(): array
        {
            return [Region::make('missing')];
        }
    };

    expect(fn () => invokePage($undeclared, inertiaRequest('/rch')))->toThrow(LogicException::class);
});

it('refuses a string, and a table, region or form node, in a chrome point', function (Closure $returns, string $message): void {
    OrielView::registerRenderHook(PanelsRenderHook::Footer, $returns);

    expect(fn () => rchProps())->toThrow(RuntimeException::class, $message);
})->with([
    'string' => [fn (): string => '<b>x</b>', 'never returns markup'],
    'table' => [fn (): Table => Table::make('t')->records(fn (): array => []), 'cannot go in a chrome hook'],
    'region' => [fn (): Region => Region::make('r'), 'cannot go in a chrome hook'],
    'form' => [fn (): Form => Form::make()->schema([]), 'cannot go in a chrome hook'],
]);

it('routes and calls a hooked action through the page call route with the region it sits in', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::ContentEnd, fn (): Action => Action::make('Sync')->key('sync')->action(function (): void {
        RchLog::$ran[] = 'sync';
    }));

    $drawn = json_encode(rchProps()['regions']['hook-content-end'], JSON_UNESCAPED_SLASHES);

    expect($drawn)->toContain('/rch/'.Page::CALL_SEGMENT.'/sync?region=hook-content-end');

    $this->callAction('/rch', TestAction::make('sync')->region('hook-content-end'))->assertRedirect();

    expect(RchLog::$ran)->toBe(['sync']);

    $this->callAction('/rch', TestAction::make('sync')->region('hook-footer'))->assertNotFound();
});

it('answers a hidden hooked action with 404 and an unauthorized one with 403', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::Footer, fn (): array => [
        Action::make('Hidden')->key('hidden')->action(fn () => null)->hidden(),
        Action::make('Denied')->key('denied')->action(fn () => null)->authorize(fn (): bool => false),
    ]);

    $this->callAction('/rch', TestAction::make('hidden')->region('hook-footer'))->assertNotFound();
    $this->callAction('/rch', TestAction::make('denied')->region('hook-footer'))->assertForbidden();
});

it('mounts a hooked action\'s modal and answers its reactive pass through the region', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::Footer, fn (): Action => Action::make('Rename')->key('rename')
        ->schema([TextInput::make('title'), TextInput::make('note')->visible(function (Get $get): bool {
            RchLog::$ran[] = 'asked';

            return $get('title') !== 'hide';
        })])
        ->action(fn () => null));

    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP, 'X-Inertia-Partial-Component' => 'OrielPage'];
    $payload = ['state' => ['title' => 'hide'], 'updated' => 'title', 'action' => 'rename', Page::REACTIVE_REGION_KEY => 'hook-footer', Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true];

    $scope = $this->post('/rch/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], $headers)->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($scope)->not->toBeNull()
        ->and(json_encode($scope))->not->toContain('"note"')
        ->and(RchLog::$ran)->not->toBe([]);

    expect($this->post('/rch/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [...$payload, Page::REACTIVE_REGION_KEY => 'hook-elsewhere']], $headers)->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP))->toBeNull();
});

it('neither writes nor restores session table state for a chrome region fetch, mount header or not', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::Footer, fn (): Text => Text::make('hooked'));
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => 'regions.hook-footer'];

    $this->get('/rch-members?sort=-name', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();
    $key = PersistedTableState::sessionKey('rch-members', 'members');
    $stored = session()->get($key);
    expect($stored)->not->toBeNull();

    session()->forget($key);

    foreach ([[], [PersistedTableState::MOUNT_HEADER => '1'], [PersistedTableState::MOUNT_HEADER => 'members']] as $extra) {
        $this->get('/rch-members', [...$headers, ...$extra])->assertOk()->assertJsonPath('props.regions.hook-footer.0.props.content', 'hooked');
    }

    expect(session()->has($key))->toBeFalse();
});

it('runs none of the 31 chrome hooks for a table\'s own reload, and all of them for a full visit', function (): void {
    $calls = 0;

    foreach (PanelsRenderHook::CHROME as $hook) {
        OrielView::registerRenderHook($hook, function () use (&$calls, $hook): Text|Action {
            $calls++;

            return $hook->isMenuItems() ? Action::make('Hooked')->key('hooked')->action(fn () => null) : Text::make('hooked');
        });
    }

    rchProps();
    expect($calls)->toBe(31);

    $calls = 0;
    invokePage(new RchPage, regionPartialRequest(['envelope'], ['posts' => ['sort' => 'title']], 'OrielPage', '/rch'));
    invokePage(new RchRegionPage, regionPartialRequest(['regions.posts'], ['posts' => ['sort' => 'title']], 'OrielPage', '/rch-region'));

    expect($calls)->toBe(0);
});
