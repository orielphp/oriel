<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Creating a child through a BelongsToMany or MorphToMany manager: the pivot columns the relation
 * declares (withPivot) are split off the form data and written with the pivot row, as v5's
 * CreateAction does, instead of reaching the related model as unknown attributes.
 */
class CpProject extends Model
{
    protected $table = 'cp_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsToMany<CpTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(CpTag::class, 'cp_project_tag', 'project_id', 'tag_id')->withPivot('role');
    }

    /** @return BelongsToMany<CpTag, $this> */
    public function hookedTags(): BelongsToMany
    {
        return $this->tags();
    }

    /** @return BelongsToMany<CpTag, $this> */
    public function duplicateTags(): BelongsToMany
    {
        return $this->tags();
    }

    /** @return BelongsToMany<CpTag, $this> */
    public function failingTags(): BelongsToMany
    {
        return $this->tags();
    }

    /** @return BelongsToMany<CpFillableTag, $this> */
    public function fillableTags(): BelongsToMany
    {
        return $this->belongsToMany(CpFillableTag::class, 'cp_project_tag', 'project_id', 'tag_id')->withPivot('role');
    }

    /** @return BelongsToMany<CpTag, $this> */
    public function plainTags(): BelongsToMany
    {
        return $this->belongsToMany(CpTag::class, 'cp_project_tag', 'project_id', 'tag_id');
    }

    /** @return MorphToMany<CpLabel, $this> */
    public function labels(): MorphToMany
    {
        return $this->morphToMany(CpLabel::class, 'labelable', 'cp_labelables', 'labelable_id', 'label_id')->withPivot('role');
    }
}

class CpTag extends Model
{
    protected $table = 'cp_tags';

    protected $guarded = [];

    public $timestamps = false;
}

/**
 * Mass assignment guarded the way an application model usually is, so an unknown attribute is
 * dropped, not an error.
 */
class CpFillableTag extends Model
{
    protected $table = 'cp_tags';

    protected $fillable = ['name'];

    public $timestamps = false;
}

class CpLabel extends Model
{
    protected $table = 'cp_labels';

    protected $guarded = [];

    public $timestamps = false;
}

class CpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string'], 'role' => ['sometimes', 'string', 'in:lead,member']];
    }
}

class CpNameOnlyRequest extends FormRequest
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

class CpTagPolicy
{
    public static bool $allowCreate = true;

    public function create(?object $user): bool
    {
        return self::$allowCreate;
    }
}

class CpProjectResource extends Resource
{
    protected static ?string $model = CpProject::class;

    protected static ?string $slug = 'cp-projects';

    protected static ?string $storeRequest = CpNameOnlyRequest::class;

    protected static ?string $updateRequest = CpNameOnlyRequest::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(CpProject::query())->columns([TextColumn::make('name')]);
    }
}

class CpTagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = CpRequest::class;

    protected static ?string $updateRequest = CpRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name'), TextColumn::make('pivot.role')]);
    }
}

class CpLabelsRelationManager extends CpTagsRelationManager
{
    protected static string $relationship = 'labels';
}

/** Declares no pivot column, so its create is the one it always was. */
class CpPlainTagsRelationManager extends CpTagsRelationManager
{
    protected static string $relationship = 'plainTags';

    protected static ?string $storeRequest = CpNameOnlyRequest::class;

    protected static ?string $updateRequest = CpNameOnlyRequest::class;
}

class CpFillableTagsRelationManager extends CpTagsRelationManager
{
    protected static string $relationship = 'fillableTags';
}

class CpHookedTagsRelationManager extends CpTagsRelationManager
{
    protected static string $relationship = 'hookedTags';

    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'role' => 'lead'];
    }
}

class CpDuplicateTagsRelationManager extends CpTagsRelationManager
{
    protected static string $relationship = 'duplicateTags';

    protected static bool $allowsDuplicates = true;
}

class CpFailingPivotTagsRelationManager extends CpTagsRelationManager
{
    protected static string $relationship = 'failingTags';

    public static function handlePivotCreation(BelongsToMany $relation, Model $child, array $pivotData): void
    {
        throw new RuntimeException('the pivot write failed');
    }
}

beforeEach(function (): void {
    Schema::create('cp_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('cp_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('cp_labels', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('cp_project_tag', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
        $table->string('role')->nullable();
    });
    Schema::create('cp_labelables', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('label_id');
        $table->morphs('labelable');
        $table->string('role')->nullable();
    });

    CpProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Zephyr']]);

    Route::get('/cp-projects/{record}/edit', fn (): string => '')->name('cp-projects.edit');
    CpProjectResource::routes();
    foreach ([CpTagsRelationManager::class, CpLabelsRelationManager::class, CpPlainTagsRelationManager::class, CpFillableTagsRelationManager::class, CpHookedTagsRelationManager::class, CpDuplicateTagsRelationManager::class, CpFailingPivotTagsRelationManager::class] as $manager) {
        $manager::routes(CpProjectResource::class);
    }

    CpTagPolicy::$allowCreate = true;
    $this->actingAs(new GenericUser(['id' => 1]));
});

/** @return array<string, mixed>|null */
function cpPivot(string $table = 'cp_project_tag'): ?array
{
    $row = DB::table($table)->first();

    return $row === null ? null : (array) $row;
}

it('writes the pivot field to the pivot row of a created BelongsToMany child', function (): void {
    $this->post('/cp-projects/1/tags', ['name' => 'Urgent', 'role' => 'lead'])->assertRedirect();

    $tag = CpTag::firstWhere('name', 'Urgent');

    expect($tag)->not->toBeNull()
        ->and(cpPivot())->toMatchArray(['project_id' => 1, 'tag_id' => $tag->id, 'role' => 'lead'])
        ->and(DB::table('cp_project_tag')->count())->toBe(1);
});

it('writes the pivot field to the pivot row of a created MorphToMany child, with its morph type', function (): void {
    $this->post('/cp-projects/1/labels', ['name' => 'Urgent', 'role' => 'member'])->assertRedirect();

    expect(cpPivot('cp_labelables'))->toMatchArray(['labelable_id' => 1, 'labelable_type' => CpProject::class, 'role' => 'member']);
});

it('writes the pivot field of a child whose model mass assignment would have dropped it silently', function (): void {
    $this->post('/cp-projects/1/fillable-tags', ['name' => 'Guarded', 'role' => 'lead'])->assertRedirect();

    expect(CpFillableTag::firstWhere('name', 'Guarded'))->not->toBeNull()
        ->and(cpPivot()['role'])->toBe('lead');
});

it('creates a child with no pivot value as it did, leaving the pivot column null', function (): void {
    $this->post('/cp-projects/1/tags', ['name' => 'Plain'])->assertRedirect();

    expect(cpPivot())->toMatchArray(['project_id' => 1, 'role' => null])
        ->and(CpTag::count())->toBe(1);
});

it('leaves a manager that declares no pivot column creating exactly as before', function (): void {
    $this->post('/cp-projects/1/plain-tags', ['name' => 'Plain'])->assertRedirect();

    expect(cpPivot())->toMatchArray(['project_id' => 1, 'role' => null])
        ->and(CpTag::firstWhere('name', 'Plain'))->not->toBeNull();
});

it('splits the pivot columns off what mutateFormDataBeforeCreate returned', function (): void {
    $this->post('/cp-projects/1/hooked-tags', ['name' => 'Hooked'])->assertRedirect();

    expect(cpPivot()['role'])->toBe('lead');
});

it('writes one pivot row for a created child under the duplicates regime', function (): void {
    $this->post('/cp-projects/1/duplicate-tags', ['name' => 'Twice', 'role' => 'lead'])->assertRedirect();

    expect(DB::table('cp_project_tag')->count())->toBe(1)
        ->and(cpPivot()['role'])->toBe('lead');
});

it('leaves no child behind when the pivot write fails', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->post('/cp-projects/1/failing-tags', ['name' => 'Ghost', 'role' => 'lead']))->toThrow(RuntimeException::class, 'the pivot write failed')
        ->and(CpTag::count())->toBe(0)
        ->and(DB::table('cp_project_tag')->count())->toBe(0);
});

it('answers 422 to a pivot value the request refuses, and writes nothing, beside a valid one', function (): void {
    $this->postJson('/cp-projects/1/tags', ['name' => 'Bad', 'role' => 'overlord'])->assertUnprocessable()->assertJsonValidationErrors(['role']);

    expect(CpTag::count())->toBe(0)->and(DB::table('cp_project_tag')->count())->toBe(0);

    $this->postJson('/cp-projects/1/tags', ['name' => 'Good', 'role' => 'lead'])->assertRedirect();
    expect(DB::table('cp_project_tag')->count())->toBe(1);
});

it('does not let a forged key in the payload reparent the child or set the pivot keys', function (): void {
    $this->post('/cp-projects/1/tags', ['name' => 'Forged', 'role' => 'lead', 'project_id' => 2, 'tag_id' => 99, 'id' => 77])->assertRedirect();

    $tag = CpTag::firstWhere('name', 'Forged');

    expect(cpPivot())->toMatchArray(['project_id' => 1, 'tag_id' => $tag->id])
        ->and($tag->id)->not->toBe(77);
});

it('answers 404 under an owner that does not exist and writes nothing, beside the owner that does', function (): void {
    $this->post('/cp-projects/9999/tags', ['name' => 'Orphan', 'role' => 'lead'])->assertNotFound();

    expect(CpTag::count())->toBe(0);

    $this->post('/cp-projects/2/tags', ['name' => 'Kept', 'role' => 'lead'])->assertRedirect();
    expect(cpPivot()['project_id'])->toBe(2);
});

it('asks the create policy before writing anything, pivot data included', function (): void {
    Gate::policy(CpTag::class, CpTagPolicy::class);
    CpTagPolicy::$allowCreate = false;

    $this->post('/cp-projects/1/tags', ['name' => 'Denied', 'role' => 'lead'])->assertForbidden();

    expect(CpTag::count())->toBe(0)->and(DB::table('cp_project_tag')->count())->toBe(0);

    CpTagPolicy::$allowCreate = true;
    $this->post('/cp-projects/1/tags', ['name' => 'Allowed', 'role' => 'lead'])->assertRedirect();
    expect(cpPivot()['role'])->toBe('lead');
});
