<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's `getDefaultActionRecordTitle()` and `getDefaultActionModel()` (`actions/src/Concerns/
 * InteractsWithActions.php:935-946`), answered by a resource page (`Resources/Pages/Page.php:384-387`,
 * `Resources/Pages/Concerns/InteractsWithRecord.php:156-159`, `ManageRelatedRecords.php:217-245`):
 * an action outside any table is titled by the page's record and modelled by the resource's model.
 */

class PdarBrand extends Model
{
    protected $table = 'pdar_brands';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<PdarLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PdarLine::class, 'brand_id');
    }
}

class PdarLine extends Model
{
    protected $table = 'pdar_lines';

    protected $guarded = [];

    public $timestamps = false;
}

class PdarRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string']];
    }
}

class PdarBrandResource extends Resource
{
    protected static ?string $model = PdarBrand::class;

    protected static ?string $slug = 'pdar-brands';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $updateRequest = PdarRequest::class;

    public static function table(Table $table): Table
    {
        return $table->query(PdarBrand::query())->columns([TextColumn::make('name')]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => PdarListBrands::class, 'edit' => PdarEditBrand::class, 'lines' => PdarManageLines::class];
    }
}

class PdarListBrands extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [Action::make('Make')->key('make')->authorize('pdar-make')->action(static fn (): null => null)];
    }
}

class PdarEditBrand extends EditRecord
{
    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}

class PdarManageLines extends ManageRelatedRecords
{
    protected static string $relationship = 'lines';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->recordActions([DeleteAction::make()]);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}

beforeEach(function (): void {
    Schema::create('pdar_brands', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('pdar_lines', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('brand_id');
        $table->string('title');
    });

    PdarBrand::insert([['id' => 1, 'name' => 'Alder & Pine']]);
    PdarLine::insert([['id' => 10, 'brand_id' => 1, 'title' => 'Oak']]);

    // Answers only when the action names the resource's model, as v5's getModel() hands it.
    Gate::define('pdar-make', static fn (?User $user, ?string $model = null): bool => $model === PdarBrand::class);

    PdarBrandResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('pdar_lines');
    Schema::dropIfExists('pdar_brands');
});

/** @return array<string, mixed>|null */
function pdarFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = pdarFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed>|null */
function pdarTable(array $tree): ?array
{
    if (($tree['type'] ?? null) === 'table') {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = pdarTable($value)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<array-key, mixed> */
function pdarWithoutTable(array $tree): array
{
    return ($tree['type'] ?? null) === 'table' ? [] : array_map(static fn (mixed $value): mixed => is_array($value) ? pdarWithoutTable($value) : $value, $tree);
}

/** @return array<string, mixed> */
function pdarPage(mixed $test, string $uri): array
{
    return $test->get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json();
}

it('heads a record page\'s bare delete by the page\'s record title, as v5\'s DeleteAction does', function (): void {
    expect(pdarFind(pdarPage($this, '/pdar-brands/1/edit'), 'delete')['props']['modal']['heading'] ?? null)->toBe('Delete Alder & Pine');
});

it('heads the owner\'s delete on a related records page by the owner, and the table\'s row delete by its row', function (): void {
    $page = pdarPage($this, '/pdar-brands/1/lines');
    $table = pdarTable($page);

    expect(pdarFind(pdarWithoutTable($page), 'delete')['props']['modal']['heading'] ?? null)->toBe('Delete Alder & Pine')
        // A table's action is not the page's: v5 answers it no default title (ManageRelatedRecords.php:241-243).
        ->and(json_encode($table, JSON_UNESCAPED_SLASHES))->not->toContain('Alder & Pine');
});

it('authorizes a list page\'s header action outside any table against the resource\'s model', function (): void {
    expect(pdarFind(pdarPage($this, '/pdar-brands'), 'make'))->not->toBeNull();
});
