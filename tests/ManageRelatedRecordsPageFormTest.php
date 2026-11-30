<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * v5's ManageRelatedRecords in its own form (ADR-0167 amendment 3): the page declares
 * `$relationship`, table(), form() and infolist() itself, as the demo's ManagePostComments does.
 * Its table is the owner's relation, its presets run on the page's call route, and every write asks
 * the owner's `update` and then the related model's own ability, as a manager's do.
 */

class MrpPost extends Model
{
    protected $table = 'mrp_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<MrpComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(MrpComment::class, 'post_id');
    }
}

class MrpComment extends Model
{
    protected $table = 'mrp_comments';

    protected $guarded = [];

    public $timestamps = false;
}

class MrpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required', 'string']];
    }
}

class MrpPostResource extends Resource
{
    protected static ?string $updateRequest = MrpRequest::class;

    protected static ?string $model = MrpPost::class;

    protected static ?string $slug = 'mrp-posts';

    protected static ?string $recordTitleAttribute = 'title';

    public static function table(Table $table): Table
    {
        return $table->query(MrpPost::query())->columns([TextColumn::make('title')]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }

    public static function getPages(): array
    {
        return ['index' => MrpListPosts::class, 'edit' => MrpEditPost::class, 'comments' => MrpManageComments::class];
    }
}

class MrpListPosts extends ListRecords {}

class MrpEditPost extends EditRecord {}

class MrpManageComments extends ManageRelatedRecords
{
    protected static string $relationship = 'comments';

    public static bool $individually = false;

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')->required()]);
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('title')]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])
            ->headerActions([CreateAction::make()])
            ->recordActions([ViewAction::make(), EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()->authorizeIndividualRecords(static::$individually)]);
    }
}

class MrpPostPolicy
{
    public static bool $update = true;

    public function viewAny(mixed $user): bool
    {
        return true;
    }

    public function view(mixed $user, MrpPost $post): bool
    {
        return true;
    }

    public function update(mixed $user, MrpPost $post): bool
    {
        return self::$update;
    }
}

class MrpCommentPolicy
{
    public static bool $viewAny = true;

    public static bool $delete = true;

    public function viewAny(mixed $user): bool
    {
        return self::$viewAny;
    }

    public function view(mixed $user, MrpComment $comment): bool
    {
        return true;
    }

    public function create(mixed $user): bool
    {
        return true;
    }

    public function update(mixed $user, MrpComment $comment): bool
    {
        return true;
    }

    public function delete(mixed $user, MrpComment $comment): bool
    {
        return self::$delete;
    }

    public function deleteAny(mixed $user): bool
    {
        return true;
    }
}

const MRP_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

beforeEach(function (): void {
    MrpPostPolicy::$update = true;
    MrpCommentPolicy::$viewAny = true;
    MrpCommentPolicy::$delete = true;
    MrpManageComments::$individually = false;

    Schema::create('mrp_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('mrp_comments', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('title');
    });

    MrpPost::insert([['id' => 1, 'title' => 'Hello'], ['id' => 2, 'title' => 'Other']]);
    MrpComment::insert([['id' => 1, 'post_id' => 1, 'title' => 'First'], ['id' => 2, 'post_id' => 2, 'title' => 'Elsewhere'], ['id' => 3, 'post_id' => 1, 'title' => 'Second']]);

    Gate::policy(MrpPost::class, MrpPostPolicy::class);
    Gate::policy(MrpComment::class, MrpCommentPolicy::class);

    MrpPostResource::routes();
});

/** @return array<string, mixed> */
function mrpTable(mixed $test): array
{
    $props = $test->get('/mrp-posts/1/comments', MRP_INERTIA)->assertOk()->json('props');

    return collect($props['envelope']['schema']['children'])->firstWhere('type', 'table');
}

/** @return list<string> */
function mrpRowActionKeys(array $table, int $row): array
{
    $hidden = $table['props']['rows'][$row]['_hiddenActions'] ?? [];

    return array_values(array_diff(array_map(static fn (array $action): string => $action['key'], $table['props']['recordActions']), $hidden));
}

function mrpCall(string $key, ?int $record = null, bool $bulk = false): string
{
    return '/mrp-posts/1/comments/'.Page::CALL_SEGMENT.'/'.$key.($record === null ? '' : '/'.$record).($bulk ? '?bulk=1' : '');
}

it('draws the page\'s own table over the owner\'s relation, titled as v5\'s, the presets calling the page', function (): void {
    $props = $this->get('/mrp-posts/1/comments', MRP_INERTIA)->assertOk()->json('props');
    $table = collect($props['envelope']['schema']['children'])->firstWhere('type', 'table');

    expect($props['title'])->toBe('Manage Hello Comments')
        ->and(array_column($table['props']['rows'], 'title'))->toBe(['First', 'Second'])
        ->and($table['props']['headerActions'][0]['props']['label'])->toBe('New mrp comment')
        ->and($table['props']['headerActions'][0]['props']['action'])->toStartWith(mrpCall('create'))
        ->and(mrpRowActionKeys($table, 0))->toBe(['view', 'edit', 'delete']);

    $this->get('/mrp-posts/9/comments')->assertNotFound();
});

it('creates a child of the owner through CreateAction, validated by the page\'s form', function (): void {
    $this->post(mrpCall('create'), ['title' => ''])->assertSessionHasErrors('title');
    $this->post(mrpCall('create'), ['title' => 'Added'])->assertRedirect();

    expect(MrpPost::find(1)?->comments()->pluck('title')->all())->toBe(['First', 'Second', 'Added']);
});

it('edits and deletes the owner\'s child, and answers 404 for another owner\'s', function (): void {
    $this->post(mrpCall('edit', 1), ['title' => 'Changed'])->assertRedirect();
    $this->post(mrpCall('edit', 2), ['title' => 'Stolen'])->assertNotFound();
    $this->post(mrpCall('delete', 3))->assertRedirect();
    $this->post(mrpCall('delete', 2))->assertNotFound();
    $this->post(mrpCall('deleteBulk', null, true), ['records' => ['1', '2']])->assertRedirect();

    expect(MrpComment::query()->orderBy('id')->pluck('title')->all())->toBe(['Elsewhere']);
});

it('refuses every write under an owner the reader may not update, reads kept', function (): void {
    MrpPostPolicy::$update = false;

    $table = mrpTable($this);

    expect($table['props'])->not->toHaveKey('headerActions')
        ->and(mrpRowActionKeys($table, 0))->toBe(['view']);

    $this->post(mrpCall('create'), ['title' => 'Added'])->assertForbidden();
    $this->post(mrpCall('edit', 1), ['title' => 'Changed'])->assertForbidden();
    $this->post(mrpCall('delete', 1))->assertForbidden();

    expect(MrpComment::query()->pluck('title')->all())->toBe(['First', 'Elsewhere', 'Second']);
});

it('asks the related model\'s policy per row, and refuses the page under its viewAny', function (): void {
    MrpCommentPolicy::$delete = false;

    expect(mrpRowActionKeys(mrpTable($this), 0))->toBe(['view', 'edit']);

    $this->post(mrpCall('delete', 1))->assertForbidden();

    expect(MrpComment::find(1))->not->toBeNull();

    MrpCommentPolicy::$viewAny = false;

    $this->get('/mrp-posts/1/comments')->assertForbidden();
});

it('asks each selected child\'s own ability under authorizeIndividualRecords(), as v5\'s page resolver does', function (): void {
    MrpManageComments::$individually = true;
    MrpCommentPolicy::$delete = false;

    $this->post(mrpCall('deleteBulk', null, true), ['records' => ['1', '3']])->assertRedirect();

    expect(MrpComment::query()->count())->toBe(3);

    MrpCommentPolicy::$delete = true;

    $this->post(mrpCall('deleteBulk', null, true), ['records' => ['1', '3']])->assertRedirect();

    expect(MrpComment::query()->pluck('title')->all())->toBe(['Elsewhere']);
});

it('keeps every write under the owner the url names, a smuggled owner key and all matching included', function (): void {
    $this->post(mrpCall('create'), ['title' => 'Planted', 'post_id' => 2])->assertRedirect();
    $this->post(mrpCall('edit', 1), ['title' => 'Moved', 'post_id' => 2])->assertRedirect();

    expect(MrpComment::query()->where('post_id', 2)->pluck('title')->all())->toBe(['Elsewhere'])
        ->and(MrpComment::query()->where('post_id', 1)->orderBy('id')->pluck('title')->all())->toBe(['Moved', 'Second', 'Planted']);

    $this->post(mrpCall('deleteBulk', null, true), ['mode' => 'all'])->assertRedirect();

    expect(MrpComment::query()->pluck('title')->all())->toBe(['Elsewhere']);
});

it('opens a row\'s View on its click, as v5\'s related records page defaults the record action', function (): void {
    expect(array_column(mrpTable($this)['props']['rows'], '_recordAction'))->toBe(['view', 'view']);
});
