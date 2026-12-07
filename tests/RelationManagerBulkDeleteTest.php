<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * ALIGN-4. v5's DeleteBulkAction deletes record by record, so a model's deleting and deleted events
 * fire, a veto (deleting returning false) keeps that record, and the notification counts what was
 * deleted (actions/src/DeleteBulkAction.php, the per record `$record->delete() ||
 * $action->reportBulkProcessingFailure()` in setUp()). A manager's bulk destroy deleted with one
 * query, so no event fired and no veto could happen.
 */
class BdOwner extends Model
{
    protected $table = 'bd_owners';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<BdItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(BdItem::class, 'owner_id');
    }

    /** @return HasManyThrough<BdLeaf, BdItem, $this> */
    public function leaves(): HasManyThrough
    {
        return $this->hasManyThrough(BdLeaf::class, BdItem::class, 'owner_id', 'item_id');
    }
}

class BdItem extends Model
{
    protected $table = 'bd_items';

    protected $guarded = [];

    public $timestamps = false;

    protected static function booted(): void
    {
        BdEvents::watch(static::class);
    }
}

class BdLeaf extends Model
{
    protected $table = 'bd_leaves';

    protected $guarded = [];

    public $timestamps = false;

    protected static function booted(): void
    {
        BdEvents::watch(static::class);
    }
}

final class BdEvents
{
    /** @var list<string> */
    public static array $fired = [];

    /** @param  class-string<Model>  $model */
    public static function watch(string $model): void
    {
        $model::deleting(static function (Model $record): ?bool {
            self::$fired[] = 'deleting:'.$record->getKey();

            return $record->getAttribute('name') === 'keep' ? false : null;
        });
        $model::deleted(static function (Model $record): void {
            self::$fired[] = 'deleted:'.$record->getKey();
        });
    }
}

class BdRequest extends FormRequest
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

class BdOwnerResource extends Resource
{
    protected static ?string $model = BdOwner::class;

    protected static ?string $slug = 'bd-owners';

    protected static ?string $storeRequest = BdRequest::class;

    protected static ?string $updateRequest = BdRequest::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(BdOwner::query())->columns([TextColumn::make('name')]);
    }
}

class BdItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $storeRequest = BdRequest::class;

    protected static ?string $updateRequest = BdRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class BdLeavesRelationManager extends RelationManager
{
    protected static string $relationship = 'leaves';

    protected static ?string $storeRequest = BdRequest::class;

    protected static ?string $updateRequest = BdRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('bd_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('bd_items', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('owner_id');
        $table->string('name');
    });
    Schema::create('bd_leaves', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('item_id');
        $table->string('name');
    });

    BdOwner::insert([['id' => 1, 'name' => 'Apollo']]);
    BdItem::insert([
        ['id' => 1, 'owner_id' => 1, 'name' => 'a'],
        ['id' => 2, 'owner_id' => 1, 'name' => 'keep'],
        ['id' => 3, 'owner_id' => 1, 'name' => 'c'],
    ]);
    BdLeaf::insert([
        ['id' => 11, 'item_id' => 1, 'name' => 'a'],
        ['id' => 12, 'item_id' => 1, 'name' => 'keep'],
        ['id' => 13, 'item_id' => 1, 'name' => 'c'],
    ]);

    BdOwnerResource::routes();
    BdItemsRelationManager::routes(BdOwnerResource::class);
    BdLeavesRelationManager::routes(BdOwnerResource::class);

    BdEvents::$fired = [];
    $this->actingAs(new GenericUser(['id' => 1]));
});

afterEach(function (): void {
    BdItem::clearBootedModels();
    BdLeaf::clearBootedModels();
    Schema::dropIfExists('bd_leaves');
    Schema::dropIfExists('bd_items');
    Schema::dropIfExists('bd_owners');
});

dataset('bd relations', [
    'a HasMany' => ['items', BdItem::class, [1, 2, 3], 'deleting:2'],
    'a through relation' => ['leaves', BdLeaf::class, [11, 12, 13], 'deleting:12'],
]);

/** The titles the page the bulk destroy redirected to draws. */
function bdToasts(string $relation, array $keys): array
{
    $write = test()->post("/bd-owners/1/{$relation}/bulk-destroy", ['mode' => 'explicit', 'records' => array_map('strval', $keys)])->assertRedirect();

    return array_column(test()->get((string) $write->headers->get('Location'), ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.oriel.notifications') ?? [], 'title');
}

it('deletes record by record, keeps the record a deleting event vetoed and says how many went', function (string $relation, string $model, array $keys, string $vetoed): void {
    $toasts = bdToasts($relation, $keys);

    expect($model::pluck('id')->all())->toBe([$keys[1]])
        ->and(BdEvents::$fired)->toBe(["deleting:{$keys[0]}", "deleted:{$keys[0]}", $vetoed, "deleting:{$keys[2]}", "deleted:{$keys[2]}"])
        ->and($toasts)->toBe(['Processed 2 of 3 records']);
})->with('bd relations');

it('keeps the unchanged answer when nothing vetoes: every record gone, the manager\'s own deleted toast', function (string $relation, string $model, array $keys): void {
    $model::whereKey($keys[1])->update(['name' => 'plain']);

    $toasts = bdToasts($relation, $keys);

    expect($model::count())->toBe(0)
        ->and(BdEvents::$fired)->toContain("deleted:{$keys[0]}", "deleted:{$keys[1]}", "deleted:{$keys[2]}")
        ->and($toasts)->toBe(['Deleted 3 records']);
})->with('bd relations');

it('says none could be processed when every record is vetoed', function (): void {
    BdItem::query()->update(['name' => 'keep']);

    expect(bdToasts('items', [1, 2, 3]))->toBe(['None of the 3 records could be processed'])
        ->and(BdItem::count())->toBe(3);
});
