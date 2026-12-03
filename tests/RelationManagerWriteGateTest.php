<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A manager's write routes name no page, so which pages may write is decided by the resource
 * (D8, 2026-12-02): they refuse (403, before anything is written) unless the resource declares an
 * edit page, or a related records page naming the manager, or the manager opts in for a custom
 * page it is drawn on. v5 gets the same answer from the Livewire snapshot: a manager drawn on a
 * ViewRecord page is read only (RelationManager::isReadOnly(), `$this->pageClass` a ViewRecord).
 */
class WgProject extends Model
{
    protected $table = 'wg_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<WgTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(WgTask::class, 'project_id');
    }

    /** @return BelongsToMany<WgTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(WgTag::class, 'wg_project_tag', 'project_id', 'tag_id');
    }
}

class WgTask extends Model
{
    use SoftDeletes;

    protected $table = 'wg_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class WgTag extends Model
{
    protected $table = 'wg_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class WgRequest extends FormRequest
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

abstract class WgCustomPage extends Page {}

class WgTasksPage extends ManageRelatedRecords
{
    protected static string $relationManager = WgTasksManager::class;
}

abstract class WgResource extends Resource
{
    protected static ?string $model = WgProject::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(WgProject::query())->columns([TextColumn::make('name')]);
    }
}

class WgViewOnlyResource extends WgResource
{
    protected static ?string $slug = 'wg-view';

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'view' => ViewRecord::class, 'notes' => WgCustomPage::class];
    }
}

class WgIndexOnlyResource extends WgResource
{
    protected static ?string $slug = 'wg-index';

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

class WgEditResource extends WgResource
{
    protected static ?string $slug = 'wg-edit';
}

class WgManageResource extends WgResource
{
    protected static ?string $slug = 'wg-manage';

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'view' => ViewRecord::class, 'tasks' => WgTasksPage::class];
    }
}

class WgTasksManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $storeRequest = WgRequest::class;

    protected static ?string $updateRequest = WgRequest::class;

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

class WgTagsManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = WgRequest::class;

    protected static ?string $updateRequest = WgRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

/** The same manager, opted in for a custom page it is drawn on. */
class WgOptInManager extends WgTasksManager
{
    protected static bool $writableOnAnyPage = true;
}

beforeEach(function (): void {
    Schema::create('wg_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('wg_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
        $table->softDeletes();
    });
    Schema::create('wg_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Schema::create('wg_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });

    WgProject::insert([['id' => 1, 'name' => 'Apollo']]);
    WgTask::insert([
        ['id' => 10, 'project_id' => 1, 'title' => 'Live', 'deleted_at' => null],
        ['id' => 11, 'project_id' => 1, 'title' => 'Trashed', 'deleted_at' => '2026-01-01 00:00:00'],
        ['id' => 12, 'project_id' => null, 'title' => 'Free', 'deleted_at' => null],
    ]);
    WgTag::insert([['id' => 1, 'title' => 'One'], ['id' => 2, 'title' => 'Two']]);
    DB::table('wg_project_tag')->insert(['project_id' => 1, 'tag_id' => 1]);

    foreach (['wg-view' => ['index', 'view', 'notes'], 'wg-index' => ['index'], 'wg-edit' => ['index', 'view', 'edit'], 'wg-manage' => ['index', 'view', 'tasks']] as $slug => $pages) {
        foreach ($pages as $page) {
            Route::get($page === 'index' ? "/{$slug}" : "/{$slug}/{record}".($page === 'view' ? '' : "/{$page}"), fn (): string => '')->name("{$slug}.{$page}");
        }
    }

    WgTasksManager::routes(WgViewOnlyResource::class);
    WgTagsManager::routes(WgViewOnlyResource::class);
    WgTasksManager::routes(WgEditResource::class);
    WgTagsManager::routes(WgEditResource::class);
    WgTasksManager::routes(WgManageResource::class);
    WgTagsManager::routes(WgManageResource::class);
    WgOptInManager::routes(WgManageResource::class, 'wg-optin');
    WgOptInManager::routes(WgViewOnlyResource::class, 'wg-view-optin');
});

/** @return array<string, array{string, string, array<string, mixed>}> every write route, under a resource's slug */
function wgWrites(string $base): array
{
    $bulk = ['mode' => 'explicit', 'records' => ['10']];

    return [
        'store' => ['post', "/{$base}/1/tasks", ['title' => 'New']],
        'update' => ['put', "/{$base}/1/tasks/10", ['title' => 'Renamed']],
        'destroy' => ['delete', "/{$base}/1/tasks/10", []],
        'bulk destroy' => ['post', "/{$base}/1/tasks/bulk-destroy", $bulk],
        'restore' => ['put', "/{$base}/1/tasks/11/restore", []],
        'force delete' => ['delete', "/{$base}/1/tasks/11/force", []],
        'bulk restore' => ['put', "/{$base}/1/tasks/bulk-restore", ['mode' => 'explicit', 'records' => ['11']]],
        'bulk force delete' => ['delete', "/{$base}/1/tasks/bulk-force-delete", ['mode' => 'explicit', 'records' => ['11']]],
        'associate' => ['post', "/{$base}/1/tasks/associate", ['recordId' => '12']],
        'dissociate' => ['delete', "/{$base}/1/tasks/10/dissociate", []],
        'bulk dissociate' => ['post', "/{$base}/1/tasks/bulk-dissociate", $bulk],
        'attach' => ['post', "/{$base}/1/tags/attach", ['recordId' => '2']],
        'detach' => ['delete', "/{$base}/1/tags/1/detach", []],
        'bulk detach' => ['post', "/{$base}/1/tags/bulk-detach", ['mode' => 'explicit', 'records' => ['1']]],
    ];
}

/** @return array<string, list<string>> */
function wgSnapshot(): array
{
    return [
        'tasks' => DB::table('wg_tasks')->orderBy('id')->get()->map(fn ($r): string => json_encode($r))->all(),
        'pivot' => DB::table('wg_project_tag')->get()->map(fn ($r): string => json_encode($r))->all(),
    ];
}

it('refuses every write route of a manager on a resource with a view page and no edit page, and writes nothing', function (string $method, string $url, array $payload): void {
    $before = wgSnapshot();

    $this->json($method, $url, $payload)->assertForbidden();

    expect(wgSnapshot())->toBe($before);
})->with(wgWrites('wg-view'));

it('answers every write route as before on a resource with an edit page, the positive control', function (string $method, string $url, array $payload): void {
    $this->json($method, $url, $payload)->assertRedirect('/wg-edit/1/edit');
})->with(wgWrites('wg-edit'));

it('still answers the reads of a manager on a view only resource, but not its picker, which feeds a refused write', function (): void {
    $this->getJson('/wg-view/1/tasks/10')->assertOk();
    $this->getJson('/wg-view/1/tasks/associatable')->assertForbidden();
    $this->getJson('/wg-edit/1/tasks/associatable')->assertOk();
});

it('writes through a manager a related records page names, and redirects back to that page', function (): void {
    $this->post('/wg-manage/1/tasks', ['title' => 'New'], ['referer' => 'http://localhost/wg-manage/1/tasks'])
        ->assertRedirect('/wg-manage/1/tasks');

    expect(DB::table('wg_tasks')->where('title', 'New')->exists())->toBeTrue();
});

it('refuses a manager a related records page does not name, on that resource', function (): void {
    $before = wgSnapshot();

    $this->post('/wg-manage/1/tags/attach', ['recordId' => '2'])->assertForbidden();

    expect(wgSnapshot())->toBe($before);
});

it('writes through a manager that opts in on a view only resource, and redirects to the page it came from instead of a 500', function (): void {
    $this->post('/wg-view-optin/1/tasks', ['title' => 'New'], ['referer' => 'http://localhost/wg-view/1/notes'])
        ->assertRedirect('/wg-view/1/notes');
    $this->delete('/wg-view-optin/1/tasks/10')->assertRedirect('/wg-view/1');

    expect(DB::table('wg_tasks')->where('title', 'New')->exists())->toBeTrue()
        ->and(DB::table('wg_tasks')->where('id', 10)->whereNotNull('deleted_at')->exists())->toBeTrue();
});

it('falls back from the edit page to the view page, then to the index', function (): void {
    $project = WgProject::find(1);

    expect(WgTasksManager::getRedirectUrl(WgEditResource::class, $project))->toBe('/wg-edit/1/edit')
        ->and(WgOptInManager::getRedirectUrl(WgViewOnlyResource::class, $project))->toBe('/wg-view/1')
        ->and(WgOptInManager::getRedirectUrl(WgIndexOnlyResource::class, $project))->toBe('/wg-index');
});
