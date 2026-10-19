<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Enums\Operation;

// The write boundary for a field the form does not offer. A disabled field is not dehydrated
// unless dehydrated() is called on it, as v5's disabled() makes saved() false; a hidden or
// dehydrated(false) field is not dehydrated either. A field that is not dehydrated derives
// `exclude`, so its posted value never reaches validated() on any write path.

class DfwProject extends Model
{
    protected $table = 'dfw_projects';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['lines' => 'array'];

    /** @return HasOne<DfwBrief, $this> */
    public function brief(): HasOne
    {
        return $this->hasOne(DfwBrief::class, 'project_id');
    }
}

class DfwBrief extends Model
{
    protected $table = 'dfw_briefs';

    protected $guarded = [];

    public $timestamps = false;
}

final class DfwProjectRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return DfwProjectResource::form(Form::make());
    }
}

class DfwProjectResource extends Resource
{
    protected static ?string $model = DfwProject::class;

    protected static ?string $storeRequest = DfwProjectRequest::class;

    protected static ?string $updateRequest = DfwProjectRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->required(),
            Select::make('status')->options(['draft' => 'Draft', 'live' => 'Live'])->disabled(),
            TextInput::make('code')->disabledOn(Operation::Edit),
            Select::make('tier')->options(['free' => 'Free', 'team' => 'Team'])->disabled()->dehydrated(),
            Repeater::make('lines')->schema([
                TextInput::make('label'),
                TextInput::make('locked')->disabled(),
            ]),
            Section::make('Brief')->relationship('brief')->schema([
                TextInput::make('summary'),
                TextInput::make('owner')->disabled(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(DfwProject::query())->columns([TextColumn::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('dfw_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->default('draft');
        $table->string('code')->nullable();
        $table->string('tier')->default('free');
        $table->json('lines')->nullable();
    });
    Schema::create('dfw_briefs', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('summary')->nullable();
        $table->string('owner')->nullable();
    });

    DfwProjectResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('dfw_briefs');
    Schema::dropIfExists('dfw_projects');
});

it('writes no disabled field a crafted update posts, beside the enabled fields it writes', function (): void {
    $project = DfwProject::create(['name' => 'Apollo', 'status' => 'draft', 'code' => 'AP', 'lines' => [['label' => 'One', 'locked' => 'kept']]]);
    $brief = $project->brief()->create(['summary' => 'Old', 'owner' => 'Ada']);

    $this->put(route('dfw-projects.update', ['record' => $project]), [
        'name' => 'Apollo 2',
        'status' => 'live',
        'code' => 'FORGED',
        'lines' => [['label' => 'Uno', 'locked' => 'forged']],
        'brief' => ['summary' => 'New', 'owner' => 'Mallory'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $project->refresh();

    expect($project->name)->toBe('Apollo 2')
        ->and($project->status)->toBe('draft')
        ->and($project->code)->toBe('AP')
        ->and($project->lines)->toBe([['label' => 'Uno']])
        ->and($brief->fresh()->summary)->toBe('New')
        ->and($brief->fresh()->owner)->toBe('Ada');
});

it('writes no disabled field a crafted create posts, where disabledOn() leaves the field enabled', function (): void {
    $this->post(route('dfw-projects.store'), [
        'name' => 'Gemini',
        'status' => 'live',
        'code' => 'GE',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $project = DfwProject::query()->where('name', 'Gemini')->sole();

    expect($project->status)->toBe('draft')
        ->and($project->code)->toBe('GE');
});

it('writes a disabled field that calls dehydrated(), as v5 does, and validates it first', function (): void {
    $project = DfwProject::create(['name' => 'Apollo']);

    $this->put(route('dfw-projects.update', ['record' => $project]), ['name' => 'Apollo', 'tier' => 'team'])
        ->assertSessionHasNoErrors();

    expect($project->fresh()->tier)->toBe('team');

    $this->from('/back')->put(route('dfw-projects.update', ['record' => $project]), ['name' => 'Apollo', 'tier' => 'enterprise'])
        ->assertSessionHasErrors(['tier']);

    expect($project->fresh()->tier)->toBe('team');
});

it('derives exclude for a disabled, hidden or dehydrated(false) field, and the field\'s rules for one that is offered', function (): void {
    $form = Form::make('/x')->schema([
        TextInput::make('offered')->required(),
        TextInput::make('disabled')->required()->disabled(),
        TextInput::make('hidden')->required()->hidden(),
        TextInput::make('dropped')->required()->dehydrated(false),
        TextInput::make('opted')->required()->disabled()->dehydrated(),
        TextInput::make('enabled')->required()->disabled(false),
    ]);

    expect($form->getValidationRules(Request::create('/x', 'POST')))->toBe([
        'offered' => ['required'],
        'disabled' => ['exclude'],
        'hidden' => ['exclude'],
        'dropped' => ['exclude'],
        'opted' => ['required'],
        'enabled' => ['required'],
    ]);
});

it('lets a non-navigating save write a disabled field only when it calls dehydrated()', function (): void {
    $form = Form::make('/x')->schema([
        TextInput::make('name'),
        TextInput::make('locked')->disabled(),
        TextInput::make('opted')->disabled()->dehydrated(),
    ]);

    expect($form->savableFieldNames())->toBe(['name', 'opted'])
        ->and($form->declaredFieldNames())->toBe(['name', 'locked', 'opted']);
});

it('hands a non-navigating save no hidden, conditionally hidden or row-level disabled value, beside what it writes', function (): void {
    $form = Form::make('/x')->saveUsing('/x/save')->saveWithoutAuthorization()->schema([
        TextInput::make('name')->savesOnChange(),
        Select::make('role')->options(['user' => 'User', 'admin' => 'Admin']),
        TextInput::make('discount')->visible(fn (Get $get): bool => $get('role') === 'admin'),
        TextInput::make('secret')->hidden(),
        TextInput::make('locked')->disabled(),
        Repeater::make('lines')->schema([TextInput::make('label'), TextInput::make('price')->disabled()]),
        Section::make('Inner')->schema([TextInput::make('inner')->disabled()]),
    ]);

    $state = $form->validateSave(Request::create('/x/save', 'POST', [
        'name' => 'N', 'role' => 'user', 'discount' => '99', 'secret' => 'forged', 'locked' => 'forged',
        'lines' => [['label' => 'L', 'price' => '0.01']], 'inner' => 'forged',
    ]));

    expect($state)->toBe(['name' => 'N', 'role' => 'user', 'lines' => [['label' => 'L']]]);

    $admin = Form::make('/x')->saveUsing('/x/save')->saveWithoutAuthorization()->schema([
        TextInput::make('name')->savesOnChange(),
        Select::make('role')->options(['user' => 'User', 'admin' => 'Admin']),
        TextInput::make('discount')->visible(fn (Get $get): bool => $get('role') === 'admin'),
    ]);

    expect($admin->validateSave(Request::create('/x/save', 'POST', ['name' => 'N', 'role' => 'admin', 'discount' => '5'])))->toBe(['name' => 'N', 'role' => 'admin', 'discount' => '5']);
});

it('takes v5\'s parameter name for disabled(), on a field and on a container', function (): void {
    expect(TextInput::make('code')->disabled(condition: true)->toNode()['props']['disabled'])->toBeTrue()
        ->and(TextInput::make('code')->disabled(condition: false)->toNode()['props'])->not->toHaveKey('disabled')
        ->and(Form::make('/x')->schema([Section::make('S')->disabled(condition: true)->schema([TextInput::make('code')])])->toNode()['children'][0]['children'][0]['props']['disabled'])->toBeTrue();
});
