<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/*
 * v5's action lifecycle hooks, run wherever Oriel runs the action: the manager's create, edit,
 * delete and bulk delete presets, the resource's delete preset and a closure writing form state.
 * Order, halt (the modal stays open), cancel (it closes), a notification sent before halting, the
 * transaction a halt may roll back, and authorization before any hook.
 */

class AlhProject extends Model
{
    protected $table = 'alh_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<AlhTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(AlhTask::class, 'project_id');
    }

    /** @return BelongsToMany<AlhTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(AlhTag::class, 'alh_project_tag', 'project_id', 'tag_id');
    }
}

class AlhTag extends Model
{
    protected $table = 'alh_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class AlhTask extends Model
{
    protected $table = 'alh_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class AlhRequest extends FormRequest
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

final class AlhHooks
{
    /** @var list<string> */
    public static array $log = [];

    /** @var array<string, Closure> */
    public static array $on = [];

    public static function hook(string $name): Closure
    {
        return static function (Action $action, ?array $data = null, mixed $record = null, mixed $records = null) use ($name): void {
            AlhHooks::$log[] = $name.($data === null ? '' : ':'.($data['title'] ?? '')).($record instanceof Model ? '#'.$record->getKey() : '').($records instanceof EloquentCollection ? '*'.$records->count() : '');

            if (isset(AlhHooks::$on[$name])) {
                (AlhHooks::$on[$name])($action);
            }
        };
    }

    public static function hooked(Action $action): Action
    {
        foreach (['beforeFormFilled', 'afterFormFilled', 'beforeFormValidated', 'afterFormValidated', 'before', 'after'] as $hook) {
            $action->{$hook}(self::hook($hook));
        }

        return $action;
    }
}

class AlhProjectResource extends Resource
{
    protected static ?string $model = AlhProject::class;

    protected static ?string $slug = 'alh-projects';

    protected static ?string $updateRequest = AlhRequest::class;

    public static function table(Table $table): Table
    {
        return $table->query(AlhProject::query())->columns([TextColumn::make('name')])->recordActions([
            AlhHooks::hooked(static::deleteAction()),
        ]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => AlhListProjects::class, 'edit' => AlhEditProject::class];
    }
}

class AlhListProjects extends ListRecords
{
    protected static string $resource = AlhProjectResource::class;
}

class AlhEditProject extends EditRecord
{
    protected static string $resource = AlhProjectResource::class;
}

class AlhTasksRelationManager extends RelationManager
{
    protected static ?bool $isLazyLoaded = false;

    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = AlhRequest::class;

    protected static ?string $updateRequest = AlhRequest::class;

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('title')])
            ->recordActions([
                AlhHooks::hooked(static::editAction(AlhProjectResource::class, $owner)),
                AlhHooks::hooked(static::deleteAction(AlhProjectResource::class, $owner)),
                AlhHooks::hooked(static::dissociateAction(AlhProjectResource::class, $owner)),
            ])
            ->headerActions([
                AlhHooks::hooked(static::createAction(AlhProjectResource::class, $owner)),
                AlhHooks::hooked(static::associateAction(AlhProjectResource::class, $owner)),
            ])
            ->toolbarActions([
                AlhHooks::hooked(static::deleteBulkAction(AlhProjectResource::class, $owner)),
                AlhHooks::hooked(static::dissociateBulkAction(AlhProjectResource::class, $owner)),
            ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

class AlhTagsRelationManager extends RelationManager
{
    protected static ?bool $isLazyLoaded = false;

    protected static string $relationship = 'tags';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->columns([TextColumn::make('name')])
            ->headerActions([AlhHooks::hooked(static::attachAction(AlhProjectResource::class, $owner))])
            ->recordActions([AlhHooks::hooked(static::detachAction(AlhProjectResource::class, $owner))])
            ->toolbarActions([AlhHooks::hooked(static::detachBulkAction(AlhProjectResource::class, $owner))]);
    }
}

class AlhTaskPolicy
{
    public function update(mixed $user, AlhTask $task): bool
    {
        return false;
    }

    public function delete(mixed $user, AlhTask $task): bool
    {
        return false;
    }
}

class AlhFormPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/alh/orders')->key('order')->schema([
                Section::make('Order')
                    ->afterHeader([
                        AlhHooks::hooked(Action::make('Reset')->action(function (Set $set): void {
                            AlhHooks::$log[] = 'action';
                            $set('note', 'reset');
                        })),
                    ])
                    ->schema([TextInput::make('note')]),
            ]),
        ];
    }
}

beforeEach(function (): void {
    AlhHooks::$log = [];
    AlhHooks::$on = [];

    Schema::create('alh_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('alh_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });

    AlhProject::insert([['id' => 1, 'name' => 'Apollo'], ['id' => 2, 'name' => 'Gemini']]);
    Schema::create('alh_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('alh_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });

    AlhTask::insert([['id' => 1, 'project_id' => 1, 'title' => 'Open'], ['id' => 2, 'project_id' => 1, 'title' => 'Second']]);
    AlhTag::insert([['id' => 1, 'name' => 'Red'], ['id' => 2, 'name' => 'Blue']]);

    AlhProjectResource::routes();
    AlhTasksRelationManager::routes(AlhProjectResource::class);
    AlhTagsRelationManager::routes(AlhProjectResource::class, except: ['store', 'update']);
    Page::route('alh', AlhFormPage::class);
});

/** @return list<string> */
function alhNotificationTitles(): array
{
    return array_column(session()->get(Notification::FLASH_KEY, []), 'title');
}

it('runs the create preset\'s hooks in v5\'s order around the validated write', function (): void {
    $this->post('/alh-projects/1/tasks', ['title' => 'New'])->assertRedirect();

    expect(AlhHooks::$log)->toBe(['beforeFormValidated', 'afterFormValidated:New', 'before:New', 'after:New'])
        ->and(AlhTask::where('title', 'New')->exists())->toBeTrue();
});

it('runs only beforeFormValidated when the validation fails', function (): void {
    $this->post('/alh-projects/1/tasks', ['title' => ''])->assertSessionHasErrors('title');

    expect(AlhHooks::$log)->toBe(['beforeFormValidated'])
        ->and(AlhTask::count())->toBe(2);
});

it('halts the edit preset in before(): nothing is written, the notification sent before halting stands and the modal is told to stay open', function (): void {
    AlhHooks::$on['before'] = static function (Action $action): void {
        Notification::make()->title('Cannot save')->danger()->send();
        $action->halt();
    };

    $this->from('/alh-projects/1/edit')->put('/alh-projects/1/tasks/1', ['title' => 'Renamed'])->assertRedirect('/alh-projects/1/edit');

    expect(AlhTask::find(1)?->title)->toBe('Open')
        ->and(AlhHooks::$log)->toBe(['beforeFormValidated#1', 'afterFormValidated:Renamed#1', 'before:Renamed#1'])
        ->and(alhNotificationTitles())->toBe(['Cannot save'])
        ->and(session()->get(ActionLifecycle::HALTED_FLASH_KEY))->toBeTrue();
});

it('cancels the edit preset: nothing is written, no success notification, and the modal closes', function (): void {
    AlhHooks::$on['before'] = static fn (Action $action) => $action->cancel();

    $this->from('/alh-projects/1/edit')->put('/alh-projects/1/tasks/1', ['title' => 'Renamed'])->assertRedirect('/alh-projects/1/edit');

    expect(AlhTask::find(1)?->title)->toBe('Open')
        ->and(alhNotificationTitles())->toBe([])
        ->and(session()->has(ActionLifecycle::HALTED_FLASH_KEY))->toBeFalse();
});

it('keeps the write a halt in after() stops, and rolls it back when the halt asks', function (): void {
    AlhHooks::$on['after'] = static fn (Action $action) => $action->halt();
    $this->put('/alh-projects/1/tasks/1', ['title' => 'Kept']);

    AlhHooks::$on['after'] = static fn (Action $action) => $action->halt(shouldRollBackDatabaseTransaction: true);
    $this->put('/alh-projects/1/tasks/2', ['title' => 'Rolled']);

    expect(AlhTask::pluck('title', 'id')->all())->toBe([1 => 'Kept', 2 => 'Second']);
});

it('shares the halt to the next response, and nothing after an ordinary save', function (): void {
    $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

    $this->put('/alh-projects/1/tasks/1', ['title' => 'Saved']);
    expect($this->get('/alh', $inertia)->json('props.oriel'))->not->toHaveKey('halted');

    AlhHooks::$on['before'] = static fn (Action $action) => $action->halt();
    $this->put('/alh-projects/1/tasks/1', ['title' => 'Halted']);
    expect($this->get('/alh', $inertia)->json('props.oriel.halted'))->toBeTrue();
});

it('asks the policy before any hook runs', function (): void {
    Gate::policy(AlhTask::class, AlhTaskPolicy::class);

    $this->put('/alh-projects/1/tasks/1', ['title' => 'Forged'])->assertForbidden();
    $this->delete('/alh-projects/1/tasks/1')->assertForbidden();

    expect(AlhHooks::$log)->toBe([]);
});

it('runs the delete presets\' hooks with the record, and a halt keeps it', function (): void {
    $this->delete('/alh-projects/1/tasks/2')->assertRedirect();
    expect(AlhHooks::$log)->toBe(['before#2', 'after#2']);

    AlhHooks::$log = [];
    AlhHooks::$on['before'] = static fn (Action $action) => $action->halt();
    $this->delete('/alh-projects/2')->assertRedirect();

    expect(AlhHooks::$log)->toBe(['before#2'])
        ->and(AlhProject::find(2))->not->toBeNull()
        ->and(AlhTask::pluck('id')->all())->toBe([1]);
});

it('runs the bulk delete preset\'s hooks with the selected records', function (): void {
    $this->post('/alh-projects/1/tasks/bulk-destroy', ['mode' => 'explicit', 'records' => ['1', '2']])->assertRedirect();

    expect(AlhHooks::$log)->toBe(['before*2', 'after*2'])
        ->and(AlhTask::count())->toBe(0);
});

it('runs the edit preset\'s fill hooks around the read that fills its modal, and answers a halt there with 409', function (): void {
    $this->getJson('/alh-projects/1/tasks/1')->assertOk();
    expect(AlhHooks::$log)->toBe(['beforeFormFilled#1', 'afterFormFilled#1']);

    AlhHooks::$on['beforeFormFilled'] = static fn (Action $action) => $action->halt();
    $this->getJson('/alh-projects/1/tasks/1')->assertStatus(409);
});

it('runs before() and after() around a closure that writes form state, and a halt stops the rest', function (): void {
    $call = fn (): array => $this->post('/alh/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'order', 'state' => ['note' => 'x'], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'reset']]], [
        'X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);

    expect($call()['props']['reactiveWrites'])->toBe(['note'])
        ->and(AlhHooks::$log)->toBe(['before', 'action', 'after']);

    AlhHooks::$log = [];
    AlhHooks::$on['before'] = static fn (Action $action) => $action->halt();

    expect($call()['props'])->not->toHaveKey('reactiveWrites')
        ->and(AlhHooks::$log)->toBe(['before']);
});

it('runs the associate, dissociate and bulk dissociate presets\' hooks, and a halt keeps the link as it was', function (): void {
    AlhTask::insert(['id' => 3, 'project_id' => null, 'title' => 'Loose']);

    $this->post('/alh-projects/1/tasks/associate', ['recordId' => '3'])->assertRedirect();
    $this->delete('/alh-projects/1/tasks/1/dissociate')->assertRedirect();
    $this->post('/alh-projects/1/tasks/bulk-dissociate', ['mode' => 'explicit', 'records' => ['2']])->assertRedirect();

    expect(AlhHooks::$log)->toBe(['beforeFormValidated', 'afterFormValidated:', 'before:', 'after:', 'before#1', 'after#1', 'before*1', 'after*1'])
        ->and(AlhTask::where('project_id', 1)->pluck('id')->all())->toBe([3]);

    AlhHooks::$log = [];
    AlhHooks::$on['before'] = static fn (Action $action) => $action->halt();
    $this->delete('/alh-projects/1/tasks/3/dissociate')->assertRedirect();

    expect(AlhTask::where('project_id', 1)->pluck('id')->all())->toBe([3]);
});

it('runs the attach, detach and bulk detach presets\' hooks, and a halt keeps the link as it was', function (): void {
    $this->post('/alh-projects/1/tags/attach', ['recordId' => '1'])->assertRedirect();
    $this->post('/alh-projects/1/tags/attach', ['recordId' => '2'])->assertRedirect();
    $this->delete('/alh-projects/1/tags/1/detach')->assertRedirect();

    expect(AlhHooks::$log)->toBe(['beforeFormValidated', 'afterFormValidated:', 'before:', 'after:', 'beforeFormValidated', 'afterFormValidated:', 'before:', 'after:', 'before#1', 'after#1'])
        ->and(AlhProject::find(1)?->tags()->pluck('alh_tags.id')->all())->toBe([2]);

    AlhHooks::$log = [];
    AlhHooks::$on['before'] = static fn (Action $action) => $action->halt();
    $this->post('/alh-projects/1/tags/bulk-detach', ['mode' => 'explicit', 'records' => ['2']])->assertRedirect();
    $this->post('/alh-projects/1/tags/attach', ['recordId' => '1'])->assertRedirect();

    expect(AlhHooks::$log)->toBe(['before*1', 'beforeFormValidated', 'afterFormValidated:', 'before:'])
        ->and(AlhProject::find(1)?->tags()->pluck('alh_tags.id')->all())->toBe([2]);
});
