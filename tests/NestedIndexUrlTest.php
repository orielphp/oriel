<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's CanGenerateUrls::getIndexUrl(): getUrl() with no page name, on a nested resource, answers
 * the parent's relation surface rather than the child's own index, which is a page the child
 * names (`page('tasks')`), else the parent's view, edit and index pages in that order.
 */
class NiProject extends Model
{
    protected $table = 'ni_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<NiTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(NiTask::class, 'project_id');
    }
}

class NiTask extends Model
{
    protected $table = 'ni_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<NiProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(NiProject::class, 'project_id');
    }
}

class NiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}

class NiTasksPage extends ManageRelatedRecords
{
    protected static string $relationship = 'tasks';
}

/** @var list<string> the pages the parent declares, set per test */
class NiProjectResource extends Resource
{
    public static array $pages = ['index', 'view', 'edit'];

    protected static ?string $model = NiProject::class;

    protected static ?string $slug = 'ni-projects';

    protected static ?string $storeRequest = NiRequest::class;

    protected static ?string $updateRequest = NiRequest::class;

    public static function table(Table $table): Table
    {
        return $table->query(NiProject::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        $all = ['index' => ListRecords::class, 'create' => CreateRecord::class, 'view' => ViewRecord::class, 'edit' => EditRecord::class, 'tasks' => NiTasksPage::class];

        return array_intersect_key($all, array_flip(['create', ...static::$pages]));
    }
}

class NiTaskResource extends Resource
{
    public static ?string $page = null;

    protected static ?string $model = NiTask::class;

    protected static ?string $slug = 'ni-tasks';

    protected static ?string $parentResource = NiProjectResource::class;

    protected static ?string $parentRelationship = 'tasks';

    protected static ?string $inverseRelationship = 'project';

    protected static ?string $storeRequest = NiRequest::class;

    protected static ?string $updateRequest = NiRequest::class;

    public static function table(Table $table): Table
    {
        return $table->query(NiTask::query())->columns([TextColumn::make('title')]);
    }

    public static function getParentPageName(): ?string
    {
        return self::$page;
    }
}

beforeEach(function (): void {
    Schema::create('ni_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('ni_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });
    NiProject::insert([['id' => 1, 'name' => 'Apollo']]);
    NiProjectResource::$pages = ['index', 'view', 'edit', 'tasks'];
    NiTaskResource::$page = null;
    NiProjectResource::routes();
    NiTaskResource::routes();
});

it('answers the parent\'s view page, naming the relation, for a nested resource asked for no page', function (): void {
    NiProjectResource::$pages = ['index', 'view', 'edit'];

    expect(NiTaskResource::getUrl(parameters: ['project' => 1]))->toBe('/ni-projects/1?relation=tasks')
        ->and(NiTaskResource::getIndexUrl(['project' => 1]))->toBe('/ni-projects/1?relation=tasks')
        ->and(NiTaskResource::getUrl('index', ['project' => 1]))->toBe('/ni-projects/1/ni-tasks');
});

it('prefers the page the resource names, then falls to the parent\'s edit and index pages', function (): void {
    NiTaskResource::$page = 'tasks';

    expect(NiTaskResource::getUrl(parameters: ['project' => 1]))->toBe('/ni-projects/1/tasks');

    // A name the parent does not declare is skipped, as v5's hasPage() check does.
    NiTaskResource::$page = 'nothing';
    NiProjectResource::$pages = ['index', 'edit'];

    expect(NiTaskResource::getUrl(parameters: ['project' => 1]))->toBe('/ni-projects/1/edit?relation=tasks');

    NiProjectResource::$pages = ['index'];

    expect(NiTaskResource::getUrl(parameters: ['project' => 1]))->toBe('/ni-projects');

    NiProjectResource::$pages = [];

    expect(NiTaskResource::getUrl(parameters: ['project' => 1]))->toBe('/ni-projects/1/ni-tasks');
});

it('leaves a resource that is not nested on its own index', function (): void {
    expect(NiProjectResource::getUrl())->toBe('/ni-projects')
        ->and(NiProjectResource::getIndexUrl())->toBe('/ni-projects');
});
