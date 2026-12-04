<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A record write that did not happen does not say it did (ALIGN-1), and the page's own header
 * delete, restore and force delete honour the drawn action's outcome (ALIGN-2), and so do a
 * manager's single detach and dissociate (ALIGN-3). Every assertion
 * reads the redirect the write answers and the toasts of the page it lands on.
 */
class WfOwner extends Model
{
    protected $table = 'wf_owners';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<WfItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(WfItem::class, 'owner_id');
    }

    /** @return BelongsToMany<WfTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(WfTag::class, 'wf_owner_tag', 'owner_id', 'tag_id');
    }
}

class WfItem extends Model
{
    use SoftDeletes;

    protected $table = 'wf_items';

    protected $guarded = [];

    public $timestamps = false;

    /** A model event answering false is how an application vetoes a write. */
    protected static function booted(): void
    {
        foreach (['deleting', 'restoring', 'forceDeleting'] as $event) {
            static::$event(static fn (): ?bool => WfMode::$veto ? false : null);
        }
    }
}

class WfTag extends Model
{
    protected $table = 'wf_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class WfRequest extends FormRequest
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

final class WfMode
{
    public static string $mode = 'plain';

    public static bool $veto = false;

    public static function tune(Action $action): Action
    {
        $title = fn (Model $record): string => "Gone {$record->name}";
        $failed = fn (Model $record): string => "Kept {$record->name}";

        return match (self::$mode) {
            'outcome' => $action->successNotificationTitle($title)->successRedirectUrl(fn (Model $record): string => "/wf-items?gone={$record->getKey()}"),
            'failure' => $action->failureNotificationTitle($failed)->failureRedirectUrl(fn (Model $record): string => "/wf-items?kept={$record->getKey()}"),
            default => $action,
        };
    }
}

class WfListItems extends ListRecords {}

class WfEditItem extends EditRecord
{
    #[Override]
    protected function getHeaderActions(): array
    {
        return [WfMode::tune(DeleteAction::make()), WfMode::tune(RestoreAction::make()), WfMode::tune(ForceDeleteAction::make())];
    }
}

class WfItemResource extends Resource
{
    protected static ?string $model = WfItem::class;

    protected static ?string $slug = 'wf-items';

    protected static ?string $storeRequest = WfRequest::class;

    protected static ?string $updateRequest = WfRequest::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(WfItem::query())->columns([TextColumn::make('name')])->recordActions([
            WfMode::tune(static::deleteAction()),
            WfMode::tune(static::restoreAction()),
            WfMode::tune(static::forceDeleteAction()),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => WfListItems::class, 'edit' => WfEditItem::class];
    }

    /** @return list<class-string<Scope>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class WfOwnerResource extends Resource
{
    protected static ?string $model = WfOwner::class;

    protected static ?string $slug = 'wf-owners';

    protected static ?string $storeRequest = WfRequest::class;

    protected static ?string $updateRequest = WfRequest::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(WfOwner::query())->columns([TextColumn::make('name')]);
    }
}

class WfItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $storeRequest = WfRequest::class;

    protected static ?string $updateRequest = WfRequest::class;

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('name')])->recordActions([
            WfMode::tune(static::deleteAction(WfOwnerResource::class, $owner)),
            WfMode::tune(static::restoreAction(WfOwnerResource::class, $owner)),
            WfMode::tune(static::forceDeleteAction(WfOwnerResource::class, $owner)),
            WfMode::tune(static::dissociateAction(WfOwnerResource::class, $owner)),
        ]);
    }

    /** @return list<class-string<Scope>> */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}

class WfTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')])->recordActions([
            WfMode::tune(static::detachAction(WfOwnerResource::class, $this->getOwnerRecord())),
        ]);
    }
}

beforeEach(function (): void {
    Schema::create('wf_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('wf_items', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('owner_id')->nullable();
        $table->string('name');
        $table->softDeletes();
    });
    Schema::create('wf_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('wf_owner_tag', function (Blueprint $table): void {
        $table->foreignId('owner_id');
        $table->foreignId('tag_id');
    });

    WfOwner::insert([['id' => 1, 'name' => 'Apollo']]);
    WfItem::insert([
        ['id' => 1, 'owner_id' => 1, 'name' => 'live', 'deleted_at' => null],
        ['id' => 2, 'owner_id' => 1, 'name' => 'trashed', 'deleted_at' => '2026-09-01 00:00:00'],
        ['id' => 3, 'owner_id' => 1, 'name' => 'trashed-two', 'deleted_at' => '2026-09-01 00:00:00'],
    ]);
    WfTag::insert([['id' => 1, 'name' => 'tag']]);
    WfOwner::query()->find(1)?->tags()->attach(1);

    WfItemResource::routes();
    WfOwnerResource::routes();
    WfItemsRelationManager::routes(WfOwnerResource::class);
    WfTagsRelationManager::routes(WfOwnerResource::class, except: ['store', 'update', 'destroy', 'bulkDestroy']);

    WfMode::$mode = 'plain';
    WfMode::$veto = false;
    $this->actingAs(new GenericUser(['id' => 1]));
});

afterEach(function (): void {
    WfMode::$mode = 'plain';
    WfMode::$veto = false;
    WfItem::clearBootedModels();
    Schema::dropIfExists('wf_owner_tag');
    Schema::dropIfExists('wf_tags');
    Schema::dropIfExists('wf_items');
    Schema::dropIfExists('wf_owners');
});

const WF_ID = ['destroy' => 1, 'restore' => 2, 'forceDelete' => 3];
const WF_NAME = ['destroy' => 'live', 'restore' => 'trashed', 'forceDelete' => 'trashed-two'];
const WF_FIXED = ['destroy' => 'Deleted', 'restore' => 'Restored', 'forceDelete' => 'Deleted permanently'];

function wfWrite(string $home, string $verb, int $id): TestResponse
{
    $base = $home === 'resource' ? "/wf-items/{$id}" : "/wf-owners/1/items/{$id}";
    $request = match ($verb) {
        'destroy' => ['delete', $base],
        'restore' => ['put', "{$base}/restore"],
        'forceDelete' => ['delete', "{$base}/force"],
    };

    return test()->withHeader('referer', 'http://localhost/wf-items')->{$request[0]}($request[1]);
}

/** The titles the page the write redirected to draws. */
function wfToasts(TestResponse $write): array
{
    $location = (string) $write->headers->get('Location');

    return array_column(test()->get($location, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.oriel.notifications') ?? [], 'title');
}

/** Where the row stands after a verb, whether the write took effect. */
function wfRowState(string $verb): string
{
    $row = WfItem::withTrashed()->find(WF_ID[$verb]);

    return match (true) {
        $row === null => 'gone',
        $row->trashed() => 'trashed',
        default => 'live',
    };
}

dataset('wf writes', [
    'resource delete' => ['resource', 'destroy'],
    'resource restore' => ['resource', 'restore'],
    'resource force delete' => ['resource', 'forceDelete'],
    'manager delete' => ['manager', 'destroy'],
    'manager restore' => ['manager', 'restore'],
    'manager force delete' => ['manager', 'forceDelete'],
]);

/*
 * ALIGN-1. v5's DeleteAction, RestoreAction and ForceDeleteAction call failure() on a falsy
 * process() result and success() otherwise (actions/src/DeleteAction.php, RestoreAction.php,
 * ForceDeleteAction.php), and failure() sends the action's failure notification, which is sent only
 * when it carries a title, then its failure redirect.
 */
it('does not say it deleted, restored or force deleted what a model event vetoed', function (string $home, string $verb): void {
    WfMode::$veto = true;

    $write = wfWrite($home, $verb, WF_ID[$verb])->assertRedirect();

    // Back to where the write was sent from, with no toast, as v5 sends none for a failure that sets no title.
    expect($write->headers->get('Location'))->toBe('http://localhost/wf-items')
        ->and(wfToasts($write))->toBe([])
        ->and(wfRowState($verb))->toBe($verb === 'destroy' ? 'live' : 'trashed');
})->with('wf writes');

it('speaks the drawn action\'s own failure title and follows its failure redirect', function (string $home, string $verb): void {
    WfMode::$veto = true;
    WfMode::$mode = 'failure';
    $id = WF_ID[$verb];

    $write = wfWrite($home, $verb, $id)->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith("/wf-items?kept={$id}")
        ->and(wfToasts($write))->toBe(['Kept '.WF_NAME[$verb]])
        ->and(wfRowState($verb))->toBe($verb === 'destroy' ? 'live' : 'trashed');
})->with('wf writes');

it('still says what it did when the write took effect, the positive control', function (string $home, string $verb): void {
    $write = wfWrite($home, $verb, WF_ID[$verb])->assertRedirect();

    expect(wfToasts($write))->toBe([WF_FIXED[$verb]])
        ->and(wfRowState($verb))->toBe(match ($verb) {
            'destroy' => 'trashed',
            'restore' => 'live',
            'forceDelete' => 'gone',
        });
})->with('wf writes');

it('ignores the failure settings of an action whose write succeeded', function (string $home, string $verb): void {
    WfMode::$mode = 'failure';

    $write = wfWrite($home, $verb, WF_ID[$verb])->assertRedirect();

    expect(wfToasts($write))->toBe([WF_FIXED[$verb]]);
})->with('wf writes');

/*
 * ALIGN-2. The page's own header action goes through the page call route, which ends through
 * v5's own sequence: the action's success notification, then its success redirect, else the page's
 * default.
 */
dataset('wf header actions', [
    'delete' => ['delete', 1, 'live'],
    'restore' => ['restore', 2, 'trashed'],
    'force delete' => ['forceDelete', 3, 'trashed-two'],
]);

it('answers a page header action with its own success title and redirect, as the row routes do', function (string $key, int $id, string $name): void {
    WfMode::$mode = 'outcome';

    $write = test()->post("/wf-items/{$id}/edit/_oriel/call/{$key}")->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith("/wf-items?gone={$id}")
        ->and(wfToasts($write))->toBe(["Gone {$name}"]);
})->with('wf header actions');

it('answers a page header action that sets nothing with the preset\'s own title and the page\'s default redirect', function (string $key, int $id): void {
    $write = test()->post("/wf-items/{$id}/edit/_oriel/call/{$key}")->assertRedirect();

    expect(wfToasts($write))->not->toBe([]);
})->with([
    'delete' => ['delete', 1],
    'force delete' => ['forceDelete', 3],
]);

it('answers a page header action whose write was vetoed with its failure title and redirect, not success', function (string $key, int $id, string $name): void {
    WfMode::$veto = true;
    WfMode::$mode = 'failure';

    $write = test()->post("/wf-items/{$id}/edit/_oriel/call/{$key}")->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith("/wf-items?kept={$id}")
        ->and(wfToasts($write))->toBe(["Kept {$name}"]);
})->with('wf header actions');

/*
 * ALIGN-3. v5's DetachAction and DissociateAction send the action's own success notification
 * (successNotificationTitle) and follow its redirect; the fixed wording is the fallback.
 */
dataset('wf link writes', [
    'detach' => ['DELETE', '/wf-owners/1/tags/1/detach', 'Detached'],
    'dissociate' => ['DELETE', '/wf-owners/1/items/1/dissociate', 'Dissociated'],
]);

it('answers a detach or dissociate with the fixed wording when the action sets none', function (string $method, string $url, string $fixed): void {
    $write = test()->withHeader('referer', 'http://localhost/wf-items')->call($method, $url)->assertRedirect();

    expect(wfToasts($write))->toBe([$fixed]);
})->with('wf link writes');

it('speaks a detach or dissociate action\'s own title and follows its redirect', function (string $method, string $url): void {
    WfMode::$mode = 'outcome';

    $write = test()->withHeader('referer', 'http://localhost/wf-items')->call($method, $url)->assertRedirect();

    expect($write->headers->get('Location'))->toEndWith('/wf-items?gone=1')
        ->and(wfToasts($write))->toBe(['Gone '.(str_contains($url, 'tags') ? 'tag' : 'live')]);
})->with([
    'detach' => ['DELETE', '/wf-owners/1/tags/1/detach'],
    'dissociate' => ['DELETE', '/wf-owners/1/items/1/dissociate'],
]);

it('keeps a bulk detach on its fixed wording, the documented limit', function (): void {
    WfMode::$mode = 'outcome';

    $write = test()->withHeader('referer', 'http://localhost/wf-items')->post('/wf-owners/1/tags/bulk-detach', ['mode' => 'explicit', 'records' => ['1']])->assertRedirect();

    expect(wfToasts($write))->not->toContain('Gone tag');
});
