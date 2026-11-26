<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The row write routes member 2 of ADR-0162 gates beside update and delete: restore, force delete, dissociate and detach each refuse a forged request for a row whose action is drawn hidden or disabled, beside a drawn row the route still serves.
 */
class DrProject extends Model
{
    protected $table = 'dr_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<DrTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(DrTask::class, 'project_id');
    }

    /** @return BelongsToMany<DrTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(DrTag::class, 'dr_project_tag', 'project_id', 'tag_id');
    }
}

class DrTask extends Model
{
    use SoftDeletes;

    protected $table = 'dr_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class DrTag extends Model
{
    protected $table = 'dr_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class DrProjectResource extends Resource
{
    protected static ?string $model = DrProject::class;

    protected static ?string $slug = 'dr-projects';

    public static function table(Table $table): Table
    {
        return $table->query(DrProject::query())->columns([TextColumn::make('name')]);
    }
}

class DrTasksManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('title')])->recordActions([
            static::restoreAction(DrProjectResource::class, $owner)->hidden(fn (DrTask $record): bool => $record->title === 'Kept'),
            static::forceDeleteAction(DrProjectResource::class, $owner)->disabled(fn (DrTask $record): bool => $record->title === 'Kept'),
            static::dissociateAction(DrProjectResource::class, $owner)->hidden(fn (DrTask $record): bool => $record->title === 'Kept'),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

class DrTagsManager extends RelationManager
{
    protected static string $relationship = 'tags';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')])->recordActions([
            static::detachAction(DrProjectResource::class, $this->getOwnerRecord())->hidden(fn (DrTag $record): bool => $record->name === 'Kept'),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('dr_projects', fn (Blueprint $t) => [$t->id(), $t->string('name')]);
    Schema::create('dr_tasks', fn (Blueprint $t) => [$t->id(), $t->foreignId('project_id')->nullable(), $t->string('title'), $t->softDeletes()]);
    Schema::create('dr_tags', fn (Blueprint $t) => [$t->id(), $t->string('name')]);
    Schema::create('dr_project_tag', fn (Blueprint $t) => [$t->foreignId('project_id'), $t->foreignId('tag_id')]);

    DrProject::insert(['id' => 1, 'name' => 'A']);
    DrTask::insert([['id' => 1, 'project_id' => 1, 'title' => 'Open', 'deleted_at' => now()], ['id' => 2, 'project_id' => 1, 'title' => 'Kept', 'deleted_at' => now()], ['id' => 3, 'project_id' => 1, 'title' => 'Kept', 'deleted_at' => null], ['id' => 4, 'project_id' => 1, 'title' => 'Open', 'deleted_at' => null]]);
    DrTag::insert([['id' => 1, 'name' => 'Open'], ['id' => 2, 'name' => 'Kept']]);
    DrProject::find(1)->tags()->attach([1, 2]);

    Route::get('/dr-projects/{record}/edit', fn (): string => '')->name('dr-projects.edit');
    DrTasksManager::routes(DrProjectResource::class, except: ['store', 'update']);
    DrTagsManager::routes(DrProjectResource::class, except: ['store', 'update']);
});

it('refuses a restore for a row whose restore action is hidden for it, and restores a drawn one', function (): void {
    $this->put('/dr-projects/1/tasks/2/restore')->assertForbidden();
    $this->put('/dr-projects/1/tasks/1/restore')->assertRedirect();
    expect(DrTask::pluck('id')->all())->toBe([1, 3, 4]);
});

it('refuses a force delete for a row whose force delete action is disabled for it, and removes a drawn one', function (): void {
    $this->delete('/dr-projects/1/tasks/2/force')->assertForbidden();
    $this->delete('/dr-projects/1/tasks/1/force')->assertRedirect();
    expect(DrTask::withTrashed()->pluck('id')->all())->toBe([2, 3, 4]);
});

it('refuses a dissociate for a row whose dissociate action is hidden for it, and dissociates a drawn one', function (): void {
    $this->delete('/dr-projects/1/tasks/3/dissociate')->assertForbidden();
    $this->delete('/dr-projects/1/tasks/4/dissociate')->assertRedirect();
    expect(DrTask::withTrashed()->whereNull('project_id')->pluck('id')->all())->toBe([4]);
});

it('refuses a detach for a row whose detach action is hidden for it, and detaches a drawn one', function (): void {
    $this->delete('/dr-projects/1/tags/2/detach')->assertForbidden();
    $this->delete('/dr-projects/1/tags/1/detach')->assertRedirect();
    expect(DrProject::find(1)->tags()->pluck('dr_tags.id')->all())->toBe([2]);
});
