<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A resource's or a relation manager's delete, restore and force delete write answer with the
 * drawn action's own success notification and redirect (decision D33), and with the fixed ones
 * only when the action sets none. Every assertion reads what the reader receives: the redirect
 * the write answers and the toasts the page it lands on draws.
 */
class WoOwner extends Model
{
    protected $table = 'wo_owners';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<WoItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(WoItem::class, 'owner_id');
    }
}

class WoItem extends Model
{
    use SoftDeletes;

    protected $table = 'wo_items';

    protected $guarded = [];

    public $timestamps = false;
}

class WoRequest extends FormRequest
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

/** What the three actions of both homes carry in this test. */
final class WoMode
{
    public static string $mode = 'plain';

    public static function tune(Action $action): Action
    {
        $title = fn (Model $record): string => "Gone {$record->name}";
        $redirect = fn (Model $record): string => "/wo-items?gone={$record->getKey()}";

        return match (self::$mode) {
            'titleOnly' => $action->successNotificationTitle($title),
            'redirectOnly' => $action->successRedirectUrl($redirect),
            'outcome' => $action->successNotificationTitle($title)->successRedirectUrl($redirect),
            'silent' => $action->successNotification(null)->successRedirectUrl($redirect),
            'hidden' => $action->successNotificationTitle($title)->successRedirectUrl($redirect)->hidden(fn (): bool => true),
            default => $action,
        };
    }
}

class WoItemResource extends Resource
{
    protected static ?string $model = WoItem::class;

    protected static ?string $slug = 'wo-items';

    protected static ?string $storeRequest = WoRequest::class;

    protected static ?string $updateRequest = WoRequest::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(WoItem::query())->columns([TextColumn::make('name')])->recordActions([
            WoMode::tune(static::deleteAction()),
            WoMode::tune(static::restoreAction()),
            WoMode::tune(static::forceDeleteAction()),
        ]);
    }

    /** @return list<class-string<Scope>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class WoOwnerResource extends Resource
{
    protected static ?string $model = WoOwner::class;

    protected static ?string $slug = 'wo-owners';

    protected static ?string $storeRequest = WoRequest::class;

    protected static ?string $updateRequest = WoRequest::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(WoOwner::query())->columns([TextColumn::make('name')]);
    }
}

class WoItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $storeRequest = WoRequest::class;

    protected static ?string $updateRequest = WoRequest::class;

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('name')])->recordActions([
            WoMode::tune(static::deleteAction(WoOwnerResource::class, $owner)),
            WoMode::tune(static::restoreAction(WoOwnerResource::class, $owner)),
            WoMode::tune(static::forceDeleteAction(WoOwnerResource::class, $owner)),
        ]);
    }

    /** @return list<class-string<Scope>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

beforeEach(function (): void {
    Schema::create('wo_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('wo_items', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('owner_id')->nullable();
        $table->string('name');
        $table->softDeletes();
    });

    WoOwner::insert([['id' => 1, 'name' => 'Apollo']]);
    WoItem::insert([
        ['id' => 1, 'owner_id' => 1, 'name' => 'live', 'deleted_at' => null],
        ['id' => 2, 'owner_id' => 1, 'name' => 'trashed', 'deleted_at' => '2026-09-01 00:00:00'],
        ['id' => 3, 'owner_id' => 1, 'name' => 'trashed-two', 'deleted_at' => '2026-09-01 00:00:00'],
    ]);

    WoItemResource::routes();
    WoOwnerResource::routes();
    WoItemsRelationManager::routes(WoOwnerResource::class);

    WoMode::$mode = 'plain';
    $this->actingAs(new GenericUser(['id' => 1]));
});

afterEach(function (): void {
    WoMode::$mode = 'plain';
    WoItem::clearBootedModels();
});

/** The write for one home and verb, sent from the list so a `back()` lands there. */
function woWrite(string $home, string $verb, int $id): TestResponse
{
    $base = $home === 'resource' ? "/wo-items/{$id}" : "/wo-owners/1/items/{$id}";
    $request = match ($verb) {
        'destroy' => ['delete', $base],
        'restore' => ['put', "{$base}/restore"],
        'forceDelete' => ['delete', "{$base}/force"],
    };

    return test()->withHeader('referer', 'http://localhost/wo-items')->{$request[0]}($request[1]);
}

/** The titles the page the write redirected to draws. */
function woToasts(TestResponse $write): array
{
    $location = (string) $write->headers->get('Location');

    return array_column(test()->get($location, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.oriel.notifications') ?? [], 'title');
}

const WO_ID = ['destroy' => 1, 'restore' => 2, 'forceDelete' => 3];
const WO_NAME = ['destroy' => 'live', 'restore' => 'trashed', 'forceDelete' => 'trashed-two'];
const WO_FIXED = ['destroy' => 'Deleted', 'restore' => 'Restored', 'forceDelete' => 'Deleted permanently'];

dataset('wo writes', [
    'resource delete' => ['resource', 'destroy'],
    'resource restore' => ['resource', 'restore'],
    'resource force delete' => ['resource', 'forceDelete'],
    'manager delete' => ['manager', 'destroy'],
    'manager restore' => ['manager', 'restore'],
    'manager force delete' => ['manager', 'forceDelete'],
]);

it('answers exactly as before when the action sets no outcome of its own', function (string $home, string $verb): void {
    $write = woWrite($home, $verb, WO_ID[$verb])->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith($home === 'manager' ? '/wo-owners/1/edit' : '/wo-items')
        ->and(woToasts($write))->toBe([WO_FIXED[$verb]]);
})->with('wo writes');

it('speaks the drawn action\'s title and follows its redirect', function (string $home, string $verb): void {
    WoMode::$mode = 'outcome';
    $id = WO_ID[$verb];

    $write = woWrite($home, $verb, $id)->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith("/wo-items?gone={$id}")
        ->and(woToasts($write))->toBe(['Gone '.WO_NAME[$verb]]);
})->with('wo writes');

it('speaks the drawn action\'s title and keeps the fixed redirect', function (string $home, string $verb): void {
    WoMode::$mode = 'titleOnly';

    $write = woWrite($home, $verb, WO_ID[$verb])->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith($home === 'manager' ? '/wo-owners/1/edit' : '/wo-items')
        ->and(woToasts($write))->toBe(['Gone '.WO_NAME[$verb]]);
})->with('wo writes');

it('follows the drawn action\'s redirect and keeps the fixed toast', function (string $home, string $verb): void {
    WoMode::$mode = 'redirectOnly';
    $id = WO_ID[$verb];

    $write = woWrite($home, $verb, $id)->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith("/wo-items?gone={$id}")
        ->and(woToasts($write))->toBe([WO_FIXED[$verb]]);
})->with('wo writes');

it('sends no toast when the drawn action turns its success notification off', function (string $home, string $verb): void {
    WoMode::$mode = 'silent';
    $id = WO_ID[$verb];

    $write = woWrite($home, $verb, $id)->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith("/wo-items?gone={$id}")
        ->and(woToasts($write))->toBe([]);
})->with('wo writes');

it('never uses the settings of an action drawn hidden: the refusal comes first', function (string $home, string $verb): void {
    WoMode::$mode = 'hidden';
    $id = WO_ID[$verb];

    $write = woWrite($home, $verb, $id)->assertForbidden();

    expect(WoItem::withTrashed()->find($id)?->trashed())->toBe($verb !== 'destroy')
        ->and(WoItem::withTrashed()->find($id))->not->toBeNull()
        ->and(array_column(test()->get('/wo-items', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.oriel.notifications') ?? [], 'title'))->toBe([]);
})->with('wo writes');
