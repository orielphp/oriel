<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * v5's `Resources\Pages\Page::getDefaultActionUrl()` (`Resources/Pages/Page.php:406-438`): an
 * EditAction on any page but the edit page opens the resource's edit page, a ViewAction on any
 * page but the view page its view page, for the record the action holds. A record page's header
 * actions hold the page's record, so a bare preset in them links to the sibling page.
 */
class RpdBrand extends Model
{
    protected $table = 'rpd_brands';

    protected $guarded = [];

    public $timestamps = false;
}

class RpdBrandPolicy
{
    public static bool $view = true;

    public static bool $update = true;

    public function viewAny(mixed $user = null): bool
    {
        return true;
    }

    public function view(mixed $user = null, ?RpdBrand $brand = null): bool
    {
        return self::$view;
    }

    public function update(mixed $user = null, ?RpdBrand $brand = null): bool
    {
        return self::$update;
    }
}

class RpdRequest extends FormRequest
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

class RpdBrandResource extends Resource
{
    protected static ?string $updateRequest = RpdRequest::class;

    protected static ?string $model = RpdBrand::class;

    protected static ?string $slug = 'rpd-brands';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(RpdBrand::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => RpdList::class, 'edit' => RpdEdit::class, 'view' => RpdView::class];
    }
}

class RpdList extends ListRecords
{
    protected static ?string $resource = RpdBrandResource::class;
}

class RpdEdit extends EditRecord
{
    protected static ?string $resource = RpdBrandResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), EditAction::make()->key('edit-here'), ActionGroup::make([ViewAction::make()->key('view-grouped'), EditAction::make()->key('edit-grouped-here')])];
    }
}

class RpdView extends ViewRecord
{
    protected static ?string $resource = RpdBrandResource::class;

    protected function getHeaderActions(): array
    {
        return [EditAction::make(), ViewAction::make()->key('view-here'), ActionGroup::make([EditAction::make()->key('edit-grouped'), ViewAction::make()->key('view-grouped-here')])];
    }
}

beforeEach(function (): void {
    RpdBrandPolicy::$view = true;
    RpdBrandPolicy::$update = true;

    Schema::create('rpd_brands', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    RpdBrand::insert([['id' => 1, 'name' => 'Acme']]);
    Gate::policy(RpdBrand::class, RpdBrandPolicy::class);
    RpdBrandResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('rpd_brands');
});

/** @return array<string, mixed>|null */
function rpdFind(mixed $tree, string $key): ?array
{
    if (is_array($tree) && ($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach (is_array($tree) ? $tree : [] as $value) {
        if (($found = rpdFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed> */
function rpdEnvelope(string $url): array
{
    return test()->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
}

it('links a ViewAction on the edit page to the view page and an EditAction on the view page to the edit page', function (): void {
    expect(rpdFind(rpdEnvelope('/rpd-brands/1/edit'), 'view')['props']['url'] ?? null)->toBe('/rpd-brands/1')
        ->and(rpdFind(rpdEnvelope('/rpd-brands/1'), 'edit')['props']['url'] ?? null)->toBe('/rpd-brands/1/edit');
});

it('links a ViewAction or EditAction inside a header ActionGroup the same way, and leaves one on its own page unlinked', function (): void {
    expect(rpdFind(rpdEnvelope('/rpd-brands/1/edit'), 'view-grouped')['props']['url'] ?? null)->toBe('/rpd-brands/1')
        ->and(rpdFind(rpdEnvelope('/rpd-brands/1/edit'), 'edit-grouped-here')['props'] ?? [])->not->toHaveKey('url')
        ->and(rpdFind(rpdEnvelope('/rpd-brands/1'), 'edit-grouped')['props']['url'] ?? null)->toBe('/rpd-brands/1/edit')
        ->and(rpdFind(rpdEnvelope('/rpd-brands/1'), 'view-grouped-here')['props'] ?? [])->not->toHaveKey('url');
});

it('leaves the same preset on its own page unlinked, as v5 does (the positive control of the page test)', function (): void {
    expect(rpdFind(rpdEnvelope('/rpd-brands/1/edit'), 'edit-here')['props'] ?? [])->not->toHaveKey('url')
        ->and(rpdFind(rpdEnvelope('/rpd-brands/1'), 'view-here')['props'] ?? [])->not->toHaveKey('url');
});

it('asks the resource\'s ability of a linked preset, so a refused reader draws no link', function (): void {
    RpdBrandPolicy::$update = false;
    expect(rpdFind(rpdEnvelope('/rpd-brands/1'), 'edit'))->toBeNull();

    RpdBrandPolicy::$update = true;
    RpdBrandPolicy::$view = false;
    expect(rpdFind(rpdEnvelope('/rpd-brands/1/edit'), 'view'))->toBeNull();
});
