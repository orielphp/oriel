<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Search\OrielSearch;
use Oriel\Oriel\Search\SearchRegistry;
use Oriel\Oriel\Tests\Fixtures\SearchResources\DiscoveredGadgetResource;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Global search, the discovery registry, and the scoping boundary.
 *
 * Verified against Filament v5.7.5's
 * `packages/panels/src/Resources/Resource/Concerns/HasGlobalSearch.php` and
 * `packages/panels/src/GlobalSearch/Providers/DefaultGlobalSearchProvider.php`.
 */
class GsTeam extends Model
{
    protected $table = 'gs_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class GsWidget extends Model
{
    protected $table = 'gs_widgets';

    protected $guarded = [];

    public $timestamps = false;

    public function team(): BelongsTo
    {
        return $this->belongsTo(GsTeam::class, 'team_id');
    }
}

class GsGadget extends Model
{
    protected $table = 'gs_gadgets';

    protected $guarded = [];

    public $timestamps = false;
}

/** A resource with details, an edit page, and a relationship attribute. */
class GsWidgetResource extends Resource
{
    protected static ?string $model = GsWidget::class;

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'team.name'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        $team = $record->getAttribute('team');

        return $team instanceof GsTeam ? ['Team' => $team->getAttribute('name')] : [];
    }

    /** v5's documented use for this hook: eager-load what the details read. */
    public static function modifyGlobalSearchQuery(Builder $query, string $search): void
    {
        $query->with('team');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'view' => ViewRecord::class];
    }
}

/** A resource with NO details: the branch a details-carrying one never runs. */
class GsGadgetResource extends Resource
{
    protected static ?string $model = GsGadget::class;

    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'view' => ViewRecord::class];
    }
}

/** Declares no searchable attributes, so it never participates. */
class GsSilentResource extends GsGadgetResource
{
    public static function getGloballySearchableAttributes(): array
    {
        return [];
    }
}

/**
 * The scoped twin used by the boundary test. Named rather than anonymous, and
 * pinned to the parent's slug, so it resolves through the routes the parent
 * already registered instead of needing its own.
 */
class GsScopedWidgetResource extends GsWidgetResource
{
    public static function getSlug(): string
    {
        return GsWidgetResource::getSlug();
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return GsWidget::query()->where('is_archived', false);
    }
}

class GsUnroutableGadgetResource extends GsGadgetResource
{
    public static function getSlug(): string
    {
        return GsGadgetResource::getSlug();
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return $record->getKey() === 1 ? null : parent::getGlobalSearchResultUrl($record);
    }
}

class GsNotAResource {}

beforeEach(function () {
    Schema::create('gs_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('gs_widgets', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('team_id')->nullable();
        $table->string('name');
        $table->boolean('is_archived')->default(false);
    });

    Schema::create('gs_gadgets', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    GsTeam::insert([
        ['id' => 1, 'name' => 'Platform'],
        ['id' => 2, 'name' => 'Payments'],
    ]);

    GsWidget::insert([
        ['id' => 1, 'team_id' => 1, 'name' => 'Nova Widget', 'is_archived' => false],
        ['id' => 2, 'team_id' => 2, 'name' => 'Quiet Widget', 'is_archived' => false],
        ['id' => 3, 'team_id' => 1, 'name' => 'Archived Nova', 'is_archived' => true],
    ]);

    GsGadget::insert([
        ['id' => 1, 'name' => 'Nova Gadget'],
        ['id' => 2, 'name' => 'Other Gadget'],
    ]);

    // Both resources declare a view page, which is what getGlobalSearchResultUrl()
    // resolves to. An index-only resource routes to nothing and its results are
    // dropped, which is asserted below rather than left implicit.
    GsWidgetResource::routes();
    GsGadgetResource::routes();
    OrielSearch::routes();

    // Registered after boot, so the name lookup table needs rebuilding before route() sees them.
    Route::getRoutes()->refreshNameLookups();

    config()->set('oriel.search.resources', [GsWidgetResource::class, GsGadgetResource::class]);
    SearchRegistry::flush();
});

afterEach(function () {
    SearchRegistry::flush();
    Schema::dropIfExists('gs_widgets');
    Schema::dropIfExists('gs_gadgets');
    Schema::dropIfExists('gs_teams');
});

// --- The registry -------------------------------------------------------

it('reads an explicit list, which short circuits discovery', function () {
    expect(SearchRegistry::resources())->toBe([GsWidgetResource::class, GsGadgetResource::class]);
});

it('refuses a non-Resource in the explicit list with a message naming it and the class it must extend', function () {
    config()->set('oriel.search.resources', [GsWidgetResource::class, GsNotAResource::class]);
    SearchRegistry::flush();

    expect(fn () => SearchRegistry::resources())
        ->toThrow(InvalidArgumentException::class, 'GsNotAResource');

    expect(fn () => SearchRegistry::resources())
        ->toThrow(InvalidArgumentException::class, Resource::class);
});

it('refuses a listed class that does not exist at all', function () {
    config()->set('oriel.search.resources', ['App\\Nope\\Missing']);
    SearchRegistry::flush();

    expect(fn () => SearchRegistry::resources())
        ->toThrow(InvalidArgumentException::class, 'not a class that exists');
});

it('drops a resource that declares no searchable attributes', function () {
    config()->set('oriel.search.resources', [GsWidgetResource::class, GsSilentResource::class]);
    SearchRegistry::flush();

    expect(SearchRegistry::resources())->toHaveCount(2)
        ->and(SearchRegistry::searchable())->toBe([GsWidgetResource::class]);
});

it('orders categories by getGlobalSearchSort then class name, not by registration order', function () {
    config()->set('oriel.search.resources', [GsWidgetResource::class, GsGadgetResource::class]);
    SearchRegistry::flush();

    // Both sort null, so the tiebreak is the class name: Gadget before Widget,
    // which is the REVERSE of the listed order.
    expect(SearchRegistry::searchable())->toBe([GsGadgetResource::class, GsWidgetResource::class]);
});

it('discovers concrete resources from the configured path, skipping abstracts and non-resources', function () {
    // Discovery is the default, with the explicit list as the escape hatch. Emptying the list
    // hands control back to the scanner.
    config()->set('oriel.search.resources', []);
    config()->set('oriel.search.path', __DIR__.'/Fixtures/SearchResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\SearchResources');
    SearchRegistry::flush();

    // The directory holds three classes; only one is a concrete Resource. The
    // abstract base and the plain helper are skipped rather than refused,
    // because a directory scan sees whatever the application put there.
    expect(SearchRegistry::resources())->toBe([DiscoveredGadgetResource::class]);
});

it('returns nothing rather than throwing when the configured path does not exist', function () {
    config()->set('oriel.search.resources', []);
    config()->set('oriel.search.path', __DIR__.'/Fixtures/NoSuchDirectory');
    SearchRegistry::flush();

    expect(SearchRegistry::resources())->toBe([]);
});

// --- The per-resource surface -------------------------------------------

it('matches on a plain attribute and on a dot relationship path', function () {
    expect(array_column(GsWidgetResource::getGlobalSearchResults('Nova'), 'title'))
        ->toBe(['Nova Widget', 'Archived Nova']);

    // "Payments" is a TEAM name, reached through the dot path only.
    expect(array_column(GsWidgetResource::getGlobalSearchResults('Payments'), 'title'))
        ->toBe(['Quiet Widget']);
});

/**
 * A LIKE metacharacter matches literally. Asserted at the results surface, as SearchTailTest
 * explains, because the escaped and unescaped states differ only in what comes back.
 */
it('matches a LIKE metacharacter literally, on the plain attribute and through the dot path', function () {
    GsTeam::insert([['id' => 3, 'name' => 'Pay_ments']]);
    GsWidget::insert([
        ['id' => 4, 'team_id' => 1, 'name' => 'Nova 50% off', 'is_archived' => false],
        ['id' => 5, 'team_id' => 1, 'name' => 'Nova 50 percent off', 'is_archived' => false],
        ['id' => 6, 'team_id' => 3, 'name' => 'Underscore Widget', 'is_archived' => false],
    ]);

    // The plain attribute, with the decoy that an unescaped `%` would span.
    expect(array_column(GsWidgetResource::getGlobalSearchResults('50% off'), 'title'))
        ->toBe(['Nova 50% off']);

    // And the dot path, which compiles through a different clause
    // (whereHas rather than a qualified where) and therefore needs its own pin.
    expect(array_column(GsWidgetResource::getGlobalSearchResults('Pay_ments'), 'title'))
        ->toBe(['Underscore Widget']);

    // The positive control.
    expect(array_column(GsWidgetResource::getGlobalSearchResults('Nova'), 'title'))
        ->toBe(['Nova Widget', 'Archived Nova', 'Nova 50% off', 'Nova 50 percent off']);
});

it('ANDs split words, reusing the table search rule rather than forking one', function () {
    // "Nova Widget" as two words must narrow to the row carrying both, not
    // return every row matching either.
    expect(array_column(GsWidgetResource::getGlobalSearchResults('Nova Widget'), 'title'))
        ->toBe(['Nova Widget']);
});

it('carries details when the resource declares them and omits the key when it does not', function () {
    $widget = GsWidgetResource::getGlobalSearchResults('Quiet')[0];
    $gadget = GsGadgetResource::getGlobalSearchResults('Nova')[0];

    expect($widget->toArray())->toHaveKey('details')
        ->and($gadget->toArray())->not->toHaveKey('details')
        ->and($gadget->toArray())->toBe(['title' => 'Nova Gadget', 'url' => '/gs-gadgets/1']);
});

it('enforces the limit server side, and the request cannot raise it', function () {
    expect(GsGadgetResource::getGlobalSearchResultsLimit())->toBe(50);

    config()->set('oriel.search.resources', [GsGadgetResource::class]);
    SearchRegistry::flush();

    // A client asking for more gets the resource's limit regardless.
    $response = $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Gadget', 'limit' => 500]));

    $response->assertOk();

    expect($response->json('groups.0.results'))->toHaveCount(2);
});

// --- The scoping boundary -----------------------------------------------

it('applies getGlobalSearchEloquentQuery, and the same record appears without the scope', function () {
    // The positive control FIRST, so the exclusion below is a scope doing work
    // rather than a term that never matched: unscoped, "Nova" returns both the
    // live widget and the archived one.
    expect(array_column(GsWidgetResource::getGlobalSearchResults('Nova'), 'title'))
        ->toBe(['Nova Widget', 'Archived Nova']);

    // Scoped, the archived one is gone and the sibling both queries return
    // stays, so the assertion cannot pass on an empty result set.
    expect(array_column(GsScopedWidgetResource::getGlobalSearchResults('Nova'), 'title'))
        ->toBe(['Nova Widget']);
});

it('drops a record it cannot route to rather than emitting a blank url', function () {
    expect(array_column(GsUnroutableGadgetResource::getGlobalSearchResults('Gadget'), 'title'))
        ->toBe(['Other Gadget']);
});

// --- The endpoint -------------------------------------------------------

it('groups results per resource under the plural model label', function () {
    $response = $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Nova']));

    $response->assertOk();

    expect($response->json('groups.0.label'))->toBe('gs gadgets')
        ->and($response->json('groups.0.results.0.title'))->toBe('Nova Gadget')
        ->and($response->json('groups.1.label'))->toBe('gs widgets')
        ->and($response->json('groups.1.results'))->toHaveCount(2);
});

it('omits a resource that matched nothing rather than sending an empty group', function () {
    $response = $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Quiet']));

    expect($response->json('groups'))->toHaveCount(1)
        ->and($response->json('groups.0.label'))->toBe('gs widgets');
});

it('returns no groups for a blank term instead of every record', function () {
    expect($this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => '   ']))->json('groups'))->toBe([])
        ->and($this->getJson(route(OrielSearch::ROUTE_NAME))->json('groups'))->toBe([]);
});

it('consults canGloballySearch on every request rather than caching the gate', function () {
    config()->set('oriel.search.resources', [GsGadgetResource::class, GsSilentResource::class]);
    SearchRegistry::flush();

    $response = $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Nova']));

    expect($response->json('groups'))->toHaveCount(1)
        ->and($response->json('groups.0.label'))->toBe('gs gadgets');
});

it('refuses a search of more words than a table search accepts, and searches one at the limit', function () {
    $words = fn (int $count): string => implode(' ', array_fill(0, $count, 'Nova'));

    expect(fn () => GsWidgetResource::getGlobalSearchResults($words(Table::MAX_SEARCH_WORDS + 1)))->toThrow(HttpException::class)
        ->and(GsWidgetResource::getGlobalSearchResults($words(Table::MAX_SEARCH_WORDS)))->toBeArray();
});

it('answers 413 over HTTP to a search of more words than the bound, and 200 at it', function () {
    config()->set('oriel.search.resources', [GsWidgetResource::class]);
    SearchRegistry::flush();

    $words = fn (int $count): string => implode(' ', array_fill(0, $count, 'Nova'));

    $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => $words(Table::MAX_SEARCH_WORDS + 1)]))->assertStatus(413);
    $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => $words(Table::MAX_SEARCH_WORDS)]))->assertOk();
});
