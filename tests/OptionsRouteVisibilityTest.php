<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Utilities\Get;

/*
 * The options route answers only for a select the page would draw: a select or any ancestor that
 * is hidden or disabled without the reader's state serves nothing (M5). A visibility closure that
 * reads form state ($get) is the reader's own UI logic and is not consulted, since the route has
 * no state to ask it with; its twin below is the positive control that it still answers.
 */
class OvTeam extends Model
{
    protected $table = 'ov_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class OvUser extends Model
{
    protected $table = 'ov_users';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<OvTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(OvTeam::class, 'team_id');
    }
}

class OvProject extends Model
{
    protected $table = 'ov_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<OvUser, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(OvUser::class, 'project_id');
    }
}

function ovSelect(string $name): Select
{
    return Select::make($name)->relationship('team', 'name')->searchable();
}

class OvUserResource extends Resource
{
    protected static ?string $model = OvUser::class;

    protected static ?string $slug = 'ov-users';

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name'),
            ovSelect('open'),
            ovSelect('hidden')->visible(false),
            ovSelect('hidden_flag')->hidden(),
            ovSelect('hidden_on_edit')->hiddenOn('edit'),
            ovSelect('visible_on_create')->visibleOn('create'),
            ovSelect('closure_hidden')->hidden(fn (): bool => true),
            ovSelect('closure_shown')->hidden(fn (): bool => false),
            ovSelect('disabled')->disabled(),
            ovSelect('disabled_on_edit')->disabledOn('edit'),
            ovSelect('state_reading')->visible(fn (Get $get): bool => false),
            ovSelect('state_disabled')->disabled(fn (Get $get): bool => true),
            ovSelect('create_hidden')->hidden(fn (?OvUser $record): bool => true),
            ovSelect('typed_record')->hidden(fn (OvUser $record): bool => false),
            ovSelect('typed_disabled')->disabled(fn (OvUser $record): bool => false),
            ovSelect('edit_only')->hidden(fn (?OvUser $record): bool => $record === null),
            ovSelect('model_ok')->hidden(fn (?string $model): bool => $model !== OvUser::class),
            Section::make('Hidden')->hidden()->schema([
                ovSelect('in_hidden_section'),
            ]),
            Section::make('Slots')->schema([TextInput::make('note')])->headerActions([
                Action::make('Pick')->key('pick')->action('/ov-users/pick')->schema([ovSelect('slot_open')]),
                Action::make('Hidden pick')->key('hidden-pick')->action('/ov-users/hidden-pick')->hidden()->schema([ovSelect('slot_hidden')]),
                Action::make('Pick hidden')->key('pick-hidden')->action('/ov-users/pick-hidden')->schema([ovSelect('slot_inner_hidden')->hidden()]),
            ]),
            Section::make('Open')->schema([
                Grid::make(2)->schema([
                    Grid::make(2)->hidden()->schema([ovSelect('three_deep_hidden')]),
                    Grid::make(2)->schema([ovSelect('three_deep_open')]),
                ]),
            ]),
        ]);
    }

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }

    public static function table(Table $table): Table
    {
        return $table->query(OvUser::query())->columns([TextColumn::make('name')])
            ->recordActions([
                Action::make('Assign')->key('assign')->action('/ov-users/{key}')->schema([
                    ovSelect('act_open'),
                    ovSelect('act_hidden')->visible(false),
                    ovSelect('act_disabled')->disabled(),
                    ovSelect('act_by_row')->hidden(fn (OvUser $record): bool => $record->getAttribute('name') === 'Ada'),
                    Section::make('Hidden')->hidden()->schema([ovSelect('act_deep_hidden')]),
                ]),
                Action::make('Hfr')->key('hfr')->action('/ov-users/{key}/hfr')->hiddenForRecord(fn (OvUser $record): bool => true)->schema([ovSelect('hfr_sel')]),
                Action::make('Rha')->key('rha')->action('/ov-users/{key}/rha')->hidden(fn (OvUser $record): bool => true)->schema([ovSelect('rha_sel')]),
                Action::make('Dis')->key('dis')->action('/ov-users/{key}/dis')->disabled()->schema([ovSelect('dis_sel')]),
                ActionGroup::make([
                    Action::make('In group')->key('ingroup')->action('/ov-users/{key}/ing')->schema([ovSelect('ing_sel')]),
                ])->key('grp')->hidden(fn (OvUser $record): bool => true),
            ])
            ->toolbarActions([
                BulkAction::make('Move')->key('move')->action('/ov-users/move')->schema([
                    ovSelect('bulk_open'),
                    ovSelect('bulk_hidden')->hidden(),
                ]),
            ]);
    }
}

class OvProjectResource extends Resource
{
    protected static ?string $model = OvProject::class;

    protected static ?string $slug = 'ov-projects';

    public static function form(Form $form): Form
    {
        return $form;
    }

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }

    public static function table(Table $table): Table
    {
        return $table->query(OvProject::query())->columns([TextColumn::make('name')]);
    }
}

class OvRequest extends FormRequest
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

class OvMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $storeRequest = OvRequest::class;

    protected static ?string $updateRequest = OvRequest::class;

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')])->recordActions([
            Action::make('Assign')->key('assign')->action('/ov/assign/{key}')->schema([
                ovSelect('act_open'),
                ovSelect('act_hidden')->visible(false),
            ]),
            Action::make('Dis')->key('dis')->action('/ov/dis/{key}')->disabled()->schema([ovSelect('dis_sel')]),
            ActionGroup::make([
                Action::make('In group')->key('ingroup')->action('/ov/ing/{key}')->schema([ovSelect('ing_sel')]),
            ])->key('grp')->hidden(fn (OvUser $record): bool => true),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            ovSelect('open'),
            ovSelect('hidden')->hidden(),
            ovSelect('disabled')->disabled(),
            Section::make('Hidden')->hidden()->schema([Grid::make(2)->schema([ovSelect('deep_hidden')])]),
            ovSelect('visible_on_create')->visibleOn('create'),
            ovSelect('model_ok')->hidden(fn (?string $model): bool => $model !== OvUser::class),
            ovSelect('edit_only')->hidden(fn (?OvUser $record): bool => $record === null),
        ]);
    }
}

beforeEach(function (): void {
    Schema::create('ov_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('ov_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('team_id')->nullable();
        $table->foreignId('project_id')->nullable();
    });
    Schema::create('ov_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    OvProject::insert([['id' => 1, 'name' => 'Apollo']]);

    OvTeam::insert([['id' => 1, 'name' => 'Secret Platform'], ['id' => 2, 'name' => 'Secret Design']]);
    OvUser::insert([['id' => 1, 'name' => 'Ada', 'team_id' => 1, 'project_id' => 1], ['id' => 2, 'name' => 'Bob', 'team_id' => 2, 'project_id' => 1]]);

    OvUserResource::routes();
    OvProjectResource::routes();
    OvMembersRelationManager::routes(OvProjectResource::class);
});

afterEach(function (): void {
    Schema::dropIfExists('ov_projects');
    Schema::dropIfExists('ov_users');
    Schema::dropIfExists('ov_teams');
});

it('answers for a select the page draws', function (string $field, string $path): void {
    $this->get("/ov-users/options/{$field}{$path}?search=secret")->assertOk()->assertJsonCount(2);
})->with([
    'a plain select on create' => ['open', ''],
    'a plain select on edit' => ['open', '/1'],
    'visibleOn create, on create' => ['visible_on_create', ''],
    'hiddenOn edit, on create' => ['hidden_on_edit', ''],
    'disabledOn edit, on create' => ['disabled_on_edit', ''],
    'a closure that says shown' => ['closure_shown', ''],
    'a select in an open section and grid' => ['three_deep_open', ''],
    'a select in a slot action modal' => ['slot_open', ''],
    'a state reading visibility closure, which is the reader\'s own UI logic' => ['state_reading', ''],
    'a state reading disabled closure' => ['state_disabled', ''],
    'a closure reading the model' => ['model_ok', ''],
    'edit only, on edit' => ['edit_only', '/1'],
    'a typed record closure, with the record it asks for' => ['typed_record', '/1'],
    'a typed record disabled closure, with the record' => ['typed_disabled', '/1'],
]);

it('answers nothing for a select the page hides or disables', function (string $field, string $path): void {
    $this->get("/ov-users/options/{$field}{$path}?search=secret")->assertNotFound();
})->with([
    'visible(false)' => ['hidden', ''],
    'visible(false) on edit' => ['hidden', '/1'],
    'hidden()' => ['hidden_flag', ''],
    'hiddenOn edit, on edit' => ['hidden_on_edit', '/1'],
    'visibleOn create, on edit' => ['visible_on_create', '/1'],
    'a closure that says hidden' => ['closure_hidden', ''],
    'disabled()' => ['disabled', ''],
    'disabledOn edit, on edit' => ['disabled_on_edit', '/1'],
    'a select in a hidden section' => ['in_hidden_section', ''],
    'a closure hiding on create, on create' => ['create_hidden', ''],
    'edit only, on create' => ['edit_only', ''],
    'a typed record closure with none held fails closed' => ['typed_record', ''],
    'a typed record disabled closure with none held fails closed' => ['typed_disabled', ''],
    'a select in a hidden slot action modal' => ['slot_hidden', ''],
    'a hidden select in a slot action modal' => ['slot_inner_hidden', ''],
    'a select three levels under a hidden grid' => ['three_deep_hidden', ''],
]);

it('answers for a select inside a row or bulk action modal, and nothing for a hidden or disabled one', function (string $query, int $status): void {
    $this->get("/ov-users/options/{$query}")->assertStatus($status);
})->with([
    'a row action select, no row' => ['act_open?search=secret', 200],
    'a row action select, named row' => ['act_open?search=secret&action=assign&row=1', 200],
    'a bulk action select' => ['bulk_open?search=secret', 200],
    'a hidden row action select, no row' => ['act_hidden?search=secret', 404],
    'a hidden row action select, named row' => ['act_hidden?search=secret&action=assign&row=1', 404],
    'a disabled row action select' => ['act_disabled?search=secret&action=assign&row=1', 404],
    'a select under a hidden section in the row modal' => ['act_deep_hidden?search=secret&action=assign&row=1', 404],
    'a hidden bulk action select' => ['bulk_hidden?search=secret', 404],
    'hiddenForRecord action, no row' => ['hfr_sel?search=secret', 404],
    'hiddenForRecord action, named row' => ['hfr_sel?search=secret&action=hfr&row=1', 404],
    'record hidden action, no row' => ['rha_sel?search=secret', 404],
    'group hidden per row, no row' => ['ing_sel?search=secret', 404],
    'group hidden per row, named row' => ['ing_sel?search=secret&action=ingroup&row=1', 404],
    'disabled action, no row' => ['dis_sel?search=secret', 404],
    'disabled action, named row' => ['dis_sel?search=secret&action=dis&row=1', 404],
    'a select the row modal hides for that row' => ['act_by_row?search=secret&action=assign&row=1', 404],
    'the same select on a row that keeps it' => ['act_by_row?search=secret&action=assign&row=2', 200],
]);

it('holds the relation manager\'s options route to the same rule', function (string $query, int $status): void {
    $this->get("/ov-projects/1/members/options/{$query}")->assertStatus($status);
})->with([
    'a plain form select on create' => ['open?search=secret', 200],
    'a plain form select on edit' => ['open?search=secret&row=1', 200],
    'visibleOn create, on create' => ['visible_on_create?search=secret', 200],
    'a row action select' => ['act_open?search=secret&action=assign&row=1', 200],
    'a hidden form select' => ['hidden?search=secret', 404],
    'a hidden form select on edit' => ['hidden?search=secret&row=1', 404],
    'a disabled form select' => ['disabled?search=secret', 404],
    'a form select under a hidden section and grid' => ['deep_hidden?search=secret', 404],
    'visibleOn create, on edit' => ['visible_on_create?search=secret&row=1', 404],
    'a hidden row action select' => ['act_hidden?search=secret&action=assign&row=1', 404],
    'a closure reading the model' => ['model_ok?search=secret', 200],
    'edit only, on create' => ['edit_only?search=secret', 404],
    'edit only, on edit' => ['edit_only?search=secret&row=1', 200],
    'a disabled row action, named row' => ['dis_sel?search=secret&action=dis&row=1', 404],
    'a group hidden per row, named row' => ['ing_sel?search=secret&action=ingroup&row=1', 404],
]);
