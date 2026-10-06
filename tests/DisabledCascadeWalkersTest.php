<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Actions\MountedItem;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

// Every walker that accepts a posted value must agree with Field::isDehydrated(): nothing under a
// disabled container is written, and the same post writes once the container is enabled.

class DcwPost extends Model
{
    protected $table = 'dcw_posts';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsToMany<DcwTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(DcwTag::class, 'dcw_post_tag', 'post_id', 'tag_id');
    }

    /** @return HasMany<DcwItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DcwItem::class, 'post_id');
    }

    /** @return HasOne<DcwBrief, $this> */
    public function brief(): HasOne
    {
        return $this->hasOne(DcwBrief::class, 'post_id');
    }

    /** @return BelongsTo<DcwTag, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(DcwTag::class, 'team_id');
    }
}

class DcwTag extends Model
{
    protected $table = 'dcw_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class DcwItem extends Model
{
    protected $table = 'dcw_items';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<DcwPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(DcwPost::class, 'post_id');
    }
}

class DcwBrief extends Model
{
    protected $table = 'dcw_briefs';

    protected $guarded = [];

    public $timestamps = false;
}

final class DcwItemFormRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return DcwItemsRelationManager::relationshipForm();
    }
}

final class DcwWizardRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return DcwWizardResource::form(Form::make());
    }
}

function dcwLockedItemFields(): array
{
    return [
        TextInput::make('label')->required(),
        Section::make('Locked')->disabled()->schema([TextInput::make('secret')]),
    ];
}

class DcwItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $storeRequest = DcwItemFormRequest::class;

    protected static ?string $updateRequest = DcwItemFormRequest::class;

    public function form(Form $form): Form
    {
        return $form->schema(dcwLockedItemFields());
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('label')]);
    }
}

class DcwPostResource extends Resource
{
    protected static ?string $model = DcwPost::class;

    protected static ?string $slug = 'dcw-posts';

    protected static ?string $storeRequest = DcwItemFormRequest::class;

    protected static ?string $updateRequest = DcwItemFormRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title'),
            Select::make('open')->relationship('team', 'name')->searchable(),
            Section::make('Locked')->disabled()->schema([Select::make('locked')->relationship('team', 'name')->searchable()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(DcwPost::query())->columns([TextColumn::make('title')]);
    }
}

class DcwItemResource extends Resource
{
    protected static ?string $model = DcwItem::class;

    protected static ?string $slug = 'dcw-items';

    protected static ?string $parentResource = DcwPostResource::class;

    protected static ?string $parentRelationship = 'items';

    protected static ?string $inverseRelationship = 'post';

    protected static ?string $storeRequest = DcwItemFormRequest::class;

    protected static ?string $updateRequest = DcwItemFormRequest::class;

    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Form $form): Form
    {
        return $form->schema(dcwLockedItemFields());
    }

    public static function table(Table $table): Table
    {
        return $table->query(DcwItem::query())->columns([TextColumn::make('label')]);
    }
}

class DcwWizardResource extends Resource
{
    protected static ?string $model = DcwPost::class;

    protected static ?string $slug = 'dcw-wizards';

    protected static ?string $storeRequest = DcwWizardRequest::class;

    protected static ?string $updateRequest = DcwWizardRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Wizard::make()->schema([
                Step::make('One')->schema([TextInput::make('title')->required()]),
                Step::make('Two')->disabled(fn (): bool => DcwWizardResource::$locked)->schema([TextInput::make('note')->required()]),
            ]),
        ]);
    }

    public static bool $locked = true;

    public static function table(Table $table): Table
    {
        return $table->query(DcwPost::query())->columns([TextColumn::make('title')]);
    }
}

beforeEach(function (): void {
    Schema::create('dcw_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title')->nullable();
        $table->string('note')->nullable();
        $table->foreignId('team_id')->nullable();
    });
    Schema::create('dcw_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('dcw_post_tag', function (Blueprint $table): void {
        $table->foreignId('post_id');
        $table->foreignId('tag_id');
    });
    Schema::create('dcw_items', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id')->nullable();
        $table->string('label')->nullable();
        $table->string('secret')->nullable();
    });
    Schema::create('dcw_briefs', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('post_id');
        $table->string('summary')->nullable();
    });

    DcwTag::insert([['id' => 1, 'name' => 'Alpha'], ['id' => 2, 'name' => 'Beta']]);
    DcwPost::insert([['id' => 1, 'title' => 'One', 'note' => null, 'team_id' => null]]);
    DB::table('dcw_items')->insert([['id' => 10, 'post_id' => 1, 'label' => 'Old', 'secret' => 'kept']]);
    DcwWizardResource::$locked = true;

    DcwPostResource::routes();
    DcwItemResource::routes();
    DcwWizardResource::routes();
    DcwItemsRelationManager::routes(DcwPostResource::class);
});

afterEach(function (): void {
    foreach (['dcw_briefs', 'dcw_items', 'dcw_post_tag', 'dcw_tags', 'dcw_posts'] as $table) {
        Schema::dropIfExists($table);
    }
});

function dcwSection(bool $locked, array $children): Section
{
    return Section::make('S')->disabled($locked)->schema($children);
}

function dcwForm(bool $locked, array $children): Form
{
    return Form::make('/x')->schema([dcwSection($locked, $children)])->model(DcwPost::class);
}

dataset('dcwLocked', ['disabled container' => [true], 'enabled container, the positive control' => [false]]);

it('syncs a relationship Select or CheckboxList only when no container above is disabled', function (bool $locked, string $kind): void {
    $post = DcwPost::findOrFail(1);
    $field = match ($kind) {
        'select' => Select::make('tags')->multiple()->relationship(titleAttribute: 'name'),
        'checkbox list' => CheckboxList::make('tags')->relationship(titleAttribute: 'name'),
    };

    dcwForm($locked, [$field])->record($post)->saveRelationships($post, ['tags' => [1, 2]]);

    expect($post->tags()->count())->toBe($locked ? 0 : 2);
})->with('dcwLocked')->with(['select', 'checkbox list']);

it('writes repeater relationship rows only when no container above is disabled', function (bool $locked): void {
    $post = DcwPost::findOrFail(1);
    $repeater = Repeater::make('items')->relationship('items')->schema([TextInput::make('label')]);
    dcwForm($locked, [$repeater]);

    $rows = $repeater->validateRelationship(Request::create('/x', 'POST', ['items' => [['label' => 'Forged']]]), $post);
    expect($rows === [])->toBe($locked);

    $repeater->saveRelationship($post, $rows === [] ? [['label' => 'Forged']] : $rows);

    expect($post->items()->pluck('label')->all())->toBe($locked ? ['Old'] : ['Forged']);
})->with('dcwLocked');

it('writes no field of a repeater relationship row that a disabled section inside the row holds, beside the row\'s enabled field', function (): void {
    $post = DcwPost::findOrFail(1);
    $repeater = Repeater::make('items')->relationship('items')->schema([
        TextInput::make('label'),
        Section::make('Locked')->disabled()->schema([TextInput::make('secret')]),
    ]);
    dcwForm(false, [$repeater]);

    $rows = $repeater->validateRelationship(Request::create('/x', 'POST', ['items' => [['label' => 'Forged', 'secret' => 'forged']]]), $post);
    $repeater->saveRelationship($post, $rows);

    expect($post->items()->pluck('label')->all())->toBe(['Forged'])
        ->and($post->items()->pluck('secret')->all())->not->toContain('forged');
});

it('writes a singular relationship section only when no container above is disabled', function (bool $locked): void {
    $post = DcwPost::findOrFail(1);

    dcwForm($locked, [Section::make('Brief')->relationship('brief')->schema([TextInput::make('summary')])])
        ->record($post)
        ->saveRelationships($post, ['brief' => ['summary' => 'Forged']]);

    expect($post->brief()->value('summary'))->toBe($locked ? null : 'Forged');
})->with('dcwLocked');

function dcwModalAction(array $fields): Action
{
    return Action::make('Go')->key('go')->action('/go')->schema($fields);
}

function dcwMounted(Action $action, array $state): MountedAction
{
    return MountedAction::fromRequest(Request::create('/x', 'POST', [MountedAction::REQUEST_KEY => [['key' => 'go', 'state' => $state]]]), $action);
}

it('leaves a modal field under a disabled section in the modal schema out of the validated data', function (bool $locked): void {
    $action = dcwModalAction([TextInput::make('name')->required(), dcwSection($locked, [TextInput::make('locked')->required()])]);

    $validated = dcwMounted($action, ['name' => 'N', 'locked' => 'forged'])->getValidatedData();

    expect($validated)->toBe($locked ? ['name' => 'N'] : ['name' => 'N', 'locked' => 'forged']);
})->with('dcwLocked');

it('validates an action\'s own modal fields normally when the action sits in a disabled section', function (bool $locked): void {
    $action = dcwModalAction([TextInput::make('name')->required()]);
    Form::make('/x')->schema([dcwSection($locked, [$action])]);

    expect(dcwMounted($action, ['name' => 'N'])->getValidatedData())->toBe(['name' => 'N'])
        ->and(fn () => dcwMounted($action, [])->getValidatedData())->toThrow(ValidationException::class);
})->with('dcwLocked');

it('refuses to fill the rows of a repeater under a disabled container, as for a disabled repeater', function (bool $locked): void {
    $repeater = Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([Action::make('Send')->action('/send')]);
    dcwForm($locked, [$repeater]);
    $item = MountedItem::fromRequest(Request::create('/', 'POST', [MountedItem::REQUEST_KEY => ['field' => 'members', 'index' => 0, 'state' => [['email' => 'a@b.c']]]]), $repeater);

    if ($locked) {
        expect(fn () => $item->fillState([['email' => 'x@y.z']]))->toThrow(LogicException::class, 'disabled');

        return;
    }

    expect($item->fillState([['email' => 'x@y.z']]))->toHaveKey('members');
})->with('dcwLocked');

it('keeps a repeater under a disabled container disabled after an item action validated its row', function (bool $locked): void {
    $repeater = Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([Action::make('Send')->action('/send')]);
    $form = dcwForm($locked, [$repeater]);
    $item = MountedItem::fromRequest(Request::create('/', 'POST', [MountedItem::REQUEST_KEY => ['field' => 'members', 'index' => 0, 'state' => [['email' => 'forged@x.y']]]]), $repeater);

    expect($item->getItemState())->toBe($locked ? [] : ['email' => 'forged@x.y'])
        ->and($repeater->isDisabled())->toBe($locked)
        ->and($form->getValidationRules(Request::create('/x', 'POST'))['members'] === ['exclude'])->toBe($locked);
})->with('dcwLocked');

it('stores and updates a relation manager child without the field under a disabled section', function (): void {
    $this->post('/dcw-posts/1/items', ['label' => 'New', 'secret' => 'forged'])->assertRedirect()->assertSessionHasNoErrors();

    expect(DcwItem::query()->where('label', 'New')->sole()->secret)->toBeNull();

    $this->put('/dcw-posts/1/items/10', ['label' => 'Renamed', 'secret' => 'forged'])->assertRedirect()->assertSessionHasNoErrors();

    expect(DcwItem::findOrFail(10)->only(['label', 'secret']))->toBe(['label' => 'Renamed', 'secret' => 'kept']);
});

it('stores and updates a nested resource child without the field under a disabled section', function (): void {
    $this->post('/dcw-posts/1/dcw-items', ['label' => 'New', 'secret' => 'forged'])->assertRedirect()->assertSessionHasNoErrors();

    expect(DcwItem::query()->where('label', 'New')->sole()->secret)->toBeNull();

    $this->put('/dcw-posts/1/dcw-items/10', ['label' => 'Renamed', 'secret' => 'forged'])->assertRedirect()->assertSessionHasNoErrors();

    expect(DcwItem::findOrFail(10)->only(['label', 'secret']))->toBe(['label' => 'Renamed', 'secret' => 'kept']);
});

it('reports no error for a required field in a disabled wizard step on a validate-only request', function (bool $locked): void {
    DcwWizardResource::$locked = $locked;

    $response = $this->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'title,note'])
        ->postJson('/dcw-wizards', ['title' => 'Apollo']);

    if ($locked) {
        $response->assertNoContent();

        return;
    }

    $response->assertStatus(422)->assertJsonValidationErrors(['note']);
})->with('dcwLocked');

it('answers no options for a select under a disabled section, and does for one outside', function (string $field, int $status): void {
    $this->get("/dcw-posts/options/{$field}?search=")->assertStatus($status);
})->with([
    'under a disabled section' => ['locked', 404],
    'the positive control' => ['open', 200],
]);
