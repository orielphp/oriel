<?php

declare(strict_types=1);

use Illuminate\Auth\Access\Response as AuthResponse;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * ADR-0170: an action's code as a closure, run by Oriel on the page's own call route. The action is
 * found again from the page's definition by its key; the page's authorization, the action drawn
 * visible and enabled for the record, the record through the table's query and the form's
 * validation all come before the hooks and the closure; then v5's notifications and redirect.
 */

class AclProject extends Model
{
    protected $table = 'acl_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<AclTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(AclTask::class, 'project_id');
    }
}

class AclTask extends Model
{
    protected $table = 'acl_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

final class AclLog
{
    /** @var list<mixed> */
    public static array $log = [];

    public static bool $canAccess = true;

    public static bool $admin = false;

    public static function hooked(Action $action): Action
    {
        foreach (['beforeFormValidated', 'afterFormValidated', 'before', 'after'] as $hook) {
            $action->{$hook}(static function () use ($hook): void {
                AclLog::$log[] = $hook;
            });
        }

        return $action;
    }
}

function aclTable(): Table
{
    return Table::make('projects')
        ->query(AclProject::query()->where('archived', false))
        ->columns([TextColumn::make('name')])
        ->recordActions([
            Action::make('Archive')->key('archive')->action(function (AclProject $record, array $arguments, Action $action, Page $page): void {
                AclLog::$log[] = ['archive', $record->getKey(), $arguments, $action->getRecord()?->getKey(), $page::class];
                $record->update(['archived' => true]);
            })->successNotificationTitle('Archived'),
            Action::make('Lock')->key('lock')
                ->hiddenForRecord(static fn (AclProject $record): bool => $record->name === 'Locked')
                ->action(static function (): void {
                    AclLog::$log[] = 'lock';
                }),
            Action::make('Freeze')->key('freeze')
                ->disabled(static fn (AclProject $record): bool => $record->name === 'Locked')
                ->action(static function (): void {
                    AclLog::$log[] = 'freeze';
                }),
            ActionGroup::make([
                Action::make('Star')->key('star')->action(static function (Model $record): void {
                    AclLog::$log[] = ['star', $record->getKey()];
                }),
            ]),
            Action::make('Open')->key('open')
                ->successRedirectUrl(static fn (AclProject $record): string => '/acl/projects/'.$record->getKey())
                ->action(static function (): void {}),
            Action::make('Notes')->key('notes')
                ->disabled(static fn (AclProject $record): bool => $record->name === 'Locked')
                ->schema([TextInput::make('note')->required()])
                ->extraModalFooterActions([
                    Action::make('Draft')->key('draft')->action(static function (AclProject $record): void {
                        AclLog::$log[] = ['draft', $record->getKey()];
                    }),
                ])
                ->action(static function (): void {}),
        ])
        ->toolbarActions([
            BulkAction::make('Close')->key('close')->action(static function (EloquentCollection $records): void {
                AclLog::$log[] = ['close', $records->modelKeys()];
            }),
            BulkAction::make('Close mine')->key('close-mine')->authorizeIndividualRecords('close')->action(static function (EloquentCollection $records): void {
                AclLog::$log[] = ['close-mine', array_values($records->modelKeys())];
            }),
        ]);
}

class AclPage extends Page
{
    public static function canAccess(): bool
    {
        return AclLog::$canAccess;
    }

    protected function content(): array
    {
        return [
            Action::make('Ping')->key('ping')->arguments(['source' => 'header'])->action(static function (array $arguments): void {
                AclLog::$log[] = ['ping', $arguments];
            }),
            AclLog::hooked(Action::make('Rename')->key('rename')
                ->schema([TextInput::make('name')->required(), TextInput::make('count')->numeric()])
                ->action(static function (array $data): void {
                    AclLog::$log[] = ['rename', $data];
                })),
            Action::make('Halt')->key('halt')->before(static function (Action $action): void {
                $action->halt();
            })->action(static function (): void {
                AclLog::$log[] = 'halt-ran';
            })->successNotificationTitle('Never'),
            Action::make('Cancel')->key('cancel')->action(static function (Action $action): void {
                AclLog::$log[] = 'cancel-ran';
                $action->cancel();
            })->successNotificationTitle('Never'),
            Action::make('Fail')->key('fail')->action(static function (Action $action): void {
                $action->failure();
            })->successNotificationTitle('Never')->failureNotificationTitle('It failed')->failureRedirectUrl('/acl/failed'),
            Action::make('Quiet')->key('quiet')->successNotification(null)->successNotificationTitle('Hidden')->action(static function (): void {}),
            Action::make('Custom')->key('custom')->successNotification(static fn (Notification $notification): Notification => $notification->title('Custom title')->body('Body'))->action(static function (): void {}),
            Action::make('Hidden')->key('hidden')->hidden()->action(static function (): void {
                AclLog::$log[] = 'hidden-ran';
            }),
            Action::make('Off')->key('off')->disabled()->action(static function (): void {
                AclLog::$log[] = 'off-ran';
            }),
            Action::make('Route')->key('route')->action('/acl/own-route'),
            Action::make('Veiled')->key('veiled')->hidden()->requiresConfirmation()->extraModalFooterActions([
                Action::make('Veiled inner')->key('veiled-inner')->action(static function (): void {
                    AclLog::$log[] = 'veiled-inner-ran';
                }),
            ])->action(static function (): void {}),
            ActionGroup::make([Action::make('Tucked')->key('tucked')->action(static function (): void {
                AclLog::$log[] = 'tucked-ran';
            })])->hidden(),
            Section::make('Covered')->hidden()->schema([Action::make('Covered inner')->key('covered')->action(static function (): void {
                AclLog::$log[] = 'covered-ran';
            })]),
            Action::make('Shut')->key('shut')->disabled()->requiresConfirmation()->extraModalFooterActions([
                Action::make('Inner')->key('inner')->action(static function (): void {
                    AclLog::$log[] = 'inner-ran';
                }),
            ])->action(static function (): void {}),
            aclTable(),
            Region::make('side'),
        ];
    }

    protected function regions(): array
    {
        return ['side' => static fn (): array => [Action::make('Side')->key('side')->action(static function (): void {
            AclLog::$log[] = 'side';
        })]];
    }
}

class AclUnroutedPage extends Page
{
    protected function content(): array
    {
        return [Action::make('Ping')->key('ping')->action(static function (): void {})];
    }
}

class AclRequest extends FormRequest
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

class AclProjectResource extends Resource
{
    protected static ?string $model = AclProject::class;

    protected static ?string $slug = 'acl-projects';

    protected static ?string $updateRequest = AclRequest::class;

    public static function table(Table $table): Table
    {
        return $table->query(AclProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Bump')->key('bump')->action(static function (AclProject $record): void {
                AclLog::$log[] = ['bump', $record->getKey()];
            }),
            EditAction::make()->schema([TextInput::make('name')]),
            ReplicateAction::make(),
            EditAction::make()->key('edit-using')->schema([TextInput::make('name')])->using(static function (Model $record, array $data): void {
                AclLog::$log[] = ['using', $record->getKey(), $data];
            }),
        ])->toolbarActions([
            DeleteBulkAction::make()->key('sweep')->method('post')->authorizeIndividualRecords()->failureNotificationTitle('Partly swept')->action(static function (EloquentCollection $records): void {
                AclLog::$log[] = ['sweep', array_values($records->modelKeys())];
            }),
        ]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => AclListProjects::class, 'edit' => AclEditProject::class, 'tasks' => AclManageTasks::class];
    }
}

class AclListProjects extends ListRecords {}

class AclEditProject extends EditRecord
{
    protected function getHeaderActions(): array
    {
        return [
            Action::make('Touch')->key('touch')->action(static function (AclProject $record): void {
                AclLog::$log[] = ['touch', $record->getKey()];
            }),
            ReplicateAction::make(),
        ];
    }
}

class AclTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?bool $isLazyLoaded = false;

    protected static ?string $storeRequest = AclRequest::class;

    protected static ?string $updateRequest = AclRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')])->recordActions([
            Action::make('Done')->key('done')->action(static function (AclTask $record): void {
                AclLog::$log[] = ['done', $record->getKey()];
            }),
            EditAction::make()->schema([TextInput::make('title')]),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('title')]);
    }
}

class AclManageTasks extends ManageRelatedRecords
{
    protected static string $relationManager = AclTasksRelationManager::class;
}

class AclProjectPolicy
{
    public static bool $update = true;

    public static bool $replicate = true;

    public static bool $deleteAny = true;

    /** @var list<string> each `deleteAny` asked, as "deleteAny:user" */
    public static array $bulkAsked = [];

    /** A project the policy refuses `update` and `replicate` alone, for the per row proofs. */
    public static ?string $refuse = null;

    /** @var list<string> each `update` and `replicate` asked, as "ability:key" */
    public static array $asked = [];

    public function viewAny(mixed $user): bool
    {
        return true;
    }

    public function view(mixed $user, AclProject $project): bool
    {
        return true;
    }

    public function update(mixed $user, AclProject $project): bool
    {
        self::$asked[] = 'update:'.$project->getKey();

        return self::$update && $project->name !== self::$refuse;
    }

    public function replicate(mixed $user, AclProject $project): bool
    {
        self::$asked[] = 'replicate:'.$project->getKey();

        return self::$replicate && $project->name !== self::$refuse;
    }

    public function deleteAny(mixed $user): bool
    {
        self::$bulkAsked[] = 'deleteAny:'.(is_object($user) && method_exists($user, 'getAuthIdentifier') ? $user->getAuthIdentifier() : '');

        return self::$deleteAny;
    }

    public function delete(mixed $user, AclProject $project): AuthResponse
    {
        return $project->name === 'Apollo' ? AuthResponse::deny('Apollo stays') : AuthResponse::allow();
    }

    public function close(mixed $user, AclProject $project): bool
    {
        return $project->name !== 'Apollo';
    }
}

class AclTaskPolicy
{
    public static bool $update = true;

    public function update(mixed $user, AclTask $task): bool
    {
        return self::$update;
    }
}

const ACL_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

/** @return array<string, mixed>|null */
function aclFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = aclFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    AclLog::$log = [];
    AclLog::$canAccess = true;
    AclLog::$admin = false;
    Gate::define('acl-admin', static fn (?User $user = null): bool => AclLog::$admin);
    Gate::define('acl-editor', static fn (?User $user = null): bool => false);
    AclProjectPolicy::$update = true;
    AclProjectPolicy::$replicate = true;
    AclProjectPolicy::$refuse = null;
    AclProjectPolicy::$deleteAny = true;
    AclProjectPolicy::$bulkAsked = [];
    AclProjectPolicy::$asked = [];
    AclTaskPolicy::$update = true;

    Schema::create('acl_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->boolean('archived')->default(false);
    });
    Schema::create('acl_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
    });

    AclProject::insert([
        ['id' => 1, 'name' => 'Apollo', 'archived' => false],
        ['id' => 2, 'name' => 'Locked', 'archived' => false],
        ['id' => 3, 'name' => 'Gone', 'archived' => true],
        ['id' => 4, 'name' => 'Gemini', 'archived' => false],
    ]);
    AclTask::insert([['id' => 10, 'project_id' => 1, 'title' => 'Mine'], ['id' => 20, 'project_id' => 4, 'title' => 'Theirs']]);

    Gate::policy(AclProject::class, AclProjectPolicy::class);
    Gate::policy(AclTask::class, AclTaskPolicy::class);

    Page::route('acl', AclPage::class);
    Route::get('acl-unrouted', AclUnroutedPage::class);
    AclProjectResource::routes();
    AclTasksRelationManager::routes(AclProjectResource::class);
    Notification::flashed();
});

it('draws a closure action posting to the page\'s call route, the row\'s with the key placeholder', function (): void {
    $envelope = $this->get('/acl', ACL_INERTIA)->assertOk()->json('props.envelope');

    expect(aclFind($envelope, 'ping')['props']['action'])->toBe('/acl/'.Page::CALL_SEGMENT.'/ping')
        ->and(aclFind($envelope, 'archive')['props']['action'])->toBe('/acl/'.Page::CALL_SEGMENT.'/archive/{key}')
        ->and(aclFind($envelope, 'star')['props']['action'])->toBe('/acl/'.Page::CALL_SEGMENT.'/star/{key}')
        ->and(aclFind($envelope, 'close')['props']['action'])->toBe('/acl/'.Page::CALL_SEGMENT.'/close?bulk=1')
        // The route form is untouched.
        ->and(aclFind($envelope, 'route')['props']['action'])->toBe('/acl/own-route');
});

it('carries the reader\'s query string on each drawn call url, so the row the reader sees under a filter is the one found', function (): void {
    $envelope = $this->get('/acl?search=Ap&filter[status][values][0]=a&filter[status][values][1]=b&tableAction=archive&tableActionRecord=1&tableActionArguments[x]=1', ACL_INERTIA)->assertOk()->json('props.envelope');
    $query = '?search=Ap&filter%5Bstatus%5D%5Bvalues%5D%5B0%5D=a&filter%5Bstatus%5D%5Bvalues%5D%5B1%5D=b';

    expect(aclFind($envelope, 'archive')['props']['action'])->toBe('/acl/'.Page::CALL_SEGMENT.'/archive/{key}'.$query)
        ->and(aclFind($envelope, 'ping')['props']['action'])->toBe('/acl/'.Page::CALL_SEGMENT.'/ping'.$query)
        ->and(aclFind($this->get('/acl?search=Ap', ACL_INERTIA)->json('props.envelope'), 'route')['props']['action'])->toBe('/acl/own-route');
});

it('runs a header action\'s closure with its declared arguments and the page, then says so', function (): void {
    $this->from('/acl')->post('/acl/'.Page::CALL_SEGMENT.'/ping')->assertRedirect('/acl');

    expect(AclLog::$log)->toBe([['ping', ['source' => 'header']]]);
});

it('runs a row action on the row the table\'s query resolves, injecting the record by type and name', function (): void {
    $this->from('/acl')->post('/acl/'.Page::CALL_SEGMENT.'/archive/1')->assertRedirect('/acl');

    expect(AclLog::$log)->toBe([['archive', 1, [], 1, AclPage::class]])
        ->and(AclProject::query()->find(1)?->archived)->toBe(1)
        ->and(array_column(Notification::flashed(), 'title'))->toBe(['Archived']);
});

it('refuses, as a missing action, every call it must not run, and never runs the closure', function (string $path): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/'.$path)->assertNotFound();

    expect(AclLog::$log)->toBe([]);
})->with([
    'a record outside the table\'s query' => ['archive/3'],
    'a record that does not exist' => ['archive/99'],
    'a row action hidden for the record' => ['lock/2'],
    'a row action disabled for the record' => ['freeze/2'],
    'a hidden header action' => ['hidden'],
    'a disabled header action' => ['off'],
    'an unknown key' => ['nothing'],
    'a route action named as a call' => ['route'],
    'a row action without its record' => ['archive'],
    'a header action given a record' => ['ping/1'],
    'a modal footer action of a disabled opener' => ['inner'],
    'a modal footer action of a hidden opener' => ['veiled-inner'],
    'an action in a hidden group' => ['tucked'],
    'an action in a hidden section' => ['covered'],
    'a row modal footer action of an opener disabled for the record' => ['draft/2'],
]);

it('runs a row action the record allows, the positive control of the refusals', function (): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/lock/1')->assertRedirect();
    $this->post('/acl/'.Page::CALL_SEGMENT.'/freeze/1')->assertRedirect();

    expect(AclLog::$log)->toBe(['lock', 'freeze']);
});

it('runs an action inside an action group and an action in a row modal\'s footer, on their row', function (): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/star/4')->assertRedirect();
    $this->post('/acl/'.Page::CALL_SEGMENT.'/draft/4')->assertRedirect();

    expect(AclLog::$log)->toBe([['star', 4], ['draft', 4]]);
});

it('refuses a reader the page refuses before anything runs', function (): void {
    AclLog::$canAccess = false;

    $this->post('/acl/'.Page::CALL_SEGMENT.'/ping')->assertForbidden();

    expect(AclLog::$log)->toBe([]);
});

it('validates the modal form before the hooks after beforeFormValidated, and runs nothing on a failure', function (): void {
    $this->from('/acl')->post('/acl/'.Page::CALL_SEGMENT.'/rename', ['name' => '', 'count' => 'x'])
        ->assertRedirect('/acl')
        ->assertSessionHasErrors(['name', 'count']);

    expect(AclLog::$log)->toBe(['beforeFormValidated']);
});

it('runs v5\'s order with the validated data, cast and cut to the schema', function (): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/rename', ['name' => 'New', 'count' => '3', 'smuggled' => 'x'])->assertRedirect();

    expect(AclLog::$log)->toBe(['beforeFormValidated', 'afterFormValidated', 'before', ['rename', ['name' => 'New', 'count' => 3.0]], 'after']);
});

it('stops on a halt with the modal kept open and no notification, and on a cancel without one', function (): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/halt')->assertRedirect()->assertSessionHas(ActionLifecycle::HALTED_FLASH_KEY, true);

    expect(AclLog::$log)->toBe([])->and(Notification::flashed())->toBe([]);

    $this->flushSession();
    $this->post('/acl/'.Page::CALL_SEGMENT.'/cancel')->assertRedirect()->assertSessionMissing(ActionLifecycle::HALTED_FLASH_KEY);

    expect(AclLog::$log)->toBe(['cancel-ran'])->and(Notification::flashed())->toBe([]);
});

it('sends v5\'s failure notification and failure redirect when the closure calls failure()', function (): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/fail')->assertRedirect('/acl/failed');

    $flashed = Notification::flashed();

    expect(array_column($flashed, 'title'))->toBe(['It failed'])
        ->and($flashed[0]['status'])->toBe('danger');
});

it('takes successRedirectUrl with the record, a disabled success notification and a customised one', function (): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/open/4')->assertRedirect('/acl/projects/4');

    $this->post('/acl/'.Page::CALL_SEGMENT.'/quiet')->assertRedirect();
    expect(Notification::flashed())->toBe([]);

    $this->post('/acl/'.Page::CALL_SEGMENT.'/custom')->assertRedirect();
    $flashed = Notification::flashed();
    expect($flashed[0]['title'])->toBe('Custom title')->and($flashed[0]['body'])->toBe('Body')->and($flashed[0]['status'])->toBe('success');
});

it('hands a bulk action the selection the table resolves, explicit and all matching', function (): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/close?bulk=1', ['records' => ['1', '3', '4']])->assertRedirect();
    $this->post('/acl/'.Page::CALL_SEGMENT.'/close?bulk=1', ['mode' => 'all', 'deselected' => ['2']])->assertRedirect();

    expect(AclLog::$log)->toBe([['close', [1, 4]], ['close', [1, 4]]]);
});

it('filters a bulk action\'s records by authorizeIndividualRecords(), as v5 does', function (): void {
    $this->actingAs(new User)->post('/acl/'.Page::CALL_SEGMENT.'/close-mine?bulk=1', ['records' => ['1', '4']])->assertRedirect();

    expect(AclLog::$log)->toBe([['close-mine', [4]]]);
});

it('finds an action drawn in a region through the region the url names', function (): void {
    $envelope = $this->get('/acl', [...ACL_INERTIA, 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => 'regions.side'])->assertOk()->json('props.regions.side');

    expect(aclFind($envelope, 'side')['props']['action'])->toBe('/acl/'.Page::CALL_SEGMENT.'/side?region=side');

    $this->post('/acl/'.Page::CALL_SEGMENT.'/side')->assertNotFound();
    $this->post('/acl/'.Page::CALL_SEGMENT.'/side?region=side')->assertRedirect();
    $this->post('/acl/'.Page::CALL_SEGMENT.'/side?region=elsewhere')->assertNotFound();

    expect(AclLog::$log)->toBe(['side']);
});

it('runs a resource list row action on the resource\'s call route', function (): void {
    $envelope = $this->get('/acl-projects', ACL_INERTIA)->assertOk()->json('props.envelope');

    expect(aclFind($envelope, 'bump')['props']['action'])->toBe('/acl-projects/'.Page::CALL_SEGMENT.'/bump/{key}');

    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/bump/3')->assertRedirect();

    expect(AclLog::$log)->toBe([['bump', 3]]);
});

it('runs a record page\'s header action on the page\'s record, behind the page\'s own ability', function (): void {
    $envelope = $this->get('/acl-projects/4/edit', ACL_INERTIA)->assertOk()->json('props.envelope');

    expect(aclFind($envelope, 'touch')['props']['action'])->toBe('/acl-projects/4/edit/'.Page::CALL_SEGMENT.'/touch');

    $this->post('/acl-projects/4/edit/'.Page::CALL_SEGMENT.'/touch')->assertRedirect();
    expect(AclLog::$log)->toBe([['touch', 4]]);

    AclProjectPolicy::$update = false;
    $this->post('/acl-projects/4/edit/'.Page::CALL_SEGMENT.'/touch')->assertForbidden();
    expect(AclLog::$log)->toBe([['touch', 4]]);
});

it('runs a manager\'s row action on its owner\'s child only', function (): void {
    $envelope = $this->get('/acl-projects/1/tasks', ACL_INERTIA)->assertOk()->json('props.envelope');

    expect(aclFind($envelope, 'done')['props']['action'])->toBe('/acl-projects/1/tasks/'.Page::CALL_SEGMENT.'/done/{key}');

    $this->post('/acl-projects/1/tasks/'.Page::CALL_SEGMENT.'/done/20')->assertNotFound();
    $this->post('/acl-projects/1/tasks/'.Page::CALL_SEGMENT.'/done/10')->assertRedirect();

    expect(AclLog::$log)->toBe([['done', 10]]);
});

it('refuses a closure action where Oriel cannot route it, naming why', function (string $url): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get($url, ACL_INERTIA))->toThrow(LogicException::class, 'runs its action() closure on the page\'s call route');
})->with([
    'on a page registered without Page::route()' => ['/acl-unrouted'],
]);

it('posts to a url()->postToUrl() closure, where a string returning action() closure is now the handler', function (): void {
    $node = Table::make('t')->records(fn (): array => [])->columns([TextColumn::make('name')])
        ->recordActions([Action::make('Go')->key('go')->url(fn (): string => '/go/{key}')->postToUrl()])->toNode();

    expect(aclFind($node, 'go')['props']['action'])->toBe('/go/{key}');
});

it('lets the later action() replace the earlier, as v5\'s one handler does', function (): void {
    $action = Action::make('Both')->key('both')->action('/somewhere')->action(static function (): void {});

    expect($action->hasCallback())->toBeTrue();

    $action->action('/back');

    expect($action->hasCallback())->toBeFalse()->and($action->toNode()['props']['action'])->toBe('/back');
});

it('refuses a call without a CSRF token once the middleware really runs, and runs it with the token', function (): void {
    Route::middleware('web')->group(fn () => Page::route('web/acl', AclPage::class));

    $middleware = class_exists(PreventRequestForgery::class) ? PreventRequestForgery::class : ValidateCsrfToken::class;
    app()->bind($middleware, fn ($app) => $middleware === PreventRequestForgery::class
        ? new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        }
        : new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

    $this->post('/web/acl/'.Page::CALL_SEGMENT.'/archive/1')->assertStatus(419);
    expect(AclLog::$log)->toBe([]);

    $this->startSession();
    $encrypter = app('encrypter');
    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));
    $this->post('/web/acl/'.Page::CALL_SEGMENT.'/archive/1')->assertRedirect();

    expect(AclLog::$log)->toHaveCount(1);
});

it('opens the sealed arguments the drawn action carries, and refuses a forged seal before anything runs', function (): void {
    $seal = aclFind($this->get('/acl', ACL_INERTIA)->json('props.envelope'), 'ping')['props']['arguments'];

    $this->post('/acl/'.Page::CALL_SEGMENT.'/ping', [SealedArguments::REQUEST_KEY => $seal])->assertRedirect();
    expect(AclLog::$log)->toBe([['ping', ['source' => 'header']]]);

    $forged = SealedArguments::seal('post /acl/'.Page::CALL_SEGMENT.'/archive/{key}', ['source' => 'forged'], 'Ping');
    $this->post('/acl/'.Page::CALL_SEGMENT.'/ping', [SealedArguments::REQUEST_KEY => $forged])->assertSessionHasErrors(SealedArguments::REQUEST_KEY);

    expect(AclLog::$log)->toHaveCount(1);
});

it('answers a Precognition request with the modal form\'s validation and runs nothing', function (): void {
    $this->post('/acl/'.Page::CALL_SEGMENT.'/rename', ['name' => ''], ['Precognition' => 'true'])
        ->assertStatus(422)
        ->assertHeader('Precognition', 'true');

    // Only the fields the reader asked about, as a live check sends them.
    $this->post('/acl/'.Page::CALL_SEGMENT.'/rename', ['name' => '', 'count' => 'x'], ['Precognition' => 'true', 'Precognition-Validate-Only' => 'count'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['count'])
        ->assertJsonMissingValidationErrors(['name']);

    expect(AclLog::$log)->toBe([]);
});

// v5's getDefaultActionAuthorizationResponse(): on a resource page a preset asks its ability, as Oriel's write routes do (ADR-0124).
it('asks a resource page\'s ability before a preset\'s closure writes, and the manager\'s for its child', function (): void {
    $this->actingAs(new User);

    AclProjectPolicy::$update = false;
    AclProjectPolicy::$replicate = false;
    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/edit/4', ['name' => 'Hacked'])->assertForbidden();
    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/replicate/4')->assertForbidden();

    expect(AclProject::query()->find(4)?->name)->toBe('Gemini')->and(AclProject::query()->count())->toBe(4);

    AclProjectPolicy::$update = true;
    AclTaskPolicy::$update = false;
    $this->post('/acl-projects/1/tasks/'.Page::CALL_SEGMENT.'/edit/10', ['title' => 'Hacked'])->assertForbidden();

    AclTaskPolicy::$update = true;
    AclProjectPolicy::$update = false;
    $this->post('/acl-projects/1/tasks/'.Page::CALL_SEGMENT.'/edit/10', ['title' => 'Hacked'])->assertForbidden();

    expect(AclTask::query()->find(10)?->title)->toBe('Mine');

    AclProjectPolicy::$update = true;
    AclProjectPolicy::$replicate = true;
    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/edit/4', ['name' => 'Renamed'])->assertRedirect();
    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/replicate/4')->assertRedirect();
    $this->post('/acl-projects/1/tasks/'.Page::CALL_SEGMENT.'/edit/10', ['title' => 'Renamed'])->assertRedirect();

    expect(AclProject::query()->find(4)?->name)->toBe('Renamed')
        ->and(AclProject::query()->count())->toBe(5)
        ->and(AclTask::query()->find(10)?->title)->toBe('Renamed');
});

class AclKindsPage extends Page
{
    public static bool $twoBulk = false;

    protected function content(): array
    {
        return [
            Table::make('kinds')->query(AclProject::query())->columns([TextColumn::make('name')])
                ->recordActions([Action::make('Archive')->key('archive')->action(static function (AclProject $record): void {
                    AclLog::$log[] = ['row', $record->getKey()];
                })])
                ->toolbarActions([
                    BulkAction::make('Archive')->key('archive')->action(static function (EloquentCollection $records): void {
                        AclLog::$log[] = ['bulk', $records->modelKeys()];
                    }),
                    ...(self::$twoBulk ? [BulkAction::make('Again')->key('archive')->action(static function (): void {})] : []),
                ]),
        ];
    }
}

// v5 keeps a table's bulk actions apart from its other actions (`resolveTableAction()` asks `getBulkAction()` under the `bulk` context), so a row action and a bulk action may share a key.
it('keeps a row action and a bulk action sharing a key apart by the kind the drawn url names', function (): void {
    Page::route('acl-kinds', AclKindsPage::class);
    AclKindsPage::$twoBulk = false;

    $envelope = $this->get('/acl-kinds', ACL_INERTIA)->assertOk()->json('props.envelope');
    $urls = [];
    array_walk_recursive($envelope, static function (mixed $value, string|int $key) use (&$urls): void {
        if ($key === 'action' && is_string($value)) {
            $urls[] = $value;
        }
    });

    expect($urls)->toBe(['/acl-kinds/'.Page::CALL_SEGMENT.'/archive/{key}', '/acl-kinds/'.Page::CALL_SEGMENT.'/archive?bulk=1']);

    $this->post('/acl-kinds/'.Page::CALL_SEGMENT.'/archive/4')->assertRedirect();
    $this->post('/acl-kinds/'.Page::CALL_SEGMENT.'/archive?bulk=1', ['records' => ['1', '4']])->assertRedirect();
    $this->post('/acl-kinds/'.Page::CALL_SEGMENT.'/archive/4?bulk=1')->assertNotFound();
    $this->post('/acl-kinds/'.Page::CALL_SEGMENT.'/archive', ['records' => ['1']])->assertNotFound();

    expect(AclLog::$log)->toBe([['row', 4], ['bulk', [1, 4]]]);
});

class AclSharedKeyPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Archive all')->key('archive')->action(static function (): void {
                AclLog::$log[] = 'page';
            }),
            Table::make('shared')->query(AclProject::query())->columns([TextColumn::make('name')])
                ->recordActions([Action::make('Archive')->key('archive')->action(static function (AclProject $record): void {
                    AclLog::$log[] = ['row', $record->getKey()];
                })]),
        ];
    }
}

// v5 resolves a page's own action (`resolveAction()`) apart from its table's (`resolveTableAction()`, actions/src/Concerns/InteractsWithActions.php:697-713), so they may share a name.
it('keeps a page action and a table action sharing a key apart, the table\'s url marked', function (): void {
    Page::route('acl-shared', AclSharedKeyPage::class);

    $envelope = $this->get('/acl-shared', ACL_INERTIA)->assertOk()->json('props.envelope');
    $urls = [];
    array_walk_recursive($envelope, static function (mixed $value, string|int $key) use (&$urls): void {
        if ($key === 'action' && is_string($value)) {
            $urls[] = $value;
        }
    });

    expect($urls)->toBe(['/acl-shared/'.Page::CALL_SEGMENT.'/archive', '/acl-shared/'.Page::CALL_SEGMENT.'/archive/{key}?table=1']);

    $this->post('/acl-shared/'.Page::CALL_SEGMENT.'/archive')->assertRedirect();
    $this->post('/acl-shared/'.Page::CALL_SEGMENT.'/archive/4?table=1')->assertRedirect();
    $this->post('/acl-shared/'.Page::CALL_SEGMENT.'/archive/4')->assertNotFound();
    $this->post('/acl-shared/'.Page::CALL_SEGMENT.'/archive?table=1')->assertNotFound();

    expect(AclLog::$log)->toBe(['page', ['row', 4]]);
});

it('still refuses two actions of one kind sharing a key', function (): void {
    Page::route('acl-kinds', AclKindsPage::class);
    AclKindsPage::$twoBulk = true;
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/acl-kinds', ACL_INERTIA))->toThrow(LogicException::class, 'share the key "archive"');
});

/** @return array<string, array<string, mixed>> every table row drawn, by the row's key */
function aclRows(array $envelope): array
{
    $rows = [];
    $walk = static function (array $node) use (&$walk, &$rows): void {
        foreach ($node['props']['rows'] ?? [] as $row) {
            $rows[(string) $row['_key']] = $row;
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $walk($value);
            }
        }
    };
    $walk($envelope);

    return $rows;
}

/** @return array<string, list<string>> each row's hidden action keys by the row's key */
function aclHiddenByRow(array $envelope): array
{
    $hidden = [];

    $walk = static function (array $node) use (&$walk, &$hidden): void {
        foreach ($node['props']['rows'] ?? [] as $row) {
            $hidden[(string) $row['_key']] = $row['_hiddenActions'] ?? [];
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $walk($value);
            }
        }
    };
    $walk($envelope);

    return $hidden;
}

// v5's `Resources\Pages\Page::getDefaultActionAuthorizationResponse()` read by `CanBeAuthorized::isAuthorized()` and `CanBeHidden::resolveIsHiddenInGroup()`: a preset the policy refuses is hidden, per row.
it('hides a resource page\'s preset on each row the policy refuses, and still refuses its call with 403', function (): void {
    $this->actingAs(new User);
    AclProjectPolicy::$refuse = 'Gemini';

    $hidden = aclHiddenByRow($this->get('/acl-projects', ACL_INERTIA)->assertOk()->json('props.envelope'));

    expect($hidden['4'] ?? null)->toBe(['edit', 'replicate', 'edit-using'])
        // The positive control: a row the policy allows draws both.
        ->and($hidden['1'] ?? [])->toBe([]);

    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/edit/4', ['name' => 'Hacked'])->assertForbidden();
    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/edit/1', ['name' => 'Renamed'])->assertRedirect();

    expect(AclProject::query()->pluck('name', 'id')->all())->toMatchArray([1 => 'Renamed', 4 => 'Gemini']);
});

// v5 asks a row action's authorization as it draws that row's action, once.
it('asks each row preset\'s ability once per drawn row', function (): void {
    $this->actingAs(new User);

    $rows = $this->get('/acl-projects', ACL_INERTIA)->assertOk()->json('props.envelope.schema.children.1.props.rows');
    $counts = array_count_values(AclProjectPolicy::$asked);
    ksort($counts);
    $expected = [];

    foreach ($rows as $row) {
        // The row's link to the edit page, then the two EditActions, ask update; the ReplicateAction replicate.
        $expected['update:'.$row['_key']] = 3;
        $expected['replicate:'.$row['_key']] = 1;
    }

    ksort($expected);

    expect($rows)->toHaveCount(4)->and($counts)->toBe($expected);
});

// The page's default answer is kept on the action, which lives for one request, so a bulk preset is asked once per request and reader where its visibility, disabled state and tooltip each asked it.
it('asks a bulk preset\'s ability once per request, and again for the next request and another reader', function (): void {
    $first = new User;
    $first->id = 7;
    $second = new User;
    $second->id = 8;

    $this->actingAs($first)->get('/acl-projects', ACL_INERTIA)->assertOk();
    expect(AclProjectPolicy::$bulkAsked)->toBe(['deleteAny:7']);

    AclProjectPolicy::$deleteAny = false;
    $envelope = $this->actingAs($second)->get('/acl-projects', ACL_INERTIA)->assertOk()->json('props.envelope');
    // The second reader is asked anew and refused, so the preset the first reader saw is gone.
    expect(AclProjectPolicy::$bulkAsked)->toBe(['deleteAny:7', 'deleteAny:8'])
        ->and(aclFind($envelope, 'sweep'))->toBeNull();

    // And the first reader, back again, gets their own answer.
    AclProjectPolicy::$deleteAny = true;
    $envelope = $this->actingAs($first)->get('/acl-projects', ACL_INERTIA)->assertOk()->json('props.envelope');
    expect(AclProjectPolicy::$bulkAsked)->toBe(['deleteAny:7', 'deleteAny:8', 'deleteAny:7'])
        ->and(aclFind($envelope, 'sweep'))->not->toBeNull();
});

it('hides a record page\'s preset header action the policy refuses for the page\'s record', function (): void {
    $this->actingAs(new User);

    expect(aclFind($this->get('/acl-projects/4/edit', ACL_INERTIA)->json('props.envelope'), 'replicate'))->not->toBeNull();

    AclProjectPolicy::$replicate = false;

    expect(aclFind($this->get('/acl-projects/4/edit', ACL_INERTIA)->json('props.envelope'), 'replicate'))->toBeNull();
});

class AclAuthPage extends Page
{
    protected function content(): array
    {
        $log = static fn (string $entry): Closure => static function () use ($entry): void {
            AclLog::$log[] = $entry;
        };

        return [
            Action::make('Guarded')->key('guarded')->authorize('acl-admin')->action($log('guarded')),
            Action::make('Either')->key('either')->authorizeAny(['acl-admin', 'acl-editor'])->action($log('either')),
            Action::make('Tipped')->key('tipped')->authorize(static fn (): AuthResponse => AclLog::$admin ? AuthResponse::allow() : AuthResponse::deny('Admins only'))->authorizationTooltip()->action($log('tipped')),
            Action::make('Told')->key('told')->authorize(static fn (): AuthResponse => AclLog::$admin ? AuthResponse::allow() : AuthResponse::deny('Admins only'))->authorizationNotification()->action($log('told')),
            Action::make('Limited')->key('limited')->rateLimit(1)->action($log('limited')),
            Action::make('Limited form')->key('limited-form')->rateLimit(1)->schema([TextInput::make('name')->required()])->action($log('limited-form')),
            Table::make('auth')->query(AclProject::query())->columns([TextColumn::make('name')])->recordActions([
                Action::make('Rename')->key('rename-row')->authorize('update')->action(static function (AclProject $record): void {
                    AclLog::$log[] = ['rename-row', $record->getKey()];
                }),
                Action::make('Tip row')->key('tip-row')->authorize('update')->authorizationMessage('Not yours')->authorizationTooltip()->action(static function (): void {}),
            ]),
        ];
    }
}

// v5's `CanBeAuthorized` (authorize(), authorizeAny(), authorizationTooltip(), authorizationNotification(), authorizationMessage()) and `CanBeRateLimited`, asked where v5's callMountedAction() asks them.
it('hides an action its authorize() refuses and answers its call with 403, running nothing', function (): void {
    Page::route('acl-auth', AclAuthPage::class);
    AclLog::$admin = false;

    $envelope = $this->get('/acl-auth', ACL_INERTIA)->assertOk()->json('props.envelope');

    expect(aclFind($envelope, 'guarded'))->toBeNull()->and(aclFind($envelope, 'either'))->toBeNull();

    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/guarded')->assertForbidden();
    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/either')->assertForbidden();
    expect(AclLog::$log)->toBe([]);

    AclLog::$admin = true;

    $envelope = $this->get('/acl-auth', ACL_INERTIA)->assertOk()->json('props.envelope');
    expect(aclFind($envelope, 'guarded'))->not->toBeNull()->and(aclFind($envelope, 'either'))->not->toBeNull();

    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/guarded')->assertRedirect();
    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/either')->assertRedirect();
    expect(AclLog::$log)->toBe(['guarded', 'either']);
});

it('draws a refused action under authorizationTooltip() disabled with the refusal as its tooltip, and refuses its call', function (): void {
    Page::route('acl-auth', AclAuthPage::class);
    AclLog::$admin = false;

    $node = aclFind($this->get('/acl-auth', ACL_INERTIA)->json('props.envelope'), 'tipped');

    expect($node['props']['disabled'] ?? null)->toBeTrue()->and($node['props']['tooltip'] ?? null)->toBe('Admins only');

    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/tipped')->assertForbidden();
    expect(AclLog::$log)->toBe([]);

    AclLog::$admin = true;
    $node = aclFind($this->get('/acl-auth', ACL_INERTIA)->json('props.envelope'), 'tipped');
    expect($node['props'])->not->toHaveKey('disabled')->and($node['props'])->not->toHaveKey('tooltip');
});

it('draws a refused action under authorizationNotification() enabled and answers its call with the refusal as a danger toast', function (): void {
    Page::route('acl-auth', AclAuthPage::class);
    AclLog::$admin = false;

    expect(aclFind($this->get('/acl-auth', ACL_INERTIA)->json('props.envelope'), 'told')['props'])->not->toHaveKey('disabled');

    $this->from('/acl-auth')->post('/acl-auth/'.Page::CALL_SEGMENT.'/told')->assertRedirect('/acl-auth');

    $flashed = Notification::flashed();
    expect(AclLog::$log)->toBe([])
        ->and(array_column($flashed, 'title'))->toBe(['Admins only'])
        ->and($flashed[0]['status'])->toBe('danger');
});

it('asks a row action\'s authorize() of each row, hiding it or drawing it disabled with its message per row', function (): void {
    Page::route('acl-auth', AclAuthPage::class);
    $this->actingAs(new User);
    AclProjectPolicy::$refuse = 'Gemini';

    $envelope = $this->get('/acl-auth', ACL_INERTIA)->assertOk()->json('props.envelope');
    $rows = aclRows($envelope);

    expect($rows['4']['_hiddenActions'] ?? [])->toBe(['rename-row'])
        ->and($rows['1']['_hiddenActions'] ?? [])->toBe([])
        ->and($rows['4']['_actionProps']['tip-row'] ?? null)->toBe(['disabled' => true, 'tooltip' => 'Not yours'])
        ->and($rows['1']['_actionProps']['tip-row'] ?? null)->toBeNull();

    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/rename-row/4')->assertForbidden();
    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/rename-row/1')->assertRedirect();

    expect(AclLog::$log)->toBe([['rename-row', 1]]);
});

it('limits an action\'s calls by rateLimit(), answering the next with v5\'s rate limited toast and running nothing', function (): void {
    Page::route('acl-auth', AclAuthPage::class);

    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/limited')->assertRedirect();
    $this->post('/acl-auth/'.Page::CALL_SEGMENT.'/limited')->assertRedirect();

    $flashed = Notification::flashed();
    expect(AclLog::$log)->toBe(['limited'])
        ->and($flashed[0]['title'] ?? null)->toBe('Too many attempts')
        ->and($flashed[0]['body'] ?? null)->toStartWith('Please try again in ')
        ->and($flashed[0]['status'])->toBe('danger');
});

it('spends none of an action\'s rate limit on a Precognition check, so live validation leaves the submit its attempt', function (): void {
    Page::route('acl-auth', AclAuthPage::class);
    $call = '/acl-auth/'.Page::CALL_SEGMENT.'/limited-form';

    // v5 rate limits only the call, which live validation never reaches.
    $this->post($call, ['name' => ''], ['Precognition' => 'true'])->assertStatus(422);
    $this->post($call, ['name' => ''], ['Precognition' => 'true'])->assertStatus(422);
    $this->post($call, ['name' => 'Kept'])->assertRedirect();

    expect(AclLog::$log)->toBe(['limited-form']);
});

it('leaves out of a bulk action\'s records those authorizeIndividualRecords(true) refuses, saying why in the failure notification', function (): void {
    $this->actingAs(new User);

    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/sweep?bulk=1', ['records' => ['1', '4']])->assertRedirect();

    $flashed = Notification::flashed();
    expect(AclLog::$log)->toBe([['sweep', [4]]])
        ->and($flashed[0]['title'] ?? null)->toBe('Partly swept')
        ->and($flashed[0]['body'] ?? null)->toBe('Apollo stays');
});

// v5 runs the closure over what is left (here nothing) and answers its failure notification, the author's own toasts being the author's: no success notification is sent for a run that refused every record.
it('answers a bulk action every record of which is refused with the failure notification and no success one', function (): void {
    $this->actingAs(new User);

    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/sweep?bulk=1', ['records' => ['1']])->assertRedirect();

    $notifications = $this->get('/acl-projects', ACL_INERTIA)->assertOk()->json('props.oriel.notifications');

    expect(AclLog::$log)->toBe([['sweep', []]])
        ->and(array_column($notifications, 'title'))->toBe(['Partly swept'])
        ->and($notifications[0]['color'] ?? $notifications[0]['status'] ?? null)->toBe('danger');
});

it('runs using() in place of a preset\'s own work, as v5\'s process() does', function (): void {
    $this->actingAs(new User);

    $this->post('/acl-projects/'.Page::CALL_SEGMENT.'/edit-using/4', ['name' => 'Kept'])->assertRedirect();

    expect(AclLog::$log)->toBe([['using', 4, ['name' => 'Kept']]])
        ->and(AclProject::query()->find(4)?->name)->toBe('Gemini');
});

class AclRowsPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('static')->records([['_key' => 'a', 'name' => 'Ada'], ['_key' => 'b', 'name' => 'Bea']])->columns([TextColumn::make('name')])
                ->toolbarActions([BulkAction::make('Mark')->key('mark')->action(static function (Collection $records): void {
                    AclLog::$log[] = ['mark', $records->all()];
                })]),
            Table::make('closure')->records(static fn (): array => [['_key' => 'x', 'name' => 'Xia'], ['_key' => 'y', 'name' => 'Yan']])->columns([TextColumn::make('name')])
                ->toolbarActions([BulkAction::make('Flag')->key('flag')->action(static function (Collection $records): void {
                    AclLog::$log[] = ['flag', $records->all()];
                })]),
        ];
    }
}

// v5's `getSelectedTableRecords()` on a table with no query (`HasBulkActions.php:241-253`): the rows themselves, not their keys.
it('hands a records() table\'s bulk closure the selected rows, as v5 does', function (): void {
    Page::route('acl-rows', AclRowsPage::class);

    $this->post('/acl-rows/'.Page::CALL_SEGMENT.'/mark?bulk=1', ['records' => ['b']])->assertRedirect();
    $this->post('/acl-rows/'.Page::CALL_SEGMENT.'/flag?bulk=1', ['records' => ['y', 'x']])->assertRedirect();

    expect(AclLog::$log)->toBe([
        ['mark', [['_key' => 'b', 'name' => 'Bea']]],
        ['flag', [['_key' => 'y', 'name' => 'Yan'], ['_key' => 'x', 'name' => 'Xia']]],
    ]);
});

class AclPresetsPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('presets')->query(AclProject::query())->columns([TextColumn::make('name')])
                ->recordActions([DeleteAction::make()])
                ->toolbarActions([DeleteBulkAction::make(), DeleteBulkAction::make()->key('deleteMine')->authorizeIndividualRecords(static fn (AclProject $record): bool => $record->name !== 'Gemini')]),
        ];
    }
}

// v5's presets carry their own closures (`actions/src/DeleteAction.php:52-60`, `DeleteBulkAction.php:81-114`), so they work on any table with a model.
it('runs DeleteAction and DeleteBulkAction on a plain page\'s table with their own closures and v5\'s notifications', function (): void {
    Page::route('acl-presets', AclPresetsPage::class);

    $envelope = $this->get('/acl-presets', ACL_INERTIA)->assertOk()->json('props.envelope');

    expect(aclFind($envelope, 'delete')['props']['action'] ?? null)->toBe('/acl-presets/'.Page::CALL_SEGMENT.'/delete/{key}')
        ->and(aclFind($envelope, 'delete')['props'])->not->toHaveKey('method')
        ->and(aclFind($envelope, 'deleteBulk')['props']['action'] ?? null)->toBe('/acl-presets/'.Page::CALL_SEGMENT.'/deleteBulk?bulk=1');

    $this->post('/acl-presets/'.Page::CALL_SEGMENT.'/delete/2')->assertRedirect();
    expect(array_column(Notification::flashed(), 'title'))->toBe(['Deleted']);

    $this->flushSession();
    $this->post('/acl-presets/'.Page::CALL_SEGMENT.'/deleteBulk?bulk=1', ['records' => ['1', '4']])->assertRedirect();
    expect(array_column(Notification::flashed(), 'title'))->toBe(['Deleted'])
        ->and(AclProject::query()->pluck('id')->all())->toBe([3]);
});

it('says how many a bulk preset could not process, as v5\'s partial failure title does', function (): void {
    Page::route('acl-presets', AclPresetsPage::class);
    AclProject::deleting(static fn (AclProject $project): bool => $project->name !== 'Apollo');

    $this->post('/acl-presets/'.Page::CALL_SEGMENT.'/deleteBulk?bulk=1', ['records' => ['1', '4']])->assertRedirect();

    $flashed = Notification::flashed();
    expect($flashed[0]['title'] ?? null)->toBe('Deleted 1 of 2')
        ->and($flashed[0]['status'])->toBe('warning')
        // v5's missingBulkProcessingFailureNotificationMessage() default (DeleteBulkAction.php:63-71).
        ->and($flashed[0]['body'] ?? null)->toBe('1 could not be deleted.')
        ->and(AclProject::query()->pluck('id')->all())->toBe([1, 2, 3]);
});

it('says how many a bulk preset was refused, as v5\'s missingBulkAuthorizationFailureNotificationMessage() default does', function (): void {
    Page::route('acl-presets', AclPresetsPage::class);

    $this->post('/acl-presets/'.Page::CALL_SEGMENT.'/deleteMine?bulk=1', ['records' => ['1', '4']])->assertRedirect();

    $flashed = Notification::flashed();
    expect($flashed[0]['title'] ?? null)->toBe('Deleted 1 of 2')
        ->and($flashed[0]['body'] ?? null)->toBe('You don\'t have permission to delete 1.');
});

it('keeps a preset an author pointed at a route of their own on that route', function (): void {
    expect(DeleteAction::make()->action('/projects/{key}')->hasCallback())->toBeFalse()
        ->and(DeleteAction::make()->toNode()['props'])->not->toHaveKey('action');
});

class AclPlacesPage extends Page
{
    protected function content(): array
    {
        $log = static fn (string $entry): Closure => static function () use ($entry): void {
            AclLog::$log[] = $entry;
        };

        return [
            Table::make('places')->query(AclProject::query())->columns([TextColumn::make('name')])
                ->headerActions([Action::make('Head')->key('head')->action($log('head'))])
                ->toolbarActions([Action::make('Tool')->key('tool')->action($log('tool'))]),
            Table::make('empty')->queryStringIdentifier('empty')->query(AclProject::query()->whereRaw('1 = 0'))->columns([TextColumn::make('name')])
                ->emptyStateActions([Action::make('Start')->key('start')->action($log('start'))]),
            Infolist::make()->record(AclProject::query()->find(4))->schema([
                Section::make('About')->headerActions([Action::make('Note')->key('note')->action(static function (AclProject $record): void {
                    AclLog::$log[] = ['note', $record->getKey()];
                })])->schema([TextEntry::make('name')]),
            ]),
        ];
    }
}

// The places ADR-0170 reached by the page's walk without a test of their own.
it('runs a table header, toolbar and empty state action and an infolist\'s action on the call route', function (): void {
    Page::route('acl-places', AclPlacesPage::class);

    $envelope = $this->get('/acl-places', ACL_INERTIA)->assertOk()->json('props.envelope');

    foreach (['head', 'tool', 'start', 'note'] as $key) {
        expect(aclFind($envelope, $key)['props']['action'] ?? null)->toBe('/acl-places/'.Page::CALL_SEGMENT.'/'.$key);
        $this->post('/acl-places/'.Page::CALL_SEGMENT.'/'.$key)->assertRedirect();
    }

    expect(AclLog::$log)->toBe(['head', 'tool', 'start', ['note', 4]]);
});

class AclCellPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('cells')->query(AclProject::query()->where('archived', false))->columns([
                TextColumn::make('name')->action(Action::make('Open cell')->key('open-cell')
                    ->hidden(static fn (AclProject $record): bool => $record->name === 'Locked')
                    ->action(static function (AclProject $record): void {
                        AclLog::$log[] = ['open-cell', $record->getKey()];
                    })),
            ]),
        ];
    }
}

// v5 caches a column's action among the table's actions (`tables/src/Table/Concerns/HasActions.php:55-74`) and mounts it under the table context with the row's key, as a row action.
it('runs a column\'s cell action on its row, refusing a row outside the query or one it is hidden for', function (): void {
    Page::route('acl-cell', AclCellPage::class);

    $envelope = $this->get('/acl-cell', ACL_INERTIA)->assertOk()->json('props.envelope');

    expect(aclFind($envelope, 'open-cell')['props']['action'] ?? null)->toBe('/acl-cell/'.Page::CALL_SEGMENT.'/open-cell/{key}');

    $this->post('/acl-cell/'.Page::CALL_SEGMENT.'/open-cell/3')->assertNotFound();
    $this->post('/acl-cell/'.Page::CALL_SEGMENT.'/open-cell/2')->assertNotFound();
    $this->post('/acl-cell/'.Page::CALL_SEGMENT.'/open-cell/4')->assertRedirect();

    expect(AclLog::$log)->toBe([['open-cell', 4]]);
});

class AclCellPresetPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('cells')->query(AclProject::query())->columns([
                TextColumn::make('name')->action(EditAction::make()->schema([TextInput::make('name')])),
            ]),
        ];
    }

    public function getDefaultActionAuthorizationResponse(Action $action): ?AuthResponse
    {
        return $action instanceof EditAction ? AuthResponse::deny('No edits') : null;
    }
}

// v5 caches a column's action among its table's actions (`tables/src/Table/Concerns/HasActions.php:55-74`), so the page's default authorization reaches it as any table action's.
it('asks the page\'s default authorization of a column\'s preset cell action', function (): void {
    Page::route('acl-cell-preset', AclCellPresetPage::class);

    $this->post('/acl-cell-preset/'.Page::CALL_SEGMENT.'/edit/1', ['name' => 'Changed'])->assertForbidden();

    expect(AclProject::query()->find(1)?->name)->toBe('Apollo');
});

// v5's parseAuthorizationArguments() (actions/src/Concerns/CanBeAuthorized.php:80-89) puts the record first, else getModel().
it('passes the model class to authorize() on an action holding no record, its own model() or its table\'s', function (): void {
    Gate::define('acl-create', static fn (?User $user, string $model): bool => $model === AclProject::class);

    expect(Action::make('Make')->model(AclProject::class)->authorize('acl-create')->isAuthorized())->toBeTrue()
        ->and(Action::make('Make')->authorize('acl-create')->tableModel(AclProject::class)->isAuthorized())->toBeTrue()
        ->and(Action::make('Make')->model(AclTask::class)->authorize('acl-create')->isAuthorized())->toBeFalse();

    Page::route('acl-made', AclMadePage::class);

    $this->post('/acl-made/'.Page::CALL_SEGMENT.'/make')->assertRedirect();

    expect(AclLog::$log)->toBe(['made']);
});

class AclMadePage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('made')->query(AclProject::query())->columns([TextColumn::make('name')])
                ->headerActions([Action::make('Make')->key('make')->authorize('acl-create')->action(static function (): void {
                    AclLog::$log[] = 'made';
                })]),
        ];
    }
}

class AclTitledPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('titled')->query(AclProject::query()->where('archived', false))->recordTitleAttribute('name')->columns([TextColumn::make('name')])
                ->recordActions([ViewAction::make()->schema([TextEntry::make('name')]), EditAction::make()->schema([TextInput::make('name')]), DeleteAction::make()]),
        ];
    }
}

// v5's ViewAction, EditAction and DeleteAction head their modal with getRecordTitle() (ViewAction.php:28, EditAction.php:34, DeleteAction.php:26), the table's title before the model label (InteractsWithRecord.php:153-179).
it('heads a bare preset\'s modal with the table\'s record title', function (): void {
    Page::route('acl-titled', AclTitledPage::class);

    $rows = $this->get('/acl-titled', ACL_INERTIA)->assertOk()->json('props.envelope.schema.children.0.props.rows');

    expect($rows[0]['_actionProps']['view']['modal']['heading'] ?? null)->toBe('View Apollo')
        ->and($rows[0]['_actionProps']['edit']['modal']['heading'] ?? null)->toBe('Edit Apollo')
        ->and($rows[0]['_actionProps']['delete']['modal']['heading'] ?? null)->toBe('Delete Apollo');
});
