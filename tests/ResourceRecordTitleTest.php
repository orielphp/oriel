<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Search\OrielSearch;
use Oriel\Oriel\Search\SearchRegistry;

/**
 * v5's `$recordTitleAttribute`, `getRecordTitleAttribute()`, `hasRecordTitle()` and
 * `getRecordTitle()` on a Resource, and the three places Oriel names a record through it.
 */
class RtItem extends Model
{
    protected $table = 'rt_items';

    protected $guarded = [];

    public $timestamps = false;
}

class RtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['nullable']];
    }
}

abstract class RtBaseResource extends Resource
{
    protected static ?string $model = RtItem::class;

    protected static ?string $storeRequest = RtRequest::class;

    protected static ?string $updateRequest = RtRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RtItem::query())->columns([TextColumn::make('name')]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'create' => CreateRecord::class, 'view' => ViewRecord::class, 'edit' => EditRecord::class];
    }
}

class RtPlainResource extends RtBaseResource
{
    protected static ?string $slug = 'rt-plain';
}

class RtTitledResource extends RtBaseResource
{
    protected static ?string $slug = 'rt-titled';

    protected static ?string $recordTitleAttribute = 'name';
}

class RtOverriddenResource extends RtTitledResource
{
    protected static ?string $slug = 'rt-overridden';

    public static function getRecordTitle(?Model $record): string
    {
        return $record === null ? 'nobody' : strtoupper((string) $record->getAttribute('name')).' (#'.$record->getKey().')';
    }
}

class RtSearchOverrideResource extends RtTitledResource
{
    protected static ?string $slug = 'rt-search-override';

    public static function getGlobalSearchResultTitle(Model $record): string
    {
        return 'Result: '.$record->getAttribute('name');
    }
}

class RtAcronymResource extends RtBaseResource
{
    protected static ?string $slug = 'rt-acronym';

    protected static ?string $pluralModelLabel = 'API keys';
}

class RtSilentResource extends RtTitledResource
{
    protected static ?string $slug = 'rt-silent';

    protected static bool $isGloballySearchable = false;
}

beforeEach(function () {
    Schema::create('rt_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->nullable();
    });

    foreach ([RtPlainResource::class, RtTitledResource::class, RtOverriddenResource::class, RtSearchOverrideResource::class, RtSilentResource::class, RtAcronymResource::class] as $resource) {
        $resource::routes();
    }

    OrielSearch::routes();
    Route::getRoutes()->refreshNameLookups();

    config()->set('oriel.search.resources', [RtPlainResource::class, RtTitledResource::class, RtOverriddenResource::class, RtSearchOverrideResource::class, RtSilentResource::class]);
    SearchRegistry::flush();
});

afterEach(function () {
    SearchRegistry::flush();
    Schema::dropIfExists('rt_items');
});

function rtPage(string $url): array
{
    $response = test()->get($url, ['X-Inertia' => 'true']);
    $response->assertOk();

    return $response->json('props');
}

it('has no record title until a resource declares an attribute', function () {
    expect(RtPlainResource::getRecordTitleAttribute())->toBeNull()
        ->and(RtPlainResource::hasRecordTitle())->toBeFalse()
        ->and(RtTitledResource::getRecordTitleAttribute())->toBe('name')
        ->and(RtTitledResource::hasRecordTitle())->toBeTrue();
});

it('reads the title from the attribute and falls back to the model label where there is nothing to read', function () {
    $named = RtItem::create(['name' => 'Ada']);
    $unnamed = RtItem::create(['name' => null]);
    $blank = RtItem::create(['name' => '']);

    expect(RtTitledResource::getRecordTitle($named))->toBe('Ada')
        ->and(RtTitledResource::getRecordTitle($unnamed))->toBe('rt item')
        ->and(RtTitledResource::getRecordTitle($blank))->toBe('rt item')
        ->and(RtTitledResource::getRecordTitle(null))->toBe('rt item')
        ->and(RtPlainResource::getRecordTitle($named))->toBe('rt item');
});

it('names the record on the edit and view pages, the browser title and the heading together', function () {
    $item = RtItem::create(['name' => 'Ada']);

    $edit = rtPage("/rt-titled/{$item->id}/edit");
    $view = rtPage("/rt-titled/{$item->id}");

    expect($edit['title'])->toBe('Edit Ada')
        ->and($edit['envelope']['schema']['children'][0]['props']['content'])->toBe('Edit Ada')
        ->and($view['title'])->toBe('View Ada')
        ->and($view['envelope']['schema']['children'][0]['children'][0]['props']['content'])->toBe('View Ada');
});

it('heads the create page and the untitled resource with the title case model label, as v5 does', function () {
    $item = RtItem::create(['name' => 'Ada']);

    expect(rtPage('/rt-titled/create')['title'])->toBe('Create Rt Item')
        ->and(rtPage("/rt-plain/{$item->id}/edit")['title'])->toBe('Edit Rt Item')
        ->and(rtPage("/rt-plain/{$item->id}")['title'])->toBe('View Rt Item');
});

it('heads the list page with the title case plural label, keeping an acronym, as v5 does', function () {
    $page = rtPage('/rt-acronym');

    expect($page['title'])->toBe('API Keys')
        ->and(rtPage('/rt-plain')['title'])->toBe('Rt Items');

    RtAcronymResource::titleCaseModelLabel(false);

    try {
        expect(rtPage('/rt-acronym')['title'])->toBe('API keys');
    } finally {
        RtAcronymResource::titleCaseModelLabel();
    }
});

it('keeps the lower case model label where a resource opts out of title case', function () {
    $item = RtItem::create(['name' => 'Ada']);
    RtPlainResource::titleCaseModelLabel(false);

    try {
        expect(rtPage('/rt-plain/create')['title'])->toBe('Create rt item')
            ->and(rtPage("/rt-plain/{$item->id}/edit")['title'])->toBe('Edit rt item');
    } finally {
        RtPlainResource::titleCaseModelLabel();
    }
});

it('labels a global search group with the title case plural model label', function () {
    RtItem::create(['name' => 'Ada']);

    $labels = collect($this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Ada']))->json('groups'))->pluck('label')->all();

    expect($labels)->toContain('Rt Items')->not->toContain('rt items');
});

it('lets one override of getRecordTitle() reach the pages and the search result alike', function () {
    $item = RtItem::create(['name' => 'Ada']);

    $results = $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'Ada']))->json('groups');
    $titles = collect($results)->pluck('results')->flatten(1)->pluck('title')->all();

    expect(rtPage("/rt-overridden/{$item->id}/edit")['title'])->toBe("Edit ADA (#{$item->id})")
        ->and(rtPage("/rt-overridden/{$item->id}")['title'])->toBe("View ADA (#{$item->id})")
        ->and(RtOverriddenResource::getGlobalSearchResultTitle($item))->toBe("ADA (#{$item->id})")
        ->and($titles)->toContain("ADA (#{$item->id})")->toContain('Ada')->toContain('Result: Ada');
});

it('derives the searchable attributes and the result title from the record title', function () {
    $item = RtItem::create(['name' => 'Ada']);

    expect(RtTitledResource::getGloballySearchableAttributes())->toBe(['name'])
        ->and(RtTitledResource::canGloballySearch())->toBeTrue()
        ->and(RtTitledResource::getGlobalSearchResultTitle($item))->toBe('Ada')
        ->and(array_column(RtTitledResource::getGlobalSearchResults('Ada'), 'title'))->toBe(['Ada'])
        ->and(RtPlainResource::getGloballySearchableAttributes())->toBe([])
        ->and(RtPlainResource::canGloballySearch())->toBeFalse();
});

it('keeps the off switch and the result title override above the record title', function () {
    $item = RtItem::create(['name' => 'Ada']);

    expect(RtSilentResource::canGloballySearch())->toBeFalse()
        ->and(RtSearchOverrideResource::getGlobalSearchResultTitle($item))->toBe('Result: Ada');
});
