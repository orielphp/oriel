<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\OptionSearch;

/*
 * The key select's async options. The options route carries the type selector's state as `type`,
 * and the server resolves it against the declared types by alias and nothing else: a class name,
 * an undeclared alias, an embedded type's alias or an empty one answers 404, as an undeclared
 * field does. The search runs the type's own query, LIKE-escaped, limited, over its declared
 * columns only, and the ADR-0121 gate holds for the key select's ancestors and for the type
 * selector beside it.
 */
class MtsPerson extends Model
{
    protected $table = 'mts_people';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<MtsTeam, $this> */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(MtsTeam::class, 'team_id');
    }
}

class MtsTeam extends Model
{
    protected $table = 'mts_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class MtsTask extends Model
{
    protected $table = 'mts_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

function mtsPerson(): Type
{
    return Type::make(MtsPerson::class)
        ->alias('person')
        ->label('Person')
        ->titleAttribute('name')
        ->modifyOptionsQueryUsing(fn (Builder $query): Builder => $query->where('archived', false));
}

function mtsTeam(): Type
{
    return Type::make(MtsTeam::class)->alias('team')->label('Team')->options([1 => 'Embedded Platform']);
}

function mtsDbPicker(string $name): MorphToSelect
{
    return MorphToSelect::make($name)->searchable()->types([mtsPerson(), Type::make(MtsTeam::class)->alias('team')->titleAttribute('name')]);
}

function mtsPicker(string $name): MorphToSelect
{
    return MorphToSelect::make($name)->searchable()->types([mtsPerson(), mtsTeam()]);
}

class MtsUpdateRequest extends FormRequest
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

class MtsTaskResource extends Resource
{
    protected static ?string $model = MtsTask::class;

    protected static ?string $slug = 'mts-tasks';

    protected static ?string $updateRequest = MtsUpdateRequest::class;

    public static int $limit = 50;

    public static function form(Form $form): Form
    {
        return $form->schema([
            mtsPicker('assignable')->optionsLimit(static::$limit),
            MorphToSelect::make('owner')->searchable()->types([
                mtsPerson()->searchColumns(['name', 'email']),
                Type::make(MtsTeam::class)->alias('team')->titleAttribute('name'),
            ]),
            mtsPicker('hidden_pick')->hidden(),
            mtsPicker('typeless')->modifyTypeSelectUsing(fn (Select $select): Select => $select->hidden()),
            mtsPicker('locked')->modifyTypeSelectUsing(fn (Select $select): Select => $select->disabled()),
            mtsDbPicker('pin')->modifyTypeSelectUsing(fn (Select $select): Select => $select->disabled()),
            mtsDbPicker('edit_pin')->modifyTypeSelectUsing(fn (Select $select): Select => $select->disabledOn('edit')),
            mtsDbPicker('open_pin'),
            MorphToSelect::make('related')->searchable()->types([mtsPerson()->searchColumns(['employer.name'])->forceSearchCaseInsensitive()]),
            MorphToSelect::make('forced')->searchable()->types([mtsPerson()->forceSearchCaseInsensitive()]),
            mtsDbPicker('veiled')->modifyTypeSelectUsing(fn (Select $select): Select => $select->hidden()),
            mtsPicker('state_locked')->modifyTypeSelectUsing(fn (Select $select): Select => $select->disabled(fn (Get $get): bool => true)),
            mtsPicker('key_locked')->modifyKeySelectUsing(fn (Select $select): Select => $select->disabled()),
            MorphToSelect::make('custom')->searchable()->types([
                Type::make(MtsPerson::class)->alias('person')
                    ->getSearchResultsUsing(fn (string $search): array => ['c-'.$search => 'Custom '.$search])
                    ->getOptionLabelUsing(fn (mixed $value): string => 'Label for '.$value),
            ]),
            MorphToSelect::make('labelled')->searchable()->types([
                mtsPerson()->getOptionLabelFromRecordUsing(fn (MtsPerson $record): string => strtoupper((string) $record->getAttribute('name'))),
            ]),
        ]);
    }

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EditRecord::class];
    }

    public static function table(Table $table): Table
    {
        return $table->query(MtsTask::query())->columns([TextColumn::make('id')])
            ->recordActions([
                Action::make('Reassign')->key('reassign')->action('/mts-tasks/{key}/reassign')->schema([mtsPicker('row_pick')]),
            ]);
    }
}

function mtsKeySelect(array $state, ?MtsTask $record = null): array
{
    $form = MtsTaskResource::form(Form::make('/mts-tasks'))->reactive('/mts-tasks/_oriel/reactive');
    $form->record($record);
    MtsTaskResource::prepareForm($form);
    $form->state(FormState::make($state));

    return $form->toNode()['children'][0]['children'][1]['props'];
}

beforeEach(function (): void {
    Schema::create('mts_people', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email')->nullable();
        $table->string('note')->nullable();
        $table->boolean('archived')->default(false);
        $table->unsignedBigInteger('team_id')->nullable();
    });
    Schema::create('mts_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('mts_tasks', function (Blueprint $table): void {
        $table->id();
        $table->nullableMorphs('assignable');
        $table->nullableMorphs('owner');
        $table->nullableMorphs('pin');
        $table->nullableMorphs('edit_pin');
        $table->nullableMorphs('open_pin');
        $table->nullableMorphs('veiled');
    });

    MtsPerson::insert([
        ['id' => 1, 'name' => 'Ada Lovelace', 'email' => 'ada@example.test', 'note' => 'needle', 'archived' => false],
        ['id' => 2, 'name' => 'Grace Hopper', 'email' => 'grace@example.test', 'note' => null, 'archived' => false],
        ['id' => 3, 'name' => 'Archived Adams', 'email' => null, 'note' => null, 'archived' => true],
        ['id' => 4, 'name' => '100% Ada', 'email' => null, 'note' => null, 'archived' => false],
    ]);
    MtsTeam::insert([['id' => 1, 'name' => 'Platform'], ['id' => 2, 'name' => 'Design']]);
    MtsTask::insert([
        ['id' => 1, 'assignable_type' => 'person', 'assignable_id' => 2, 'owner_type' => 'person', 'owner_id' => 1, 'pin_type' => 'person', 'pin_id' => 1, 'edit_pin_type' => 'person', 'edit_pin_id' => 1, 'open_pin_type' => 'person', 'open_pin_id' => 1, 'veiled_type' => 'person', 'veiled_id' => 1],
    ]);
    MtsTask::insert([['id' => 2]]);

    MtsTaskResource::$limit = 50;
    MtsTaskResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('mts_people');
    Schema::dropIfExists('mts_teams');
    Schema::dropIfExists('mts_tasks');
});

// ---- the wire: the discriminator rides the existing optionsUrl ----

it('points the key select at the options route with the chosen type as the discriminator', function () {
    $key = mtsKeySelect(['assignable_type' => 'person']);

    expect($key['optionsUrl'])->toBe('/mts-tasks/options/assignable_id?type=person')
        ->and($key)->not->toHaveKey('disabled');
});

// The positive control for the URL above, and its two suppressions: an embedded type rides the
// node with no URL, and no type at all has nothing to search.
it('carries no options URL for an embedded type, nor before a type is chosen', function () {
    $team = mtsKeySelect(['assignable_type' => 'team']);
    $none = mtsKeySelect([]);

    expect($team)->not->toHaveKey('optionsUrl')
        ->and($team['options'])->toBe([['value' => 1, 'label' => 'Embedded Platform']])
        ->and($none)->not->toHaveKey('optionsUrl')
        ->and($none['disabled'])->toBeTrue();
});

it('appends the discriminator after a query the url already carries, as a row action url does', function () {
    $field = mtsPicker('assignable')->modifyKeySelectUsing(fn (Select $select): Select => $select->optionsUrl('/mts-tasks/options/assignable_id?action=reassign&row=1'));
    $form = Form::make('/tasks')->reactive('/r')->schema([$field])->state(FormState::make(['assignable_type' => 'person']));

    expect($form->toNode()['children'][0]['children'][1]['props']['optionsUrl'])->toBe('/mts-tasks/options/assignable_id?action=reassign&row=1&type=person');

    $this->get('/mts-tasks/options/row_pick_id?action=reassign&row=1&type=person&search=ada')
        ->assertOk()
        ->assertExactJson([['value' => 4, 'label' => '100% Ada'], ['value' => 1, 'label' => 'Ada Lovelace']]);
});

// An edit names a record no first page need hold: the label resolves through the type's own query.
it('labels the stored key on an edit through the type, without the key being in any page', function () {
    $key = mtsKeySelect(['assignable_type' => 'person', 'assignable_id' => 2], MtsTask::query()->find(1));

    expect($key['selectedOptions'])->toBe([['value' => 2, 'label' => 'Grace Hopper']])
        ->and($key['options'])->toBe([]);
});

it('labels through the type modifyOptionsQueryUsing, so an out-of-scope key gets no label', function () {
    $key = mtsKeySelect(['assignable_type' => 'person', 'assignable_id' => 3]);

    expect($key)->not->toHaveKey('selectedOptions');
});

// ---- the route ----

it('searches the chosen type through the options route', function () {
    $this->get('/mts-tasks/options/assignable_id?type=person&search=ada')
        ->assertOk()
        ->assertExactJson([['value' => 4, 'label' => '100% Ada'], ['value' => 1, 'label' => 'Ada Lovelace']]);
});

it('answers the discriminator rather than the record the edit route names', function () {
    $this->get('/mts-tasks/options/owner_id/1?type=team&search=plat')
        ->assertOk()
        ->assertExactJson([['value' => 1, 'label' => 'Platform']]);

    $this->get('/mts-tasks/options/owner_id/1?type=person&search=grace')
        ->assertOk()
        ->assertExactJson([['value' => 2, 'label' => 'Grace Hopper']]);
});

it('runs modifyOptionsQueryUsing on the server, so an archived record is never offered', function () {
    $this->get('/mts-tasks/options/assignable_id?type=person&search=adams')->assertOk()->assertExactJson([]);
    // Positive control: the same term finds the record on a type with no scope.
    $this->get('/mts-tasks/options/assignable_id?type=person&search=grace')->assertOk()->assertJsonCount(1);
});

it('escapes the search term, so a wildcard matches itself', function () {
    $this->get('/mts-tasks/options/assignable_id?type=person&search=%25')
        ->assertOk()
        ->assertExactJson([['value' => 4, 'label' => '100% Ada']]);

    $this->get('/mts-tasks/options/assignable_id?type=person&search=_')->assertOk()->assertExactJson([]);
});

it('searches the declared columns and no other', function () {
    // `note` is on the table and declared nowhere.
    $this->get('/mts-tasks/options/owner_id?type=person&search=needle')->assertOk()->assertExactJson([]);
    // Positive control: a declared searchColumns() entry matches.
    $this->get('/mts-tasks/options/owner_id?type=person&search=grace%40')->assertOk()->assertExactJson([['value' => 2, 'label' => 'Grace Hopper']]);
    // The title attribute alone, where searchColumns() is not declared.
    $this->get('/mts-tasks/options/assignable_id?type=person&search=grace%40')->assertOk()->assertExactJson([]);
});

it('limits the results on the server, at 50 by default and at optionsLimit()', function () {
    MtsPerson::insert(array_map(fn (int $i): array => ['name' => "Bulk {$i}", 'archived' => false], range(1, 60)));

    $this->get('/mts-tasks/options/assignable_id?type=person&search=bulk')->assertOk()->assertJsonCount(50);

    MtsTaskResource::$limit = 3;

    $this->get('/mts-tasks/options/assignable_id?type=person&search=bulk')->assertOk()->assertJsonCount(3);
});

it('refuses every discriminator that is not a declared async type alias', function (string $query) {
    $this->get("/mts-tasks/options/assignable_id?search=a{$query}")->assertNotFound();
})->with([
    'missing' => [''],
    'empty' => ['&type='],
    'undeclared' => ['&type=robot'],
    'a class name in the alias slot' => ['&type='.urlencode(MtsPerson::class)],
    'an undeclared class' => ['&type='.urlencode(MtsTask::class)],
    'a table name' => ['&type=mts_people'],
    'an embedded type' => ['&type=team'],
    'an array' => ['&type[]=person'],
    'a case variant' => ['&type=Person'],
]);

it('answers 404 for a hidden picker, and 200 for the visible control beside it', function () {
    $this->get('/mts-tasks/options/hidden_pick_id?type=person&search=ada')->assertNotFound();
    $this->get('/mts-tasks/options/assignable_id?type=person&search=ada')->assertOk();
});

it('answers 404 when the type selector is hidden, or disabled with no record to read the type from', function (string $field) {
    $this->get("/mts-tasks/options/{$field}?type=person&search=ada")->assertNotFound();
})->with(['typeless_id', 'locked_id', 'key_locked_id', 'pin_id', 'veiled_id']);

// A type selector disabled on the page cannot name its type, so the stored type of the record the
// route carries is the discriminator and the request may only repeat it.
it('answers a disabled type selector from the stored type of the record, when the request repeats it', function (string $field) {
    $this->get("/mts-tasks/options/{$field}/1?type=person&search=ada")
        ->assertOk()
        ->assertExactJson([['value' => 4, 'label' => '100% Ada'], ['value' => 1, 'label' => 'Ada Lovelace']]);
})->with(['pin_id', 'edit_pin_id']);

it('refuses a type the record does not hold, whatever else the request names', function (string $query) {
    $this->get("/mts-tasks/options/pin_id/1?search=pl{$query}")->assertNotFound();
    $this->get("/mts-tasks/options/edit_pin_id/1?search=pl{$query}")->assertNotFound();
})->with([
    'another declared type that reads its model' => ['&type=team'],
    'an undeclared type' => ['&type=robot'],
    'an empty type' => ['&type='],
    'no type' => [''],
    'an array' => ['&type[]=person'],
    'a case variant' => ['&type=Person'],
    'a class name' => ['&type='.MtsPerson::class],
]);

it('never widens what the record says, nor invents a type for a record that holds none', function () {
    // Record 2 stores no type at all.
    $this->get('/mts-tasks/options/pin_id/2?type=person&search=ada')->assertNotFound();
    $this->get('/mts-tasks/options/pin_id/2?type=team&search=pl')->assertNotFound();
    // A record that does not exist.
    $this->get('/mts-tasks/options/pin_id/99?type=person&search=ada')->assertNotFound();
    // Positive control: the record that holds the type answers.
    $this->get('/mts-tasks/options/pin_id/1?type=person&search=ada')->assertOk();
});

it('answers 404 for a hidden type selector even when the request matches the record', function () {
    $this->get('/mts-tasks/options/veiled_id/1?type=person&search=ada')->assertNotFound();
});

// The previous behaviour, kept: an enabled type selector takes its discriminator from the request,
// with or without a record, and the record's own stored type does not bind it.
it('keeps an enabled type selector answering from the request alone', function () {
    $this->get('/mts-tasks/options/open_pin_id?type=team&search=plat')->assertOk()->assertExactJson([['value' => 1, 'label' => 'Platform']]);
    $this->get('/mts-tasks/options/open_pin_id/1?type=team&search=plat')->assertOk()->assertExactJson([['value' => 1, 'label' => 'Platform']]);
    $this->get('/mts-tasks/options/open_pin_id/2?type=person&search=ada')->assertOk()->assertJsonCount(2);
});

// A type selector disabled only by disabledOn('edit') is enabled on the create page, where the
// record is absent and the request names the type.
it('answers a type selector disabled on edit by the request on the create page', function () {
    $this->get('/mts-tasks/options/edit_pin_id?type=person&search=ada')->assertOk()->assertJsonCount(2);
});

// A type selector disabled by a closure over $get is the reader's own interface logic, which the
// route has no state to ask (ADR-0121 D1), so it answers like an enabled one.
it('answers when the type selector is disabled by a state-reading closure', function () {
    $this->get('/mts-tasks/options/state_locked_id?type=person&search=ada')->assertOk()->assertJsonCount(2);
});

it('serves a type getSearchResultsUsing() with the term, and labels through its getOptionLabelUsing()', function () {
    $this->get('/mts-tasks/options/custom_id?type=person&search=zed')
        ->assertOk()
        ->assertExactJson([['value' => 'c-zed', 'label' => 'Custom zed']]);

    $form = MtsTaskResource::form(Form::make('/mts-tasks'))->reactive('/r');
    MtsTaskResource::prepareForm($form);
    $form->state(FormState::make(['custom_type' => 'person', 'custom_id' => 'c-9']));

    $fieldsets = array_values(array_filter($form->toNode()['children'], fn (array $node): bool => ($node['children'][1]['props']['name'] ?? null) === 'custom_id'));

    expect($fieldsets[0]['children'][1]['props']['selectedOptions'])->toBe([['value' => 'c-9', 'label' => 'Label for c-9']]);
});

it('labels search results through getOptionLabelFromRecordUsing()', function () {
    $this->get('/mts-tasks/options/labelled_id?type=person&search=grace')
        ->assertOk()
        ->assertExactJson([['value' => 2, 'label' => 'GRACE HOPPER']]);
});

// ---- validation: the async key must be one the chosen type's query returns ----

it('validates an async key against the chosen type query, and an embedded one against its options', function () {
    $validate = function (array $body): array {
        $form = MtsTaskResource::form(Form::make('/mts-tasks'));
        $request = Request::create('/mts-tasks', 'POST', $body);

        $rules = array_intersect_key($form->getValidationRules($request), array_flip(['assignable_type', 'assignable_id']));

        return Validator::make($body, $rules)->validate();
    };

    expect($validate(['assignable_type' => 'person', 'assignable_id' => 2]))->toBe(['assignable_type' => 'person', 'assignable_id' => 2])
        ->and($validate(['assignable_type' => 'team', 'assignable_id' => 1]))->toBe(['assignable_type' => 'team', 'assignable_id' => 1])
        ->and($validate(['assignable_type' => null, 'assignable_id' => null]))->toBe(['assignable_type' => null, 'assignable_id' => null])
        ->and(fn () => $validate(['assignable_type' => 'person', 'assignable_id' => 3]))->toThrow(ValidationException::class)
        ->and(fn () => $validate(['assignable_type' => 'person', 'assignable_id' => 99]))->toThrow(ValidationException::class)
        ->and(fn () => $validate(['assignable_type' => 'team', 'assignable_id' => 2]))->toThrow(ValidationException::class)
        ->and(fn () => $validate(['assignable_type' => null, 'assignable_id' => 2]))->toThrow(ValidationException::class);
});

it('judges the key of a locked type selector against the stored type, not the posted one', function () {
    $validate = function (array $body): array {
        $form = Form::make('/mts-tasks')
            ->schema([mtsDbPicker('pin')->modifyTypeSelectUsing(fn (Select $select): Select => $select->disabled())])
            ->record(MtsTask::query()->find(1))
            ->operation(Operation::Edit);
        $rules = array_intersect_key($form->getValidationRules(Request::create('/mts-tasks/1', 'PUT', $body)), array_flip(['pin_id']));

        return Validator::make($body, $rules)->validate();
    };

    // 4 is a person only (the team table ends at 2), so it passes only against the stored type.
    expect($validate(['pin_type' => 'team', 'pin_id' => 4]))->toBe(['pin_id' => 4])
        ->and(fn () => $validate(['pin_type' => 'person', 'pin_id' => 99]))->toThrow(ValidationException::class)
        ->and(fn () => $validate(['pin_type' => 'team', 'pin_id' => 3]))->toThrow(ValidationException::class);
});

// ---- the builder ----

it('embeds a query-backed type capped at optionsLimit when the picker is not searchable, with no route', function () {
    $field = MorphToSelect::make('assignable')->optionsLimit(1)->types([mtsPerson()]);
    $form = Form::make('/tasks')->reactive('/tasks/_oriel/reactive')->schema([$field])
        ->state(FormState::make(['assignable_type' => 'person']));

    $key = $form->toNode()['children'][0]['children'][1]['props'];

    expect($key['options'])->toBe([['value' => 4, 'label' => '100% Ada']])
        ->and($key)->not->toHaveKey('optionsUrl');
});

it('validates a stored key beyond the first page on a picker that is not searchable', function () {
    $field = MorphToSelect::make('plain')->optionsLimit(1)->types([mtsPerson(), mtsTeam()]);
    $form = Form::make('/tasks')->schema([$field]);

    $validate = function (array $body) use ($form): array {
        $rules = array_intersect_key($form->getValidationRules(Request::create('/tasks', 'POST', $body)), array_flip(['plain_type', 'plain_id']));

        return Validator::make($body, $rules)->validate();
    };

    expect($validate(['plain_type' => 'person', 'plain_id' => 2]))->toBe(['plain_type' => 'person', 'plain_id' => 2])
        ->and($validate(['plain_type' => 'team', 'plain_id' => 1]))->toBe(['plain_type' => 'team', 'plain_id' => 1])
        ->and(fn () => $validate(['plain_type' => 'person', 'plain_id' => 3]))->toThrow(ValidationException::class)
        ->and(fn () => $validate(['plain_type' => 'team', 'plain_id' => 2]))->toThrow(ValidationException::class)
        ->and(fn () => $validate(['plain_type' => null, 'plain_id' => 2]))->toThrow(ValidationException::class);
});

it('hands the two selects to modifyTypeSelectUsing() and modifyKeySelectUsing()', function () {
    $field = MorphToSelect::make('assignable')
        ->types([mtsTeam()])
        ->modifyTypeSelectUsing(fn (Select $select): Select => $select->placeholder('Pick a kind'))
        ->modifyKeySelectUsing(fn (Select $select): Select => $select->placeholder('Pick a record'));

    $children = Form::make('/tasks')->reactive('/r')->schema([$field])->toNode()['children'][0]['children'];

    expect($children[0]['props']['placeholder'])->toBe('Pick a kind')
        ->and($children[1]['props']['placeholder'])->toBe('Pick a record');
});

it('hands the toggle bar to modifyTypeSelectUsing() as toggleButtons', function () {
    $field = MorphToSelect::make('assignable')
        ->typeSelectToggleButtons()
        ->types([mtsTeam()])
        ->modifyTypeSelectUsing(fn (ToggleButtons $toggleButtons): ToggleButtons => $toggleButtons->inline(false));

    expect(Form::make('/tasks')->reactive('/r')->schema([$field])->toNode()['children'][0]['children'][0]['props'])->not->toHaveKey('inline');
});

it('refuses an empty type alias at declaration', function () {
    expect(fn () => Type::make(MtsPerson::class)->alias(''))->toThrow(InvalidArgumentException::class, 'alias');
    expect(Type::make(MtsPerson::class)->alias('person')->resolvedAlias())->toBe('person');
});

it('refuses a type that declares both embedded options and a title attribute', function () {
    expect(fn () => Type::make(MtsPerson::class)->options([1 => 'A'])->titleAttribute('name'))
        ->toThrow(InvalidArgumentException::class, 'both');
    expect(fn () => Type::make(MtsPerson::class)->titleAttribute('name')->options([1 => 'A']))
        ->toThrow(InvalidArgumentException::class, 'both');
});

it('refuses a search-only type on a picker that is not searchable', function () {
    $field = MorphToSelect::make('assignable')->types([
        Type::make(MtsPerson::class)->alias('person')->getSearchResultsUsing(fn (): array => []),
    ]);

    expect(fn () => Form::make('/tasks')->reactive('/r')->schema([$field])->state(FormState::make(['assignable_type' => 'person']))->toNode())
        ->toThrow(InvalidArgumentException::class, 'searchable()');
});

// ---- Type::modifyKeySelectUsing(): one key select, the chosen type's callback ----

function mtsModifiedPicker(): MorphToSelect
{
    return MorphToSelect::make('subject')
        ->modifyKeySelectUsing(fn (Select $select): Select => $select->helperText('picker-wide'))
        ->types([
            mtsPerson()->modifyKeySelectUsing(fn (Select $select): Select => $select->placeholder('Pick a person')->required()),
            Type::make(MtsTeam::class)->alias('team')->titleAttribute('name')
                ->modifyKeySelectUsing(fn (Select $select): Select => $select->placeholder('Pick a team')->hint('team hint')),
        ]);
}

/** @return array<string, mixed> */
function mtsModifiedKey(Form $form, array $state): array
{
    return $form->state(FormState::make($state))->toNode()['children'][0]['children'][1]['props'];
}

it('runs the chosen type callback on the key select and no other type callback', function () {
    $form = Form::make('/tasks')->reactive('/r')->schema([mtsModifiedPicker()]);

    $person = mtsModifiedKey($form, ['subject_type' => 'person']);
    $team = mtsModifiedKey($form, ['subject_type' => 'team']);
    $none = mtsModifiedKey($form, []);

    expect($person['placeholder'])->toBe('Pick a person')
        ->and($person)->not->toHaveKey('hint')
        ->and($team['placeholder'])->toBe('Pick a team')
        ->and($team['hint'])->toBe('team hint')
        // Serialized second on the same form: nothing the person callback set is left behind.
        ->and($team)->not->toHaveKey('required')
        ->and($none)->not->toHaveKey('placeholder')
        ->and($none)->not->toHaveKey('hint');
});

it('runs the picker wide callback first, then the type callback, for every type', function () {
    $form = Form::make('/tasks')->reactive('/r')->schema([mtsModifiedPicker()]);

    expect(mtsModifiedKey($form, ['subject_type' => 'person'])['helperText'])->toBe('picker-wide')
        ->and(mtsModifiedKey($form, ['subject_type' => 'team'])['helperText'])->toBe('picker-wide')
        ->and(mtsModifiedKey($form, [])['helperText'])->toBe('picker-wide');
});

it('re-resolves the type callback on the reactive round trip when the type changes', function () {
    $form = Form::make('/tasks')->reactive('/r')->schema([mtsModifiedPicker()]);

    $node = $form->state(FormState::make(['subject_type' => 'team', 'subject_id' => null], 'subject_type'))->toNode();

    expect($node['children'][0]['children'][1]['props']['placeholder'])->toBe('Pick a team');
});

it('validates with the chosen type callback, so a rule a callback adds binds that type alone', function () {
    $rules = function (string $type): array {
        $form = Form::make('/tasks')->schema([mtsModifiedPicker()]);
        $body = ['subject_type' => $type, 'subject_id' => null];

        return $form->getValidationRules(Request::create('/tasks', 'POST', $body))['subject_id'];
    };

    expect($rules('person'))->toContain('required')
        ->and($rules('team'))->not->toContain('required');
});

// ---- Type::forceSearchCaseInsensitive() ----

it('follows v5 by default, forcing case folding on PostgreSQL only, and takes an explicit answer', function () {
    $plain = mtsPerson();

    expect($plain->searchesCaseInsensitively('pgsql'))->toBeTrue()
        ->and($plain->searchesCaseInsensitively('mysql'))->toBeFalse()
        ->and($plain->searchesCaseInsensitively('sqlite'))->toBeFalse()
        ->and($plain->forceSearchCaseInsensitive()->searchesCaseInsensitively('mysql'))->toBeTrue()
        ->and($plain->forceSearchCaseInsensitive(false)->searchesCaseInsensitively('pgsql'))->toBeFalse()
        ->and($plain->forceSearchCaseInsensitive(null)->searchesCaseInsensitively('pgsql'))->toBeTrue();
});

it('compiles lower(column) against the lowered term per driver when forced, and the plain comparison when not', function (string $driver, string $forced, string $plain) {
    config()->set("database.connections.mts_{$driver}", ['driver' => $driver, 'database' => 'compilation', 'prefix' => '']);

    $apply = fn (bool $caseInsensitive): Builder => OptionSearch::apply(MtsPerson::on("mts_{$driver}"), ['name'], 'AdA%', 'test column', $caseInsensitive);

    $on = $apply(true);
    $off = $apply(false);

    expect($on->toSql())->toContain($forced)
        ->and($on->getBindings())->toBe(['%ada!%%'])
        ->and($off->toSql())->toContain($plain)
        ->and($off->getBindings())->toBe(['%AdA!%%']);
})->with([
    'sqlite' => ['sqlite', 'lower("mts_people"."name") like ? escape \'!\'', '"mts_people"."name" like ? escape \'!\''],
    'mysql' => ['mysql', 'lower(`mts_people`.`name`) like ? escape \'!\'', '`mts_people`.`name` like ? escape \'!\''],
    'mariadb' => ['mariadb', 'lower(`mts_people`.`name`) like ? escape \'!\'', '`mts_people`.`name` like ? escape \'!\''],
    'pgsql' => ['pgsql', 'lower("mts_people"."name"::text) like ? escape \'!\'', '"mts_people"."name"::text like ? escape \'!\''],
]);

// SQLite's LIKE is case blind for ASCII unless the pragma says otherwise, which is the one way to
// make this driver behave as a case sensitive one does.
it('finds a differently cased term through a case sensitive LIKE only when forced', function () {
    DB::statement('PRAGMA case_sensitive_like = ON');

    try {
        $this->get('/mts-tasks/options/open_pin_id?type=person&search=ADA')->assertOk()->assertExactJson([]);
        $this->get('/mts-tasks/options/forced_id?type=person&search=ADA')->assertOk()->assertExactJson([['value' => 4, 'label' => '100% Ada'], ['value' => 1, 'label' => 'Ada Lovelace']]);
        $this->get('/mts-tasks/options/open_pin_id?type=person&search=Ada')->assertOk()->assertJsonCount(2);
    } finally {
        DB::statement('PRAGMA case_sensitive_like = OFF');
    }
});

// ---- a per-type callback may not change what the route and the save judge ----

function mtsGatedPicker(Closure $change): MorphToSelect
{
    return MorphToSelect::make('subject')->types([
        mtsPerson()->modifyKeySelectUsing(fn (Select $select): Select => $change($select)),
        Type::make(MtsTeam::class)->alias('team')->titleAttribute('name'),
    ]);
}

it('refuses a type callback that changes visibility, the disabled state or dehydration', function (Closure $change) {
    $serialize = fn () => Form::make('/tasks')->reactive('/r')->schema([mtsGatedPicker($change)])
        ->state(FormState::make(['subject_type' => 'person']))->toNode();
    $validate = fn () => Form::make('/tasks')->schema([mtsGatedPicker($change)])
        ->getValidationRules(Request::create('/tasks', 'POST', ['subject_type' => 'person', 'subject_id' => 1]));

    expect($serialize)->toThrow(InvalidArgumentException::class, 'modifyKeySelectUsing()')
        ->and($serialize)->toThrow(InvalidArgumentException::class, 'person')
        ->and($validate)->toThrow(InvalidArgumentException::class, 'person');
})->with([
    'hidden' => [fn (Select $select): Select => $select->hidden()],
    'visible(false)' => [fn (Select $select): Select => $select->visible(false)],
    'disabled' => [fn (Select $select): Select => $select->disabled()],
    'dehydrated(false)' => [fn (Select $select): Select => $select->dehydrated(false)],
]);

it('still takes a presentation change per type, and leaves the other type alone', function () {
    $picker = fn (): MorphToSelect => mtsGatedPicker(fn (Select $select): Select => $select->placeholder('P')->required());
    $form = Form::make('/tasks')->reactive('/r')->schema([$picker()]);

    expect(mtsModifiedKey($form, ['subject_type' => 'person'])['placeholder'])->toBe('P')
        ->and(mtsModifiedKey($form, ['subject_type' => 'team']))->not->toHaveKey('placeholder');
});

it('keeps a picker wide hidden() excluding the key from the save', function () {
    $field = MorphToSelect::make('subject')->types([mtsPerson()])->modifyKeySelectUsing(fn (Select $select): Select => $select->hidden());
    $rules = Form::make('/tasks')->schema([$field])->getValidationRules(Request::create('/tasks', 'POST', ['subject_type' => 'person', 'subject_id' => 1]));

    expect($rules['subject_id'])->toBe(['exclude']);
});

// ---- a type selector the page disables is read from the record, not from posted state ----

/** @return array<string, mixed> */
function mtsFieldKey(string $field, array $state, ?MtsTask $record): array
{
    $form = MtsTaskResource::form(Form::make('/mts-tasks'))->reactive('/mts-tasks/_oriel/reactive');
    $form->record($record)->operation($record === null ? Operation::Create : Operation::Edit);
    MtsTaskResource::prepareForm($form);
    $form->state(FormState::make($state));

    foreach ($form->toNode()['children'] as $node) {
        if (($node['children'][1]['props']['name'] ?? null) === "{$field}_id") {
            return $node['children'][1]['props'];
        }
    }

    throw new LogicException("No {$field} picker in the form.");
}

it('ignores a forged posted type on a disabled type selector and keeps the stored one', function () {
    $key = mtsFieldKey('pin', ['pin_type' => 'team', 'pin_id' => 1], MtsTask::query()->find(1));

    expect($key['optionsUrl'])->toBe('/mts-tasks/options/pin_id/1?type=person')
        ->and($key['selectedOptions'])->toBe([['value' => 1, 'label' => 'Ada Lovelace']]);
});

it('follows posted state on an enabled type selector, and on a disabled one with no record', function () {
    $enabled = mtsFieldKey('open_pin', ['open_pin_type' => 'team'], MtsTask::query()->find(1));
    $create = mtsFieldKey('pin', ['pin_type' => 'team'], null);

    expect($enabled['optionsUrl'])->toBe('/mts-tasks/options/open_pin_id/1?type=team')
        ->and($create['optionsUrl'])->toBe('/mts-tasks/options/pin_id?type=team');
});

it('judges a disabled type selector key against the stored type in the picker rules too', function () {
    $form = Form::make('/mts-tasks')
        ->schema([mtsDbPicker('pin')->modifyTypeSelectUsing(fn (Select $select): Select => $select->disabled())])
        ->record(MtsTask::query()->find(1))->operation(Operation::Edit);
    $body = ['pin_type' => 'team', 'pin_id' => 4];

    expect(Validator::make($body, array_intersect_key($form->getValidationRules(Request::create('/mts-tasks/1', 'PUT', $body)), ['pin_id' => 1]))->passes())->toBeTrue();
});

// ---- the term folds as the driver's lower() does ----

it('folds a forced term ASCII only on SQLite, whose lower() does the same, so a non-ASCII row is still found', function () {
    MtsPerson::insert([['id' => 5, 'name' => 'Émile Zola', 'archived' => false]]);

    $this->get('/mts-tasks/options/forced_id?type=person&search='.urlencode('É'))->assertOk()->assertExactJson([['value' => 5, 'label' => 'Émile Zola']]);
    $this->get('/mts-tasks/options/forced_id?type=person&search='.urlencode('ÉMILE'))->assertOk()->assertExactJson([['value' => 5, 'label' => 'Émile Zola']]);
    // Positive control: the ASCII part still folds.
    $this->get('/mts-tasks/options/forced_id?type=person&search=ADA')->assertOk()->assertJsonCount(2);
});

it('binds the term folded the way each driver lowers the column', function (string $driver, string $binding) {
    config()->set("database.connections.mts_{$driver}", ['driver' => $driver, 'database' => 'compilation', 'prefix' => '']);

    $query = OptionSearch::apply(MtsPerson::on("mts_{$driver}"), ['name'], 'ÉAb', 'test column', true);

    expect($query->getBindings())->toBe([$binding]);
})->with([
    'sqlite folds ASCII only' => ['sqlite', '%Éab%'],
    'mysql folds Unicode' => ['mysql', '%éab%'],
    'mariadb folds Unicode' => ['mariadb', '%éab%'],
    'pgsql folds Unicode' => ['pgsql', '%éab%'],
]);

// ---- a forced fold reaches a column that traverses a relation ----

it('folds a forced search through a relation column, compiled per driver', function (string $driver, string $operand, string $binding) {
    config()->set("database.connections.mts_{$driver}", ['driver' => $driver, 'database' => 'compilation', 'prefix' => '']);

    $forced = OptionSearch::apply(MtsPerson::on("mts_{$driver}"), ['employer.name'], 'PLÉ', 'test column', true);
    $plain = OptionSearch::apply(MtsPerson::on("mts_{$driver}"), ['employer.name'], 'PLÉ', 'test column', false);

    expect($forced->toSql())->toContain($operand)
        ->and($forced->getBindings())->toBe([$binding])
        ->and($plain->toSql())->not->toContain('lower(')
        ->and($plain->getBindings())->toBe(['%PLÉ%']);
})->with([
    'sqlite' => ['sqlite', 'lower("name") like ?', '%plÉ%'],
    'mysql' => ['mysql', 'lower(`name`) like ?', '%plé%'],
    'pgsql' => ['pgsql', 'lower("name"::text) like ?', '%plé%'],
]);

it('finds a differently cased term through a relation column under a case sensitive LIKE only when forced', function () {
    MtsPerson::query()->whereKey(1)->update(['team_id' => 1]);
    DB::statement('PRAGMA case_sensitive_like = ON');

    try {
        $this->get('/mts-tasks/options/related_id?type=person&search=PLATFORM')->assertOk()->assertExactJson([['value' => 1, 'label' => 'Ada Lovelace']]);
        // Controls: a flat column misses it, and the exact case still finds it.
        $this->get('/mts-tasks/options/open_pin_id?type=person&search=PLATFORM')->assertOk()->assertExactJson([]);
        $this->get('/mts-tasks/options/related_id?type=person&search=Platform')->assertOk()->assertJsonCount(1);
    } finally {
        DB::statement('PRAGMA case_sensitive_like = OFF');
    }
});
