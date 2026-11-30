<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * v5's simple resource (`filament/src/Resources/Pages/ManageRecords.php`, a ListRecords): a resource
 * with no create, edit or view page draws Create, Edit and View as modals of its form() and
 * infolist() (`ListRecords::getDefaultActionSchemaResolver()`), CreateAction of the resource's model
 * (`Page::getDefaultActionModel()`), each asked the resource's ability
 * (`Page::getDefaultActionAuthorizationResponse()`). With a create page, CreateAction navigates there
 * (`Page::getDefaultActionUrl()`).
 */
class MrsBrand extends Model
{
    protected $table = 'mrs_brands';

    protected $guarded = [];

    public $timestamps = false;
}

class MrsBrandPolicy
{
    public static bool $create = true;

    public static bool $update = true;

    public function viewAny(mixed $user): bool
    {
        return true;
    }

    public function view(mixed $user, MrsBrand $brand): bool
    {
        return true;
    }

    public function create(mixed $user): bool
    {
        return self::$create;
    }

    public function update(mixed $user, MrsBrand $brand): bool
    {
        return self::$update;
    }

    public function delete(mixed $user, MrsBrand $brand): bool
    {
        return true;
    }
}

class MrsBrandResource extends Resource
{
    protected static ?string $model = MrsBrand::class;

    protected static ?string $slug = 'mrs-brands';

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')->required()]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(MrsBrand::query())->columns([TextColumn::make('name')])->recordActions([ViewAction::make(), EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMrsBrands::class];
    }
}

class ManageMrsBrands extends ManageRecords
{
    protected static ?string $resource = MrsBrandResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

class MrsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string']];
    }
}

class MrsPagedResource extends MrsBrandResource
{
    protected static ?string $slug = 'mrs-paged';

    protected static ?string $storeRequest = MrsRequest::class;

    public static function getPages(): array
    {
        return ['index' => ListMrsPaged::class, 'create' => CreateRecord::class];
    }
}

class ListMrsPaged extends ListRecords
{
    protected static ?string $resource = MrsPagedResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

const MRS_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

/** @return array<string, mixed>|null */
function mrsFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = mrsFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    MrsBrandPolicy::$create = true;
    MrsBrandPolicy::$update = true;

    Schema::create('mrs_brands', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('owner')->nullable();
    });

    MrsBrand::insert([['id' => 1, 'name' => 'Acme']]);
    Gate::policy(MrsBrand::class, MrsBrandPolicy::class);
    MrsBrandResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('mrs_brands');
});

it('draws a simple resource\'s Create, Edit and View as modals of its form and infolist', function (): void {
    $envelope = $this->get('/mrs-brands', MRS_INERTIA)->assertOk()->json('props.envelope');

    expect(mrsFind($envelope, 'create')['props']['action'] ?? null)->toBe('/mrs-brands/'.Page::CALL_SEGMENT.'/create')
        ->and(json_encode(mrsFind($envelope, 'create')['children'] ?? []))->toContain('"name":"name"')
        ->and(mrsFind($envelope, 'create')['props']['label'] ?? null)->toBe('New mrs brand')
        ->and(mrsFind($envelope, 'edit')['props']['action'] ?? null)->toBe('/mrs-brands/'.Page::CALL_SEGMENT.'/edit/{key}')
        // The infolist reads the row's record, so it is drawn on the modal's mount pass.
        ->and(mrsFind($envelope, 'view')['props']['opensAfterMount'] ?? null)->toBeTrue();
});

it('creates and edits through the modals on the page\'s call route', function (): void {
    $this->post('/mrs-brands/'.Page::CALL_SEGMENT.'/create', ['name' => 'Globex'])->assertRedirect();
    $this->post('/mrs-brands/'.Page::CALL_SEGMENT.'/edit/1', ['name' => 'Acme Corp'])->assertRedirect();

    expect(MrsBrand::query()->orderBy('id')->pluck('name')->all())->toBe(['Acme Corp', 'Globex']);
});

it('asks the resource\'s create and update abilities, hiding the refused preset and answering 403', function (): void {
    MrsBrandPolicy::$create = false;
    MrsBrandPolicy::$update = false;

    $envelope = $this->get('/mrs-brands', MRS_INERTIA)->assertOk()->json('props.envelope');

    expect(mrsFind($envelope, 'create'))->toBeNull();

    $this->post('/mrs-brands/'.Page::CALL_SEGMENT.'/create', ['name' => 'Globex'])->assertForbidden();
    $this->post('/mrs-brands/'.Page::CALL_SEGMENT.'/edit/1', ['name' => 'Acme Corp'])->assertForbidden();

    expect(MrsBrand::query()->pluck('name')->all())->toBe(['Acme']);
});

it('sends a list\'s CreateAction to the create page where the resource declares one', function (): void {
    MrsPagedResource::routes();

    $create = mrsFind($this->get('/mrs-paged', MRS_INERTIA)->assertOk()->json('props.envelope'), 'create');

    expect($create['props']['url'] ?? null)->toBe('/mrs-paged/create')
        ->and($create)->not->toHaveKey('children');
});

it('writes only the form\'s fields on a modal create and edit, refusing a column outside the form', function (): void {
    $this->post('/mrs-brands/'.Page::CALL_SEGMENT.'/create', ['name' => 'Globex', 'owner' => 'intruder', 'id' => 99])->assertRedirect();
    $this->post('/mrs-brands/'.Page::CALL_SEGMENT.'/edit/1', ['name' => 'Acme Corp', 'owner' => 'intruder'])->assertRedirect();

    expect(MrsBrand::query()->orderBy('id')->get(['id', 'name', 'owner'])->toArray())->toBe([['id' => 1, 'name' => 'Acme Corp', 'owner' => null], ['id' => 2, 'name' => 'Globex', 'owner' => null]]);
});

it('draws no resource breadcrumb on a ManageRecords page, as v5\'s hasResourceBreadcrumbs() answers false', function (): void {
    MrsPagedResource::routes();

    expect($this->get('/mrs-brands', MRS_INERTIA)->assertOk()->json('props.'.Page::BREADCRUMBS_PROP))->toBe([])
        ->and($this->get('/mrs-paged', MRS_INERTIA)->assertOk()->json('props.'.Page::BREADCRUMBS_PROP))->not->toBe([]);
});
