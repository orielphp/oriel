<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Search\SearchRegistry;
use Oriel\Oriel\Tests\Fixtures\SearchResources\DiscoveredGadgetResource;

/*
 * ADR-0154: the navigation list the shell draws, sent as one lazy shared prop. Resources come from
 * the search registry's discovery, pages from the GET routes that bind them, each through a gate
 * Oriel already asks.
 */
class NvProject extends Model
{
    protected $table = 'nv_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<NvTask, $this> */
    public function nvTasks(): HasMany
    {
        return $this->hasMany(NvTask::class, 'project_id');
    }
}

class NvTask extends Model
{
    protected $table = 'nv_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<NvProject, $this> */
    public function nvProject(): BelongsTo
    {
        return $this->belongsTo(NvProject::class, 'project_id');
    }
}

class NvClient extends Model
{
    protected $table = 'nv_clients';
}

class NvAudit extends Model
{
    protected $table = 'nv_audits';
}

class NvPolicy
{
    /** @var list<class-string> */
    public static array $refused = [];

    public function viewAny(?object $user): bool
    {
        return ! in_array(static::class, static::$refused, true);
    }
}

class NvProjectPolicy extends NvPolicy {}

class NvClientPolicy extends NvPolicy {}

final class NvCalls
{
    /** @var array<string, int> */
    public static array $calls = [];

    public static function count(string $name): void
    {
        self::$calls[$name] = (self::$calls[$name] ?? 0) + 1;
    }
}

abstract class NvBaseResource extends Resource
{
    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('id')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

class NvProjectResource extends NvBaseResource
{
    protected static ?string $model = NvProject::class;

    protected static ?string $navigationIcon = 'folder-kanban';

    protected static ?string $navigationGroup = 'Work';

    public static function getNavigationBadge(): ?string
    {
        NvCalls::count('projects.badge');

        return '12';
    }

    public static function getNavigationBadgeColor(): ?string
    {
        NvCalls::count('projects.color');

        return null;
    }
}

class NvClientResource extends NvBaseResource
{
    protected static ?string $model = NvClient::class;

    protected static ?string $navigationGroup = 'Work';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationBadgeTooltip = 'Clients awaiting review';

    public static function getNavigationBadge(): ?string
    {
        return '3';
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }
}

/** Reachable but not listed. */
class NvAuditResource extends NvBaseResource
{
    protected static ?string $model = NvAudit::class;

    protected static ?string $navigationLabel = 'Audit trail';

    protected static bool $shouldRegisterNavigation = false;
}

class NvTaskResource extends NvBaseResource
{
    protected static ?string $model = NvTask::class;

    protected static ?string $parentResource = NvProjectResource::class;
}

/** Never routed. */
class NvUnroutedResource extends NvBaseResource
{
    protected static ?string $model = NvAudit::class;

    protected static ?string $slug = 'nv-unrouted';
}

abstract class NvBasePage extends Page
{
    protected function content(): array
    {
        return [Text::make('page')];
    }
}

class NvDashboardPage extends NvBasePage
{
    protected static ?string $navigationIcon = 'layout-dashboard';

    protected static ?int $navigationSort = -2;

    public function getBreadcrumbs(): array
    {
        NvCalls::count('dashboard.breadcrumbs');

        return [];
    }
}

class NvSettingsPage extends NvBasePage
{
    protected static ?string $navigationGroup = 'Admin';

    public static function getNavigationBadgeColor(): ?string
    {
        NvCalls::count('settings.color');

        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        NvCalls::count('settings.tooltip');

        return 'Never asked';
    }
}

/** The same label as NvSettingsPage, in another group. */
class NvAccountSettingsPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Nv Settings';

    protected static ?string $navigationGroup = 'Accounts';
}

class NvReportsPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Reports';
}

class NvInboxPage extends NvBasePage
{
    protected static ?int $navigationSort = 0;
}

/** Declares no navigation static, so it is not listed (Q1). */
class NvPlainPage extends NvBasePage {}

class NvOwnedPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Owned';
}

class NvGuardedPage extends NvBasePage
{
    public static bool $open = true;

    protected static ?string $navigationLabel = 'Guarded';

    public static function canAccess(): bool
    {
        return static::$open;
    }
}

class NvHiddenPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Hidden';

    protected static bool $shouldRegisterNavigation = false;
}

class NvPostedPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Posted';
}

class NvPeriodPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Period';
}

class NvTwiceBoundPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Twice';
}

class NvOtherActionPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Other action';

    public function other(): string
    {
        return 'other';
    }
}

/** A resource page that declares a navigation static is still never listed as a page. */
class NvListProjects extends ListRecords
{
    protected static ?string $navigationLabel = 'Custom list';
}

/** A resource's own custom page, bound with the resource default. */
class NvProjectStatsPage extends NvBasePage
{
    protected static ?string $navigationLabel = 'Project stats';
}

/** Opts in through a getter whose answer changes between requests. */
class NvToggledPage extends NvBasePage
{
    public static bool $listed = false;

    public static function getNavigationIcon(): ?string
    {
        return static::$listed ? 'toggle-right' : null;
    }
}

class NvNotAPage {}

/** @return list<string> */
function nvUrls(): array
{
    return array_merge(...array_map(fn (array $group): array => array_column($group['items'], 'url'), nvPayload()['groups']));
}

/** Routes registered inside a test, then the scan forgotten so it sees them. */
function nvRescan(): void
{
    Route::getRoutes()->refreshNameLookups();
    OrielNavigation::flush();
}

/** @return array<string, mixed> */
function nvPayload(): array
{
    return OrielNavigation::share()['orielNavigation']();
}

/**
 * Every item's label, group by group, the ungrouped group named ''.
 *
 * @return array<string, list<string>>
 */
function nvLabels(): array
{
    $labels = [];

    foreach (nvPayload()['groups'] as $group) {
        $labels[$group['label'] ?? ''] = array_column($group['items'], 'label');
    }

    return $labels;
}

beforeEach(function (): void {
    Schema::create('nv_projects', function (Blueprint $table): void {
        $table->id();
    });
    Schema::create('nv_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
    });

    NvCalls::$calls = [];
    NvPolicy::$refused = [];
    NvGuardedPage::$open = true;
    Gate::policy(NvProject::class, NvProjectPolicy::class);
    Gate::policy(NvClient::class, NvClientPolicy::class);

    NvProjectResource::routes();
    NvClientResource::routes();
    NvAuditResource::routes();
    NvTaskResource::routes();

    Page::route('nv-dashboard', NvDashboardPage::class);
    Route::get('nv-settings', NvSettingsPage::class);
    Route::get('nv-account-settings', NvAccountSettingsPage::class)->name('nv-account-settings');
    Page::route('nv-reports', NvReportsPage::class);
    Page::route('/nv-inbox/', NvInboxPage::class);
    Page::route('nv-plain', NvPlainPage::class);
    Page::route('nv-owned/{user}', NvOwnedPage::class);
    Page::route('nv-guarded', NvGuardedPage::class);
    Page::route('nv-hidden', NvHiddenPage::class);
    Route::post('nv-posted', NvPostedPage::class);
    Route::get('nv-closure', fn (): string => 'closure');
    Route::getRoutes()->refreshNameLookups();

    config()->set('oriel.search.resources', [NvProjectResource::class, NvClientResource::class, NvAuditResource::class, NvTaskResource::class]);
    config()->set('oriel.navigation.pages', []);
    SearchRegistry::flush();
    OrielNavigation::flush();
});

afterEach(function (): void {
    SearchRegistry::flush();
    OrielNavigation::flush();
    Schema::dropIfExists('nv_tasks');
    Schema::dropIfExists('nv_projects');
});

it('sends the whole payload minimised, with relative urls', function (): void {
    expect(nvPayload())->toBe(['groups' => [
        ['items' => [
            ['label' => 'Nv Dashboard', 'url' => '/nv-dashboard', 'icon' => 'layout-dashboard'],
            ['label' => 'Guarded', 'url' => '/nv-guarded'],
            ['label' => 'Reports', 'url' => '/nv-reports'],
            ['label' => 'Nv Inbox', 'url' => '/nv-inbox'],
        ]],
        ['label' => 'Work', 'items' => [
            ['label' => 'Nv Projects', 'url' => '/nv-projects', 'icon' => 'folder-kanban', 'badge' => ['value' => '12']],
            ['label' => 'Nv Clients', 'url' => '/nv-clients', 'badge' => ['value' => '3', 'color' => 'warning', 'tooltip' => 'Clients awaiting review']],
        ]],
        ['label' => 'Accounts', 'items' => [
            ['label' => 'Nv Settings', 'url' => '/nv-account-settings'],
        ]],
        ['label' => 'Admin', 'items' => [
            ['label' => 'Nv Settings', 'url' => '/nv-settings'],
        ]],
    ]]);
});

it('finds a page bound by Page::route() and one bound by Route::get()', function (): void {
    $urls = array_merge(...array_map(fn (array $group): array => array_column($group['items'], 'url'), nvPayload()['groups']));

    expect($urls)->toContain('/nv-dashboard')->toContain('/nv-settings');
});

it('leaves out parameterised, non GET, closure and resource page routes, and pages that declare no navigation static', function (): void {
    $urls = array_merge(...array_map(fn (array $group): array => array_column($group['items'], 'url'), nvPayload()['groups']));

    expect($urls)->not->toContain('/nv-owned/{user}')
        ->not->toContain('/nv-posted')
        ->not->toContain('/nv-closure')
        ->not->toContain('/nv-plain')
        // The positive control: an opted in page beside them is listed.
        ->toContain('/nv-reports')
        // The resource's list page is listed once, as the resource, never as a page.
        ->and(array_count_values($urls)['/nv-projects'])->toBe(1);
});

it('lists a page whose route has only an optional parameter at its url without the placeholder', function (): void {
    Route::get('nv-period/{period?}', NvPeriodPage::class);
    nvRescan();

    expect(nvUrls())->toContain('/nv-period')->not->toContain('/nv-period/{period?}');
});

it('never lists a resource page as a page, though it declares a navigation static', function (): void {
    Route::get('nv-custom-list', NvListProjects::class);
    nvRescan();

    expect(nvUrls())->not->toContain('/nv-custom-list')->toContain('/nv-reports');
});

it('never lists a page a resource binds with its resource default', function (): void {
    Route::get('nv-projects-stats', NvProjectStatsPage::class)->defaults('resource', NvProjectResource::class);
    Route::get('nv-stats', NvProjectStatsPage::class);
    nvRescan();

    // The same page bound without the default is listed.
    expect(nvUrls())->not->toContain('/nv-projects-stats')->toContain('/nv-stats');
});

it('binds a page only through a route to its __invoke', function (): void {
    Route::get('nv-other', [NvOtherActionPage::class, 'other']);
    Route::get('nv-other-page', NvOtherActionPage::class);
    nvRescan();

    expect(nvUrls())->not->toContain('/nv-other')->toContain('/nv-other-page');
});

it('lists a page bound by two GET routes at the first', function (): void {
    Route::get('nv-twice-first', NvTwiceBoundPage::class);
    Route::get('nv-twice-second', NvTwiceBoundPage::class);
    nvRescan();

    expect(nvUrls())->toContain('/nv-twice-first')->not->toContain('/nv-twice-second');
});

it('asks a page\'s navigation getters on every payload, not once per process', function (): void {
    Page::route('nv-toggled', NvToggledPage::class);
    nvRescan();
    NvToggledPage::$listed = false;

    expect(nvUrls())->not->toContain('/nv-toggled');

    NvToggledPage::$listed = true;

    expect(nvUrls())->toContain('/nv-toggled');
});

it('hides a resource or page whose shouldRegisterNavigation() is false, beside one that is listed', function (): void {
    $labels = array_merge(...array_values(nvLabels()));

    expect($labels)->not->toContain('Audit trail')->not->toContain('Hidden')
        ->toContain('Nv Clients')->toContain('Reports');
});

it('hides a resource whose viewAny the policy refuses, beside one it allows', function (): void {
    NvPolicy::$refused = [NvClientPolicy::class];

    expect(nvLabels()['Work'])->toBe(['Nv Projects']);
});

it('hides a page whose canAccess() refuses, beside one it allows', function (): void {
    NvGuardedPage::$open = false;

    expect(nvLabels()[''])->not->toContain('Guarded')->toContain('Reports');
});

it('leaves a nested resource out, since its list needs a parent record', function (): void {
    $labels = array_merge(...array_values(nvLabels()));

    expect($labels)->not->toContain('Nv Tasks')->toContain('Nv Projects');
});

it('skips a discovered resource with no registered routes, and lists it once routed', function (): void {
    config()->set('oriel.search.resources', []);
    config()->set('oriel.search.path', __DIR__.'/Fixtures/SearchResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\SearchResources');
    SearchRegistry::flush();

    expect(nvLabels())->not->toHaveKey('Gs Gadgets');

    DiscoveredGadgetResource::routes();
    Route::getRoutes()->refreshNameLookups();

    expect(nvLabels()[''])->toContain('Gs Gadgets');
});

it('throws for a resource the explicit search list names with no registered routes', function (): void {
    config()->set('oriel.search.resources', [NvProjectResource::class, NvUnroutedResource::class]);
    SearchRegistry::flush();

    expect(fn () => nvPayload())->toThrow(InvalidArgumentException::class, 'NvUnroutedResource');
    expect(fn () => nvPayload())->toThrow(InvalidArgumentException::class, 'routes()');
});

it('orders by sort, an unsorted item counting as -1, then by label', function (): void {
    // Dashboard sorts at -2, before the unsorted Guarded and Reports (-1, then by label), which
    // come before Inbox at 0.
    expect(nvLabels()[''])->toBe(['Nv Dashboard', 'Guarded', 'Reports', 'Nv Inbox']);
});

it('orders groups by their first item, then by label, after the ungrouped items', function (): void {
    // Every group's first item is unsorted (-1), so the item labels decide: "Nv Projects" before
    // "Nv Settings", and the two settings groups tie on that label and fall to their own.
    expect(array_keys(nvLabels()))->toBe(['', 'Work', 'Accounts', 'Admin']);
});

it('orders groups by their first item\'s sort before its label', function (): void {
    config()->set('oriel.search.resources', [NvClientResource::class]);
    config()->set('oriel.navigation.pages', [NvSettingsPage::class]);
    SearchRegistry::flush();
    OrielNavigation::flush();

    // "Nv Clients" sorts at 1 and Admin's item is unsorted (-1), so Admin leads although "Nv
    // Clients" reads first.
    expect(array_keys(nvLabels()))->toBe(['Admin', 'Work']);
});

it('breaks a tie between two groups\' first items by the group label', function (): void {
    config()->set('oriel.search.resources', [NvClientResource::class]);
    config()->set('oriel.navigation.pages', [NvSettingsPage::class, NvAccountSettingsPage::class]);
    SearchRegistry::flush();
    OrielNavigation::flush();

    expect(array_keys(nvLabels()))->toBe(['Accounts', 'Admin', 'Work']);
});

it('calls the badge colour only for an item with a badge, which it sends', function (): void {
    nvPayload();

    // The settings page has a colour and a tooltip but no badge, so neither is ever asked.
    expect(NvCalls::$calls)->toBe(['projects.badge' => 1, 'projects.color' => 1]);
});

it('sends a badge tooltip beside the value only when one is set, on a resource and a page alike', function (): void {
    $work = collect(nvPayload()['groups'])->firstWhere('label', 'Work')['items'];

    expect($work[0]['badge'])->toBe(['value' => '12'])
        ->and($work[1]['badge'])->toBe(['value' => '3', 'color' => 'warning', 'tooltip' => 'Clients awaiting review'])
        ->and(NvClientResource::getNavigationBadgeTooltip())->toBe('Clients awaiting review')
        ->and(NvProjectResource::getNavigationBadgeTooltip())->toBeNull()
        ->and(NvDashboardPage::getNavigationBadgeTooltip())->toBeNull();
});

it('leaves out a blank badge tooltip, as v5 draws none for it', function (string $tooltip): void {
    $resource = new class extends NvClientResource
    {
        public static string $blank = '';

        public static function getNavigationBadgeTooltip(): string
        {
            return self::$blank;
        }

        public static function getSlug(): string
        {
            return 'nv-clients';
        }
    };
    $resource::$blank = $tooltip;

    config()->set('oriel.search.resources', [$resource::class]);
    SearchRegistry::flush();

    $item = collect(collect(nvPayload()['groups'])->firstWhere('label', 'Work')['items'])->firstWhere('label', 'Nv Clients');

    expect($item['badge'])->toBe(['value' => '3', 'color' => 'warning']);
})->with(['empty' => [''], 'whitespace' => ['  ']]);

it('leaves out a blank badge but sends a zero, as v5 asks filled()', function (?string $value, ?array $badge): void {
    $resource = new class extends NvProjectResource
    {
        public static ?string $value = null;

        public static function getNavigationBadge(): ?string
        {
            return self::$value;
        }

        public static function getSlug(): string
        {
            return 'nv-projects';
        }
    };
    $resource::$value = $value;

    config()->set('oriel.search.resources', [$resource::class]);
    SearchRegistry::flush();

    $item = collect(collect(nvPayload()['groups'])->firstWhere('label', 'Work')['items'])->firstWhere('label', 'Nv Projects');

    expect($item['badge'] ?? null)->toBe($badge);
})->with([
    'empty' => ['', null],
    'whitespace' => ['  ', null],
    'null' => [null, null],
    'zero' => ['0', ['value' => '0']],
]);

it('refuses a badge colour that is neither one of the six nor a well formed color name, naming both', function (string $color): void {
    $resource = new class($color) extends NvClientResource
    {
        public static string $color = '';

        public function __construct(string $color)
        {
            self::$color = $color;
        }

        public static function getNavigationBadgeColor(): ?string
        {
            return self::$color;
        }

        public static function getSlug(): string
        {
            return 'nv-clients';
        }
    };

    config()->set('oriel.search.resources', [$resource::class]);
    SearchRegistry::flush();

    expect(fn () => nvPayload())->toThrow(InvalidArgumentException::class, '"'.$color.'"')
        ->and(fn () => nvPayload())->toThrow(InvalidArgumentException::class, '"danger", "gray", "info", "primary", "success", "warning"')
        ->and(fn () => nvPayload())->toThrow(InvalidArgumentException::class, '^[a-z][a-z0-9]*(-[a-z0-9]+)*$');
})->with(['upper case' => 'Fuchsia', 'space' => 'acme teal', 'underscore' => 'acme_teal', 'leading digit' => '1teal', 'trailing dash' => 'acme-', 'a style' => 'red;x']);

it('sends a badge color the app defines as CSS tokens, with the same name pattern as every other component', function (string $color): void {
    $resource = new class($color) extends NvClientResource
    {
        public static string $color = '';

        public function __construct(string $color)
        {
            self::$color = $color;
        }

        public static function getNavigationBadgeColor(): ?string
        {
            return self::$color;
        }

        public static function getSlug(): string
        {
            return 'nv-clients';
        }
    };

    config()->set('oriel.search.resources', [$resource::class]);
    SearchRegistry::flush();

    $badges = collect(nvPayload()['groups'])->flatMap(fn (array $group): array => $group['items'])->pluck('badge.color')->filter()->all();

    expect($badges)->toContain($color);
})->with(['one word' => 'teal', 'with a dash' => 'acme-teal', 'with digits' => 'brand2-dark']);

it('replaces the route scan with the explicit page list, which needs no navigation static', function (): void {
    config()->set('oriel.navigation.pages', [NvPlainPage::class, NvSettingsPage::class]);
    OrielNavigation::flush();

    expect(nvLabels()[''])->toBe(['Nv Plain'])
        ->and(nvLabels()['Admin'])->toBe(['Nv Settings']);
});

it('throws on an explicit page entry that is not a routed page', function (string $entry, string $message): void {
    config()->set('oriel.navigation.pages', [$entry]);
    OrielNavigation::flush();

    expect(fn () => nvPayload())->toThrow(InvalidArgumentException::class, $message);
})->with([
    'not a page' => [NvNotAPage::class, 'NvNotAPage'],
    'parameterised' => [NvOwnedPage::class, 'NvOwnedPage'],
    'no such class' => ['App\\Nope\\Missing', 'App\\Nope\\Missing'],
]);

it('scans a compiled route collection as it scans a fresh one', function (): void {
    $fresh = nvPayload();

    foreach (Route::getRoutes() as $route) {
        $route->prepareForSerialization();
    }

    app('router')->setCompiledRoutes(unserialize(serialize(Route::getRoutes()->compile())));
    OrielNavigation::flush();

    expect(Route::getRoutes())->toBeInstanceOf(CompiledRouteCollection::class)
        ->and(nvPayload())->toBe($fresh);
});

it('resolves the prop once on a full visit and never on a partial reload that does not name it', function (): void {
    Inertia::share(OrielNavigation::share());

    $full = $this->get('/nv-dashboard', ['X-Inertia' => 'true'])->assertOk()->json('props');

    expect($full)->toHaveKey('orielNavigation')
        ->and($full)->toHaveKey('orielBreadcrumbs')
        ->and(NvCalls::$calls['projects.badge'])->toBe(1)
        ->and(NvCalls::$calls['dashboard.breadcrumbs'])->toBe(1);

    NvCalls::$calls = [];

    $partial = $this->get('/nv-dashboard', [
        'X-Inertia' => 'true',
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => 'envelope',
    ])->assertOk()->json('props');

    expect($partial)->not->toHaveKey('orielNavigation')
        ->and($partial)->not->toHaveKey('orielBreadcrumbs')
        ->and($partial)->toHaveKey('envelope')
        ->and(NvCalls::$calls)->toBe([]);
});

it('refuses the two shell props in extraProps()', function (string $prop): void {
    $page = new class($prop) extends NvBasePage
    {
        public function __construct(private string $prop) {}

        protected function extraProps(): array
        {
            return [$this->prop => []];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))->toThrow(RuntimeException::class, "reserved \"{$prop}\" prop");
})->with(['orielNavigation', 'orielBreadcrumbs']);
