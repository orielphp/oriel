<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * A manager's row write routes honour what the row draws (ADR-0162 member 2): a forged request
 * for a row whose action is hidden or disabled for it is refused, as v5's mountAction() refuses
 * such an action, beside the policy the routes already asked.
 */
class DwProject extends Model
{
    protected $table = 'dw_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<DwTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(DwTask::class, 'project_id');
    }
}

class DwTask extends Model
{
    protected $table = 'dw_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class DwRequest extends FormRequest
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

class DwProjectResource extends Resource
{
    protected static ?string $model = DwProject::class;

    protected static ?string $slug = 'dw-projects';

    public static function table(Table $table): Table
    {
        return $table->query(DwProject::query())->columns([TextColumn::make('name')]);
    }
}

class DwTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = DwRequest::class;

    protected static ?string $updateRequest = DwRequest::class;

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('title')])->recordActions([
            static::editAction(DwProjectResource::class, $owner)->disabled(fn (DwTask $record): bool => $record->title === 'Locked'),
            ActionGroup::make([
                static::deleteAction(DwProjectResource::class, $owner)->hidden(fn (DwTask $record): bool => $record->title === 'Kept'),
                static::dissociateAction(DwProjectResource::class, $owner),
            ])->key('more')->hidden(fn (DwTask $record): bool => $record->title === 'Sealed'),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

beforeEach(function (): void {
    Schema::create('dw_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('dw_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });

    DwProject::insert(['id' => 1, 'name' => 'Apollo']);
    DwTask::insert([
        ['id' => 1, 'project_id' => 1, 'title' => 'Open'],
        ['id' => 2, 'project_id' => 1, 'title' => 'Locked'],
        ['id' => 3, 'project_id' => 1, 'title' => 'Kept'],
        ['id' => 4, 'project_id' => 1, 'title' => 'Sealed'],
    ]);

    Route::get('/dw-projects/{record}/edit', fn (): string => '')->name('dw-projects.edit');
    DwTasksRelationManager::routes(DwProjectResource::class);
});

it('refuses an update for a row whose edit action is drawn disabled, and saves an enabled one', function (): void {
    $this->put('/dw-projects/1/tasks/2', ['title' => 'Forged'])->assertForbidden();
    $this->put('/dw-projects/1/tasks/1', ['title' => 'Renamed'])->assertRedirect();

    expect(DwTask::pluck('title', 'id')->only([1, 2])->all())->toBe([1 => 'Renamed', 2 => 'Locked']);
});

it('refuses a delete for a row whose delete action is hidden for it, or whose group is', function (): void {
    $this->delete('/dw-projects/1/tasks/3')->assertForbidden();
    $this->delete('/dw-projects/1/tasks/4')->assertForbidden();
    $this->delete('/dw-projects/1/tasks/4/dissociate')->assertForbidden();
    $this->delete('/dw-projects/1/tasks/1')->assertRedirect();

    expect(DwTask::pluck('id')->all())->toBe([2, 3, 4]);
});
