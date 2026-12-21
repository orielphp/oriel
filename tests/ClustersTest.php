<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Clusters\Cluster;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Oriel;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Search\SearchRegistry;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;
use Oriel\Oriel\Testing\CallsActions;

/*
 * ADR-0181 slice 5: a member page or resource names a cluster with `$cluster`. The cluster is one
 * navigation item, its members leave the list and draw as the sub navigation on each of them.
 */

uses(CallsActions::class);

class ClSettingsCluster extends Cluster
{
    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $clusterBreadcrumb = 'Settings';

    protected static ?string $navigationIcon = 'settings';

    protected static ?string $navigationGroup = 'Admin';

    protected static ?int $navigationSort = 5;

    public static ?SubNavigationPosition $placed = null;

    public static bool $subNavigation = true;

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        return static::$placed ?? parent::getSubNavigationPosition();
    }

    public static function shouldRegisterSubNavigation(): bool
    {
        return static::$subNavigation;
    }
}

class ClDefaultCluster extends Cluster {}

class ClGadget extends Model
{
    protected $table = 'cl_gadgets';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<ClPart, $this> */
    public function clParts(): HasMany
    {
        return $this->hasMany(ClPart::class, 'gadget_id');
    }
}

class ClPart extends Model
{
    protected $table = 'cl_parts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<ClGadget, $this> */
    public function clGadget(): BelongsTo
    {
        return $this->belongsTo(ClGadget::class, 'gadget_id');
    }
}

class ClPolicy
{
    public static bool $deny = false;

    public function viewAny(?object $user): bool
    {
        return ! static::$deny;
    }

    public function view(?object $user, Model $record): bool
    {
        return true;
    }

    public function update(?object $user, Model $record): bool
    {
        return true;
    }
}

class ClRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required']];
    }
}

class ClLog
{
    /** @var list<string> */
    public static array $ran = [];
}

class ClProfilePage extends Page
{
    use InteractsWithHeader;

    public static bool $open = true;

    protected static ?string $cluster = ClSettingsCluster::class;

    protected static ?string $navigationLabel = 'Profile';

    protected static ?string $navigationIcon = 'user';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return static::$open;
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('profile')]);
    }
}

class ClPasswordPage extends Page
{
    use InteractsWithHeader;

    protected static ?string $cluster = ClSettingsCluster::class;

    protected static ?string $navigationLabel = 'Password';

    protected static ?string $navigationGroup = 'Security';

    protected static ?int $navigationSort = 3;

    protected static ?string $breadcrumb = 'Settings';

    public static bool $open = true;

    public static function canAccess(): bool
    {
        return static::$open;
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('password')]);
    }
}

class ClOwnPositionPage extends Page
{
    use InteractsWithHeader;

    protected static ?string $cluster = ClSettingsCluster::class;

    protected static ?string $navigationLabel = 'Own position';

    protected static ?int $navigationSort = 9;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::End;

    public static function canAccess(): bool
    {
        return ClProfilePage::$open;
    }

    protected function content(): array
    {
        return $this->withHeader([Text::make('own')]);
    }
}

class ClPlainPage extends Page
{
    protected static ?string $navigationLabel = 'Plain';

    protected function content(): array
    {
        return [Text::make('plain')];
    }
}

/** Declares nothing but the cluster, so only the cluster makes it a member. */
class ClBarePage extends Page
{
    protected static ?string $cluster = ClSettingsCluster::class;

    protected function content(): array
    {
        return [Text::make('bare')];
    }
}

class ClGadgetList extends ListRecords {}

class ClGadgetCreate extends CreateRecord {}

class ClGadgetEdit extends EditRecord {}

class ClGadgetResource extends Resource
{
    protected static ?string $model = ClGadget::class;

    protected static ?string $slug = 'cl-gadgets';

    protected static ?string $cluster = ClSettingsCluster::class;

    protected static ?string $navigationLabel = 'Gadgets';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    protected static ?string $storeRequest = ClRequest::class;

    protected static ?string $updateRequest = ClRequest::class;

    public static bool $recordNavigation = false;

    public static function table(Table $table): Table
    {
        return $table->query(ClGadget::query())->columns([TextColumn::make('name')]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return static::$recordNavigation ? $page->generateNavigationItems([ClGadgetEdit::class]) : [];
    }

    public static function getPages(): array
    {
        return ['index' => ClGadgetList::class, 'create' => ClGadgetCreate::class, 'edit' => ClGadgetEdit::class];
    }
}

/** Declares the cluster through a getter, as a nested child that opts in. */
class ClPartResource extends ClGadgetResource
{
    protected static ?string $model = ClPart::class;

    public static bool $clustered = true;

    public static function table(Table $table): Table
    {
        return $table->query(ClPart::query())->columns([TextColumn::make('name')]);
    }

    protected static ?string $slug = 'cl-parts';

    protected static ?string $parentResource = ClGadgetResource::class;

    public static function getCluster(): ?string
    {
        return static::$clustered ? ClSettingsCluster::class : null;
    }
}

class ClPartsRelationManager extends RelationManager
{
    protected static ?bool $isLazyLoaded = false;

    protected static string $relationship = 'clParts';

    protected static ?string $storeRequest = ClRequest::class;

    protected static ?string $updateRequest = ClRequest::class;

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('name')])->recordActions([static::editAction(ClGadgetResource::class, $owner)]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }
}

class ClOutsideResource extends ClGadgetResource
{
    protected static ?string $slug = 'cl-outside';

    protected static ?string $cluster = null;
}

class ClCustomPrefixResource extends ClGadgetResource
{
    protected static ?string $slug = 'cl-custom';
}

/** @return list<array<string, mixed>> */
function clGroups(): array
{
    return OrielNavigation::share()['orielNavigation']()['groups'];
}

/** @return list<string> */
function clUrls(): array
{
    return array_merge(...array_map(static fn (array $group): array => array_column($group['items'], 'url'), clGroups()));
}

/** @return array<string, mixed>|null */
function clClusterItem(): ?array
{
    foreach (clGroups() as $group) {
        foreach ($group['items'] as $item) {
            if ($item['label'] === 'Settings') {
                return $item;
            }
        }
    }

    return null;
}

function clVisiting(string $url): void
{
    app()->instance('request', Request::create($url));
}

/** @return array<string, mixed> */
function clSubNavigation(mixed $test, string $url): array
{
    $page = $test->get($url, ['X-Inertia' => 'true'])->assertOk()->json('props.envelope.schema');

    return firstChildNodeOfType($page, 'sub-navigation') ?? [];
}

/** @return list<array{label: string, url?: string}> */
function clTrail(mixed $test, string $url): array
{
    return $test->get($url, ['X-Inertia' => 'true'])->assertOk()->json('props.orielBreadcrumbs');
}

beforeEach(function (): void {
    config()->set('oriel.search.resources', []);
    config()->set('oriel.search.path', __DIR__.'/Fixtures/NoResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\NoResources');
    config()->set('oriel.navigation.pages', []);
    Oriel::flush();
    SearchRegistry::flush();

    Schema::create('cl_gadgets', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('cl_parts', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('gadget_id');
        $table->string('name');
    });
    ClGadget::query()->create(['id' => 1, 'name' => 'Sprocket']);

    ClPolicy::$deny = false;
    ClProfilePage::$open = true;
    ClPasswordPage::$open = true;
    ClGadgetResource::$recordNavigation = false;
    ClPartResource::$clustered = true;
    ClSettingsCluster::$placed = null;
    ClSettingsCluster::$subNavigation = true;
    Gate::policy(ClGadget::class, ClPolicy::class);

    Page::route('cl-settings/profile', ClProfilePage::class);
    Page::route('cl-settings/password', ClPasswordPage::class);
    Page::route('cl-settings/own-position', ClOwnPositionPage::class);
    Page::route('cl-plain', ClPlainPage::class);
    ClGadgetResource::routes();
    ClOutsideResource::routes();
    ClCustomPrefixResource::routes('custom/place');
    Route::getRoutes()->refreshNameLookups();
    OrielNavigation::flush();
    Oriel::resources([ClGadgetResource::class, ClOutsideResource::class]);
    Oriel::pages([ClProfilePage::class, ClPasswordPage::class, ClOwnPositionPage::class]);
    clVisiting('/elsewhere');
});

afterEach(function (): void {
    Schema::dropIfExists('cl_parts');
    Schema::dropIfExists('cl_gadgets');
    Oriel::flush();
    SearchRegistry::flush();
    OrielNavigation::flush();
    OrielView::flushRenderHooks();
});

it('takes the members out of the list and draws the cluster as one item at its first member', function (): void {
    expect(clUrls())->not->toContain('/cl-settings/profile', '/cl-settings/password', '/cl-settings/cl-gadgets')
        ->and(clUrls())->toContain('/cl-outside')
        ->and(clClusterItem())->toBe(['label' => 'Settings', 'url' => '/cl-settings/cl-gadgets', 'icon' => 'settings', 'active' => false]);

    $group = collect(clGroups())->firstWhere('label', 'Admin');

    expect(array_column($group['items'], 'label'))->toBe(['Settings']);
});

it('marks the cluster active on every member and every page of a member, and on nothing else', function (string $url, bool $active): void {
    clVisiting($url);

    expect(clClusterItem()['active'])->toBe($active);
})->with([
    'a plain member' => ['/cl-settings/profile', true],
    'the other plain member' => ['/cl-settings/password', true],
    'a resource list' => ['/cl-settings/cl-gadgets', true],
    'a resource edit page' => ['/cl-settings/cl-gadgets/1/edit', true],
    'a path that only starts the same' => ['/cl-settings/profiles', false],
    'elsewhere' => ['/cl-outside', false],
]);

it('leaves the cluster out when no member is accessible', function (): void {
    ClPolicy::$deny = true;
    ClProfilePage::$open = false;
    ClPasswordPage::$open = false;

    expect(clClusterItem())->toBeNull()
        ->and(ClSettingsCluster::shouldRegisterNavigation())->toBeFalse()
        ->and(ClSettingsCluster::getNavigationUrl())->toBeNull();
});

it('makes a page a member by the cluster alone, with no other navigation static', function (): void {
    Page::route('cl-settings/bare', ClBarePage::class);
    Route::getRoutes()->refreshNameLookups();
    OrielNavigation::flush();
    clVisiting('/cl-settings/bare');

    expect(collect(clGroups())->pluck('items')->flatten(1)->pluck('label')->all())->not->toContain('Cl Bare')
        ->and(clClusterItem()['url'])->toBe('/cl-settings/bare')
        ->and(clClusterItem()['active'])->toBeTrue()
        ->and(array_column(clSubNavigation($this, '/cl-settings/profile')['props']['items'], 'url'))->toContain('/cl-settings/bare');
});

it('points the cluster at the first member the reader may open', function (): void {
    ClPolicy::$deny = true;

    expect(clClusterItem()['url'])->toBe('/cl-settings/profile');
});

it('keeps the cluster in the list while one member is accessible, and out of the sub navigation when it is not', function (): void {
    ClProfilePage::$open = false;
    ClPolicy::$deny = true;

    $nav = array_column(clSubNavigation($this, '/cl-settings/password')['props']['items'], 'label');

    expect($nav)->toBe(['Password']);
});

it('draws the cluster as the sub navigation of a member page: ungrouped first, then groups, sorted', function (): void {
    $node = clSubNavigation($this, '/cl-settings/profile');

    expect($node['props']['items'])->toBe([
        ['label' => 'Gadgets', 'url' => '/cl-settings/cl-gadgets'],
        ['label' => 'Profile', 'url' => '/cl-settings/profile', 'icon' => 'user', 'active' => true],
        ['label' => 'Own position', 'url' => '/cl-settings/own-position'],
        ['label' => 'Password', 'url' => '/cl-settings/password', 'group' => 'Security'],
    ])->and($node['props'])->not->toHaveKey('position');
});

it('draws it on a member resource list but not on its create page, and the record pages keep their own', function (): void {
    expect(array_column(clSubNavigation($this, '/cl-settings/cl-gadgets')['props']['items'], 'label'))->toContain('Gadgets', 'Profile')
        ->and(clSubNavigation($this, '/cl-settings/cl-gadgets/create'))->toBe([])
        ->and(clSubNavigation($this, '/cl-settings/cl-gadgets/1/edit'))->toBe([]);

    ClGadgetResource::$recordNavigation = true;

    expect(array_column(clSubNavigation($this, '/cl-settings/cl-gadgets/1/edit')['props']['items'], 'label'))->toBe(['Edit']);
});

it('places it by the page, else the cluster, else the start', function (): void {
    expect(clSubNavigation($this, '/cl-settings/profile')['props'])->not->toHaveKey('position');

    ClSettingsCluster::$placed = SubNavigationPosition::Top;

    expect(clSubNavigation($this, '/cl-settings/profile')['props']['position'])->toBe('top')
        ->and(clSubNavigation($this, '/cl-settings/own-position')['props']['position'])->toBe('end')
        ->and(clSubNavigation($this, '/cl-settings/cl-gadgets')['props']['position'])->toBe('top');
});

it('draws no sub navigation when the cluster opts out of it', function (): void {
    ClSettingsCluster::$subNavigation = false;

    expect(clSubNavigation($this, '/cl-settings/profile'))->toBe([])
        ->and(clClusterItem())->not->toBeNull();
});

it('fills the hook slots around the cluster sub navigation, and a scoped hook still matches inside the cluster', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.start.before'), fn (): Text => Text::make('before'), ClProfilePage::class);
    OrielView::registerRenderHook(PanelsRenderHook::from('page.sub-navigation.mobile-menu.after'), fn (): Text => Text::make('mobile'), ClGadgetResource::class);

    expect(array_keys(clSubNavigation($this, '/cl-settings/profile')['slots'] ?? []))->toBe(['before'])
        ->and(array_keys(clSubNavigation($this, '/cl-settings/cl-gadgets')['slots'] ?? []))->toBe(['mobile-after']);
});

it('prepends the cluster crumb once, under the page crumb or the resource trail', function (): void {
    $cluster = ['label' => 'Settings', 'url' => '/cl-settings/cl-gadgets'];

    expect(clTrail($this, '/cl-settings/profile'))->toBe([$cluster])
        ->and(clTrail($this, '/cl-settings/password'))->toBe([['label' => 'Settings']])
        ->and(clTrail($this, '/cl-settings/cl-gadgets'))->toBe([$cluster, ['label' => 'Cl Gadgets', 'url' => '/cl-settings/cl-gadgets'], ['label' => 'List']])
        ->and(array_column(clTrail($this, '/cl-settings/cl-gadgets/1/edit'), 'label'))->toBe(['Settings', 'Cl Gadgets', 'Sprocket', 'Edit']);
});

it('puts the cluster crumb ahead of the parent chain of a nested resource', function (): void {
    ClPartResource::routes();
    Route::getRoutes()->refreshNameLookups();

    $with = clTrail($this, '/cl-settings/cl-gadgets/1/cl-parts');
    ClPartResource::$clustered = false;
    $without = clTrail($this, '/cl-settings/cl-gadgets/1/cl-parts');

    expect($with)->toBe([['label' => 'Settings', 'url' => '/cl-settings/cl-gadgets'], ...$without]);
});

it('names the cluster by its class, with the label, slug and crumb v5 derives', function (): void {
    expect(ClDefaultCluster::getSlug())->toBe('cl-default')
        ->and(ClDefaultCluster::getNavigationLabel())->toBe('Cl Default')
        ->and(ClDefaultCluster::getClusterBreadcrumb())->toBe('Cl Default')
        ->and(ClSettingsCluster::getSlug())->toBe('cl-settings');
});

it('prefixes a clustered resource with the cluster slug, keeps its route names, and lets an explicit prefix win', function (): void {
    $route = fn (string $name): string => Route::getRoutes()->getByName($name)->uri();

    expect($route('cl-gadgets.index'))->toBe('cl-settings/cl-gadgets')
        ->and($route('cl-gadgets.edit'))->toBe('cl-settings/cl-gadgets/{record}/edit')
        ->and($route('cl-outside.index'))->toBe('cl-outside')
        ->and($route('cl-custom.index'))->toBe('custom/place')
        ->and(ClGadgetResource::getUrl('index'))->toBe('/cl-settings/cl-gadgets');
});

it('sends global search results to the prefixed url', function (): void {
    $results = ClGadgetResource::getGlobalSearchResults('Sprocket');

    expect($results)->toHaveCount(1)
        ->and($results[0]->url)->toBe('/cl-settings/cl-gadgets/1/edit');
});

it('registers a relation manager under the prefixed url and writes through it', function (): void {
    ClPartsRelationManager::routes(ClGadgetResource::class);
    Route::getRoutes()->refreshNameLookups();
    ClPart::insert(['id' => 1, 'gadget_id' => 1, 'name' => 'Cog']);

    $this->put('/cl-settings/cl-gadgets/1/cl-parts/1', ['name' => 'Gear'])->assertRedirect();
    $this->put('/cl-gadgets/1/cl-parts/1', ['name' => 'Lost'])->assertNotFound();

    expect(ClPart::find(1)->name)->toBe('Gear');
});

it('registers a clustered member from a package the way any other is', function (): void {
    Oriel::flush();
    SearchRegistry::flush();
    OrielNavigation::flush();
    Oriel::resources([ClGadgetResource::class]);
    Oriel::pages([ClProfilePage::class]);

    expect(clClusterItem()['url'])->toBe('/cl-settings/cl-gadgets');
});

it('runs a call route on a clustered page', function (): void {
    OrielView::registerRenderHook(PanelsRenderHook::PageStart, fn (): Action => Action::make('Ping')->key('ping')->action(function (): void {
        ClLog::$ran[] = 'ping';
    }), ClProfilePage::class);

    $this->callAction('/cl-settings/profile', 'ping')->assertRedirect();

    expect(ClLog::$ran)->toBe(['ping']);
});

it('sends the navigation prop byte for byte as before when no member names a cluster', function (): void {
    $withCluster = json_encode(clGroups());

    Oriel::flush();
    SearchRegistry::flush();
    OrielNavigation::flush();
    Oriel::resources([ClOutsideResource::class]);
    config()->set('oriel.navigation.pages', [ClPlainPage::class]);

    expect(clUrls())->toBe(['/cl-plain', '/cl-outside'])
        ->and(json_encode(clGroups()))->toBe('[{"items":[{"label":"Plain","url":"\/cl-plain"},{"label":"Gadgets","url":"\/cl-outside"}]}]')
        ->and($withCluster)->not->toBe(json_encode(clGroups()));
});
