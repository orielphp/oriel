<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\FontWeight;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\IconSize;
use Oriel\Oriel\Schema\Enums\Size;
use Oriel\Oriel\Search\GlobalSearchResultAction;
use Oriel\Oriel\Search\OrielSearch;
use Oriel\Oriel\Search\SearchRegistry;

/**
 * ADR-0078: actions on a global search result.
 *
 * The descriptor is verified against Filament v5.8.1's own surface: the static
 * that produces them (`packages/panels/src/Resources/Resource/Concerns/
 * HasGlobalSearch.php:67-70`) and the link view every returned Action is forced
 * into (`packages/support/resources/views/components/link.blade.php`, 22 props).
 */
class GsaThing extends Model
{
    protected $table = 'gsa_things';

    protected $guarded = [];

    public $timestamps = false;
}

class GsaPlainResource extends Resource
{
    protected static ?string $model = GsaThing::class;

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

/** Two actions, one navigating and one mutating, both keyed on the record. */
class GsaActionResource extends GsaPlainResource
{
    public static function getSlug(): string
    {
        return GsaPlainResource::getSlug();
    }

    public static function getGlobalSearchResultActions(Model $record): array
    {
        return [
            GlobalSearchResultAction::make('Edit')
                ->url('/things/'.$record->getKey().'/edit')
                ->icon('pencil'),
            GlobalSearchResultAction::make('Archive')
                ->action('/things/'.$record->getKey().'/archive')
                ->icon('archive')
                ->color('danger'),
        ];
    }
}

beforeEach(function () {
    Schema::create('gsa_things', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    GsaThing::insert([
        ['id' => 1, 'name' => 'Nova Thing'],
        ['id' => 2, 'name' => 'Nova Second'],
    ]);

    GsaPlainResource::routes();
    OrielSearch::routes();
    Route::getRoutes()->refreshNameLookups();

    SearchRegistry::flush();
});

afterEach(function () {
    SearchRegistry::flush();
    Schema::dropIfExists('gsa_things');
});

// --- The endpoint's payload ---------------------------------------------

it('omits the actions key entirely for a resource that declares none', function () {
    config()->set('oriel.search.resources', [GsaPlainResource::class]);

    $payload = $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Nova']))->json();

    expect($payload['groups'][0]['results'][0])->not->toHaveKey('actions');
});

it('serializes the declared actions per result, keyed on that result\'s own record', function () {
    config()->set('oriel.search.resources', [GsaActionResource::class]);

    $results = $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Nova']))->json('groups.0.results');

    expect($results)->toHaveCount(2);

    // The record reaches the static, so two results carry two DIFFERENT urls.
    // A resource-level action list would pass a same-url assertion.
    expect($results[0]['actions'][0]['url'])->toBe('/things/1/edit');
    expect($results[1]['actions'][0]['url'])->toBe('/things/2/edit');

    expect($results[0]['actions'][1])->toBe([
        'label' => 'Archive',
        'action' => '/things/1/archive',
        'icon' => 'archive',
        'color' => 'danger',
    ]);
});

// --- The descriptor -----------------------------------------------------

it('accepts v5\'s fifth size step on all three action props, by case and by string', function () {
    // The step ADR-0078 could not express: `TextSize` has four cases and v5
    // types these three props on the FIVE-case `Size`. Both authoring forms are
    // asserted because the setters accept either (the tenth election, verdict 1).
    expect(GlobalSearchResultAction::make('Edit')->url('/x')
        ->size(Size::ExtraLarge)->badgeSize(Size::ExtraLarge)->iconSize(IconSize::ExtraLarge)
        ->toArray())
        ->toBe(['label' => 'Edit', 'url' => '/x', 'iconSize' => 'xl', 'badgeSize' => 'xl', 'size' => 'xl']);

    expect(GlobalSearchResultAction::make('Edit')->url('/x')
        ->size('xl')->badgeSize('xl')->iconSize('xl')
        ->toArray())
        ->toBe(['label' => 'Edit', 'url' => '/x', 'iconSize' => 'xl', 'badgeSize' => 'xl', 'size' => 'xl']);
});

it('reaches v5\'s SIXTH step on iconSize and refuses it on the two action props', function () {
    // The last narrowing this surface carried, closed 2026-09-16. `2xl` is a
    // real v5 value on the six-case `IconSize` and not on the five-case `Size`,
    // so it is the one value that tells the two vocabularies apart, and it is
    // asserted in BOTH directions rather than only the new one: accepted where
    // v5 accepts it, refused where v5 has no case for it. A test that only
    // proved the acceptance would pass just as happily on a single widened enum,
    // which is the divergence the tenth election refused.
    expect(GlobalSearchResultAction::make('Edit')->url('/x')
        ->iconSize(IconSize::TwoExtraLarge)->toArray()['iconSize'])->toBe('2xl');

    expect(GlobalSearchResultAction::make('Edit')->url('/x')
        ->iconSize('2xl')->toArray()['iconSize'])->toBe('2xl');

    foreach (['size', 'badgeSize'] as $prop) {
        expect(fn (): mixed => GlobalSearchResultAction::make('Edit')->url('/x')->{$prop}('2xl'))
            ->toThrow(ValueError::class);
    }
});

it('refuses a size outside its own vocabulary on each of the three props', function () {
    // The positive control for the assertions above: a value in NO v5 size
    // vocabulary is refused everywhere, so a pass cannot come from a setter that
    // accepts anything.
    foreach (['size', 'badgeSize', 'iconSize'] as $prop) {
        expect(fn (): mixed => GlobalSearchResultAction::make('Edit')->url('/x')->{$prop}('4xl'))
            ->toThrow(ValueError::class);
    }
});

it('leaves the display vocabulary with no action props on it', function () {
    // Verdict 1's actual subject. `TextSize` is v5's DISPLAY enum and is at
    // exact parity with it; the narrowing was that three ACTION props were
    // typed on it. This asserts the correction structurally rather than by
    // reading the file: the reflected types are the new vocabulary.
    $reflection = new ReflectionClass(GlobalSearchResultAction::class);

    foreach (['size', 'badgeSize'] as $prop) {
        expect((string) $reflection->getProperty($prop)->getType())->toBe('?'.Size::class);
    }

    // And `iconSize` is on the THIRD vocabulary since 2026-09-16, which is v5's
    // own factoring rather than drift: v5 types `size` and `badgeSize` on `Size`
    // and `iconSize` on `IconSize`, and this asserts the split rather than
    // merely that each prop has some enum on it.
    expect((string) $reflection->getProperty('iconSize')->getType())->toBe('?'.IconSize::class);
});

it('carries only the label and the destination when nothing else is declared', function () {
    expect(GlobalSearchResultAction::make('Edit')->url('/x')->toArray())
        ->toBe(['label' => 'Edit', 'url' => '/x']);
});

it('emits every ported v5 member under the keys Action already uses', function () {
    $action = GlobalSearchResultAction::make('Edit')
        ->url('/x')
        ->icon('pencil')
        ->iconPosition(IconPosition::After)
        ->iconSize(IconSize::Small)
        ->color('danger')
        ->badge(3)
        ->badgeColor('warning')
        ->badgeSize(Size::ExtraSmall)
        ->size(Size::Large)
        ->weight(FontWeight::SemiBold)
        ->tooltip('Change this record')
        ->disabled()
        ->hiddenLabel()
        ->openUrlInNewTab();

    expect($action->toArray())->toBe([
        'label' => 'Edit',
        'url' => '/x',
        'icon' => 'pencil',
        'iconPosition' => 'after',
        'iconSize' => 'sm',
        'color' => 'danger',
        'badge' => 3,
        'badgeColor' => 'warning',
        'badgeSize' => 'xs',
        'size' => 'lg',
        'weight' => 'semibold',
        'tooltip' => 'Change this record',
        'disabled' => true,
        'hiddenLabel' => true,
        'urlInNewTab' => true,
    ]);
});

it('accepts the enum members as their string values too', function () {
    $action = GlobalSearchResultAction::make('Edit')
        ->url('/x')
        ->iconPosition('before')
        ->size('md')
        ->weight('bold');

    expect($action->toArray())->toBe([
        'label' => 'Edit',
        'url' => '/x',
        'iconPosition' => 'before',
        'size' => 'md',
        'weight' => 'bold',
    ]);
});

it('leaves the three flags out when they are false, rather than serializing false', function () {
    $action = GlobalSearchResultAction::make('Edit')
        ->url('/x')
        ->disabled(false)
        ->hiddenLabel(false)
        ->openUrlInNewTab(false);

    expect($action->toArray())->toBe(['label' => 'Edit', 'url' => '/x']);
});

it('omits method and color at their defaults, so each default lives in one place', function () {
    // Action omits both through propUnless(); matching that is what keeps the
    // renderer's default the ONLY default, rather than a second one that can
    // drift from the server's.
    expect(GlobalSearchResultAction::make('Archive')->action('/x')->method('post')->color('primary')->toArray())
        ->toBe(['label' => 'Archive', 'action' => '/x']);

    expect(GlobalSearchResultAction::make('Archive')->action('/x')->method('put')->color('danger')->toArray())
        ->toBe(['label' => 'Archive', 'action' => '/x', 'method' => 'put', 'color' => 'danger']);
});

it('writes urlInNewTab, which is the key Action writes, not its authoring name', function () {
    $keys = array_keys(GlobalSearchResultAction::make('Edit')->url('/x')->openUrlInNewTab()->toArray());

    expect($keys)->toContain('urlInNewTab')->not->toContain('openUrlInNewTab');
});

// --- The guards ---------------------------------------------------------

it('refuses an action that would both navigate and mutate, whichever order it is declared in', function () {
    expect(fn () => GlobalSearchResultAction::make('Edit')->url('/x')->action('/y'))
        ->toThrow(InvalidArgumentException::class, 'already declares url()');

    expect(fn () => GlobalSearchResultAction::make('Edit')->action('/y')->url('/x'))
        ->toThrow(InvalidArgumentException::class, 'already declares action()');
});

it('refuses an action that declares neither, because clicking it could not do anything', function () {
    expect(fn () => GlobalSearchResultAction::make('Nowhere')->toArray())
        ->toThrow(InvalidArgumentException::class, 'declares neither url() nor action()');
});
