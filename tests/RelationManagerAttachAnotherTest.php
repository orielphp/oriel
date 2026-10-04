<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * Attach another and associate another, v5's second footer submit: opt in, a gray footer button
 * that submits the picker to the same route with `another` in its sealed arguments, keeps the
 * modal open and resets it. Off by default so an existing modal draws as it did.
 */
class AaProject extends Model
{
    protected $table = 'aa_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsToMany<AaTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(AaTag::class, 'aa_project_tag', 'project_id', 'tag_id');
    }

    /** @return HasMany<AaTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(AaTask::class, 'project_id');
    }
}

class AaTag extends Model
{
    protected $table = 'aa_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class AaTask extends Model
{
    protected $table = 'aa_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class AaProjectResource extends Resource
{
    protected static ?string $model = AaProject::class;

    protected static ?string $slug = 'aa-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(AaProject::query())->columns([TextColumn::make('id')]);
    }
}

class AaTagsManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static ?string $storeRequest = AaRequest::class;

    protected static ?string $updateRequest = AaRequest::class;

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table;
    }
}

class AaTasksManager extends AaTagsManager
{
    protected static string $relationship = 'tasks';
}

class AaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['title' => ['required']];
    }
}

beforeEach(function (): void {
    Schema::create('aa_projects', fn (Blueprint $t) => $t->id());
    Schema::create('aa_tags', function (Blueprint $t): void {
        $t->id();
        $t->string('title');
    });
    Schema::create('aa_tasks', function (Blueprint $t): void {
        $t->id();
        $t->foreignId('project_id')->nullable();
        $t->string('title');
    });
    Schema::create('aa_project_tag', function (Blueprint $t): void {
        $t->foreignId('project_id');
        $t->foreignId('tag_id');
    });

    AaProject::insert([['id' => 1]]);
    Route::get('/aa-projects/{record}/edit', fn (): string => '')->name('aa-projects.edit');
    AaTagsManager::routes(AaProjectResource::class);
    AaTasksManager::routes(AaProjectResource::class);
});

it('hides the second submit when another is false, as v5\'s attachAnother(false) does', function (string $manager, string $factory): void {
    $node = $manager::$factory(AaProjectResource::class, AaProject::find(1), another: false)->toNode();

    expect($node['slots'] ?? [])->not->toHaveKey('modal-footer-actions');
})->with([
    'attach' => [AaTagsManager::class, 'attachAction'],
    'associate' => [AaTasksManager::class, 'associateAction'],
]);

it('draws the second submit on attach and associate by default, as v5 does', function (string $manager, string $factory, string $key, string $label): void {
    $action = $manager::$factory(AaProjectResource::class, AaProject::find(1));
    $node = $action->toNode();
    $footer = $node['slots']['modal-footer-actions'][0];

    expect($footer['key'])->toBe($key)
        ->and($footer['props'])->toMatchArray(['label' => $label, 'color' => 'gray', 'submitsModal' => true, 'keepsModalOpen' => true])
        ->and($action->argumentsFromRequest(Request::create('/', 'POST', [SealedArguments::REQUEST_KEY => $footer['props']['arguments']])))->toBe(['another' => true]);
})->with([
    'attach' => [AaTagsManager::class, 'attachAction', 'attachAnother', 'Attach & attach another'],
    'associate' => [AaTasksManager::class, 'associateAction', 'associateAnother', 'Associate & associate another'],
]);
