<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/*
 * ADR-0154: v5's breadcrumb trail, derived on the four resource pages and their nested parent
 * chain (resource crumb, record crumb, page crumb), sent as the reserved orielBreadcrumbs prop.
 */
class BcProject extends Model
{
    protected $table = 'bc_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<BcTask, $this> */
    public function bcTasks(): HasMany
    {
        return $this->hasMany(BcTask::class, 'project_id');
    }
}

class BcTask extends Model
{
    protected $table = 'bc_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<BcProject, $this> */
    public function bcProject(): BelongsTo
    {
        return $this->belongsTo(BcProject::class, 'project_id');
    }

    /** @return HasMany<BcNote, $this> */
    public function bcNotes(): HasMany
    {
        return $this->hasMany(BcNote::class, 'task_id');
    }
}

class BcNote extends Model
{
    protected $table = 'bc_notes';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<BcTask, $this> */
    public function bcTask(): BelongsTo
    {
        return $this->belongsTo(BcTask::class, 'task_id');
    }
}

class BcPolicy
{
    /** @var list<string> */
    public static array $refused = [];

    public function view(?object $user, Model $record): bool
    {
        return ! in_array('view', static::$refused, true);
    }

    public function update(?object $user, Model $record): bool
    {
        return ! in_array('update', static::$refused, true);
    }
}

class BcRequest extends FormRequest
{
    public function rules(): array
    {
        return ['name' => ['required']];
    }
}

class BcProjectResource extends Resource
{
    protected static ?string $model = BcProject::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = BcRequest::class;

    protected static ?string $updateRequest = BcRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

/** No view page, so the record crumb can only link to edit. */
class BcEditOnlyProjectResource extends BcProjectResource
{
    protected static ?string $slug = 'bc-edit-only';

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EditRecord::class];
    }
}

/** No record title, so the record crumb is left out. */
class BcUntitledProjectResource extends BcProjectResource
{
    protected static ?string $slug = 'bc-untitled';

    protected static ?string $recordTitleAttribute = null;
}

class BcTaskResource extends BcProjectResource
{
    protected static ?string $model = BcTask::class;

    protected static ?string $parentResource = BcProjectResource::class;

    protected static ?string $slug = 'bc-tasks';
}

/** Nested under a parent with no record title, whose crumb falls back to its model label. */
class BcUntitledTaskResource extends BcTaskResource
{
    protected static ?string $parentResource = BcUntitledProjectResource::class;

    protected static ?string $slug = 'bc-untitled-tasks';
}

/** Two levels deep: a note of a task of a project. */
class BcNoteResource extends BcProjectResource
{
    protected static ?string $model = BcNote::class;

    protected static ?string $parentResource = BcTaskResource::class;

    protected static ?string $slug = 'bc-notes';
}

class BcPlainPage extends Page
{
    protected function content(): array
    {
        return [Text::make('plain')];
    }
}

/** @return list<array{label: string, url?: string}> */
function bcTrail(mixed $test, string $uri): array
{
    return $test->get($uri, ['X-Inertia' => 'true'])->assertOk()->json('props.orielBreadcrumbs');
}

beforeEach(function (): void {
    Schema::create('bc_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('bc_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('name');
    });
    Schema::create('bc_notes', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('task_id');
        $table->string('name');
    });

    BcProject::query()->create(['id' => 1, 'name' => 'Apollo']);
    BcTask::query()->create(['id' => 5, 'project_id' => 1, 'name' => 'Write docs']);
    BcNote::query()->create(['id' => 7, 'task_id' => 5, 'name' => 'Cite the ADR']);

    BcPolicy::$refused = [];
    Gate::policy(BcProject::class, BcPolicy::class);

    BcProjectResource::routes();
    BcEditOnlyProjectResource::routes();
    BcUntitledProjectResource::routes();
    BcTaskResource::routes();
    BcUntitledTaskResource::routes();
    BcNoteResource::routes();
    Page::route('bc-plain', BcPlainPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('bc_notes');
    Schema::dropIfExists('bc_tasks');
    Schema::dropIfExists('bc_projects');
});

it('sends an empty trail for a plain page', function (): void {
    expect(bcTrail($this, '/bc-plain'))->toBe([]);
});

it('derives the list and create trails', function (string $uri, string $crumb): void {
    expect(bcTrail($this, $uri))->toBe([
        ['label' => 'Bc Projects', 'url' => '/bc-projects'],
        ['label' => $crumb],
    ]);
})->with([
    'list' => ['/bc-projects', 'List'],
    'create' => ['/bc-projects/create', 'Create'],
]);

it('links the record crumb to the view page on edit and view', function (string $uri, string $crumb): void {
    expect(bcTrail($this, $uri))->toBe([
        ['label' => 'Bc Projects', 'url' => '/bc-projects'],
        ['label' => 'Apollo', 'url' => '/bc-projects/1'],
        ['label' => $crumb],
    ]);
})->with([
    'edit' => ['/bc-projects/1/edit', 'Edit'],
    'view' => ['/bc-projects/1', 'View'],
]);

it('links the record crumb to the edit page when the resource declares no view page', function (): void {
    expect(bcTrail($this, '/bc-edit-only/1/edit')[1])->toBe(['label' => 'Apollo', 'url' => '/bc-edit-only/1/edit']);
});

it('links the record crumb to the edit page when view is refused, and to nothing when update is too', function (): void {
    BcPolicy::$refused = ['view'];

    expect(bcTrail($this, '/bc-projects/1')[1])->toBe(['label' => 'Apollo', 'url' => '/bc-projects/1/edit']);

    BcPolicy::$refused = ['view', 'update'];

    expect(bcTrail($this, '/bc-projects/1')[1])->toBe(['label' => 'Apollo']);
});

it('leaves the record crumb out for a resource with no record title', function (): void {
    expect(bcTrail($this, '/bc-untitled/1/edit'))->toBe([
        ['label' => 'Bc Projects', 'url' => '/bc-untitled'],
        ['label' => 'Edit'],
    ]);
});

it('starts a nested child\'s trail with its parent chain', function (): void {
    expect(bcTrail($this, '/bc-projects/1/bc-tasks/5/edit'))->toBe([
        ['label' => 'Bc Projects', 'url' => '/bc-projects'],
        ['label' => 'Apollo', 'url' => '/bc-projects/1'],
        ['label' => 'Bc Tasks', 'url' => '/bc-projects/1/bc-tasks'],
        ['label' => 'Write docs', 'url' => '/bc-projects/1/bc-tasks/5'],
        ['label' => 'Edit'],
    ]);
});

it('starts a child two levels deep with its whole parent chain, outermost first', function (): void {
    expect(bcTrail($this, '/bc-projects/1/bc-tasks/5/bc-notes/7/edit'))->toBe([
        ['label' => 'Bc Projects', 'url' => '/bc-projects'],
        ['label' => 'Apollo', 'url' => '/bc-projects/1'],
        ['label' => 'Bc Tasks', 'url' => '/bc-projects/1/bc-tasks'],
        ['label' => 'Write docs', 'url' => '/bc-projects/1/bc-tasks/5'],
        ['label' => 'Bc Notes', 'url' => '/bc-projects/1/bc-tasks/5/bc-notes'],
        ['label' => 'Cite the ADR', 'url' => '/bc-projects/1/bc-tasks/5/bc-notes/7'],
        ['label' => 'Edit'],
    ]);
});

it('names an ancestor with no record title by its model label', function (): void {
    expect(bcTrail($this, '/bc-untitled/1/bc-untitled-tasks')[1])->toBe(['label' => 'Bc Project', 'url' => '/bc-untitled/1']);
});

it('translates the page crumbs under the resources chrome keys', function (): void {
    app('translator')->addLines(['resources.breadcrumb_list' => 'Liste'], 'fr', 'oriel');
    app()->setLocale('fr');

    expect(bcTrail($this, '/bc-projects')[1])->toBe(['label' => 'Liste']);
});
