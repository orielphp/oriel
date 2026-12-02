<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Enums\Operation;

// A field is disabled when it or any container above it is, as v5's CanBeDisabled::isDisabled()
// reads `own || container->isDisabled()`, so the field's own disabled(false) never overrides an
// ancestor. v5 then skips a not-dehydrated container's whole child schema, so nothing under a
// disabled container is written. Every walker that accepts a posted value must agree.

class DccProject extends Model
{
    protected $table = 'dcc_projects';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['lines' => 'array'];

    /** @return HasOne<DccBrief, $this> */
    public function brief(): HasOne
    {
        return $this->hasOne(DccBrief::class, 'project_id');
    }
}

class DccBrief extends Model
{
    protected $table = 'dcc_briefs';

    protected $guarded = [];

    public $timestamps = false;
}

final class DccProjectRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return DccProjectResource::form(Form::make());
    }
}

class DccProjectResource extends Resource
{
    protected static ?string $model = DccProject::class;

    protected static ?string $storeRequest = DccProjectRequest::class;

    protected static ?string $updateRequest = DccProjectRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->required(),
            Section::make('Locked')->disabled()->schema([
                TextInput::make('status'),
                TextInput::make('code')->disabled(false),
                Repeater::make('lines')->schema([TextInput::make('label')]),
                Section::make('Brief')->relationship('brief')->schema([TextInput::make('summary')]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(DccProject::query())->columns([TextColumn::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('dcc_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status')->default('draft');
        $table->string('code')->nullable();
        $table->json('lines')->nullable();
    });
    Schema::create('dcc_briefs', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('summary')->nullable();
    });

    DccProjectResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('dcc_briefs');
    Schema::dropIfExists('dcc_projects');
});

/** @return array<string, Closure(list<Component>): Component> */
function dccContainers(): array
{
    return [
        'section' => fn (array $c) => Section::make('S')->disabled()->schema($c),
        'grid' => fn (array $c) => Grid::make()->disabled()->schema($c),
        'fieldset' => fn (array $c) => Fieldset::make('F')->disabled()->schema($c),
        'flex' => fn (array $c) => Flex::make([Stack::make()])->disabled()->schema($c),
        'stack' => fn (array $c) => Stack::make()->disabled()->schema($c),
        'tabs' => fn (array $c) => Tabs::make()->schema([Tab::make('T')->disabled()->schema($c)]),
        'wizard' => fn (array $c) => Wizard::make()->schema([Step::make('S')->disabled()->schema($c)]),
        'form' => fn (array $c) => Form::make('/x')->disabled()->schema($c),
    ];
}

it('derives exclude for a field under every kind of disabled container, and the rules for the enabled sibling', function (string $kind): void {
    $inner = [TextInput::make('locked')->required(), TextInput::make('forced')->required()->disabled(false)];
    $container = dccContainers()[$kind]($inner);
    $form = $kind === 'form' ? $container : Form::make('/x')->schema([TextInput::make('free')->required(), $container]);

    $rules = $form->getValidationRules(Request::create('/x', 'POST'));

    expect($rules['locked'])->toBe(['exclude'])
        ->and($rules['forced'])->toBe(['exclude'])
        ->and($rules['free'] ?? ['required'])->toBe(['required']);
})->with(array_keys(dccContainers()));

it('lets a container condition be a closure and reads it at validation time', function (): void {
    $disabled = true;
    $form = Form::make('/x')->schema([
        Section::make('S')->disabled(function () use (&$disabled): bool {
            return $disabled;
        })->schema([TextInput::make('locked')->required()]),
    ]);

    expect($form->getValidationRules(Request::create('/x', 'POST')))->toBe(['locked' => ['exclude']]);

    $disabled = false;
    $form = Form::make('/x')->schema([
        Section::make('S')->disabled(fn (): bool => $disabled)->schema([TextInput::make('locked')->required()]),
    ]);

    expect($form->getValidationRules(Request::create('/x', 'POST')))->toBe(['locked' => ['required']]);
});

it('does not let a disabled(false) field override a disabled ancestor, on the wire or at the boundary', function (): void {
    $field = TextInput::make('code')->disabled(false);
    $section = Section::make('S')->disabled()->schema([$field]);
    $enabled = Section::make('E')->schema([TextInput::make('free')]);

    $node = Form::make('/x')->schema([$section, $enabled])->toNode();

    expect($node['children'][0]['children'][0]['props']['disabled'])->toBeTrue()
        ->and($node['children'][1]['children'][0]['props'] ?? [])->not->toHaveKey('disabled')
        ->and($field->isDisabled())->toBeTrue()
        ->and($field->isDehydrated())->toBeFalse();
});

it('puts disabled on a nested field and on a repeater under a disabled container, and not on the container', function (): void {
    $node = Form::make('/x')->schema([
        Section::make('S')->disabled()->schema([
            Grid::make()->schema([TextInput::make('deep')]),
            Repeater::make('lines')->schema([TextInput::make('label')]),
        ]),
    ])->toNode();

    $section = $node['children'][0];

    expect($section['props'] ?? [])->not->toHaveKey('disabled')
        ->and($section['children'][0]['children'][0]['props']['disabled'])->toBeTrue()
        ->and($section['children'][1]['props']['disabled'])->toBeTrue();
});

it('writes nothing under a disabled container on a crafted update, rows and a relationship section included', function (): void {
    $project = DccProject::create(['name' => 'Apollo', 'status' => 'draft', 'code' => 'AP', 'lines' => [['label' => 'One']]]);
    $brief = $project->brief()->create(['summary' => 'Old']);

    $this->put(route('dcc-projects.update', ['record' => $project]), [
        'name' => 'Apollo 2',
        'status' => 'live',
        'code' => 'FORGED',
        'lines' => [['label' => 'Forged']],
        'brief' => ['summary' => 'Forged'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $project->refresh();

    expect($project->name)->toBe('Apollo 2')
        ->and($project->status)->toBe('draft')
        ->and($project->code)->toBe('AP')
        ->and($project->lines)->toBe([['label' => 'One']])
        ->and($brief->fresh()->summary)->toBe('Old');
});

it('writes nothing under a disabled container on a crafted create', function (): void {
    $this->post(route('dcc-projects.store'), [
        'name' => 'Gemini',
        'status' => 'live',
        'code' => 'GE',
        'lines' => [['label' => 'Forged']],
        'brief' => ['summary' => 'Forged'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $project = DccProject::query()->where('name', 'Gemini')->sole();

    expect($project->status)->toBe('draft')
        ->and($project->code)->toBeNull()
        ->and($project->lines)->toBeNull()
        ->and($project->brief)->toBeNull();
});

it('hands a non-navigating save nothing from a disabled container, beside what it writes', function (): void {
    $form = Form::make('/x')->saveUsing('/x/save')->saveWithoutAuthorization()->schema([
        TextInput::make('name')->savesOnChange(),
        Section::make('S')->disabled()->schema([
            TextInput::make('locked'),
            Repeater::make('lines')->schema([TextInput::make('label')]),
        ]),
    ]);

    expect($form->savableFieldNames())->toBe(['name'])
        ->and($form->declaredFieldNames())->toContain('locked');

    $state = $form->validateSave(Request::create('/x/save', 'POST', ['name' => 'N', 'locked' => 'forged', 'lines' => [['label' => 'x']]]));

    expect($state)->toBe(['name' => 'N']);
});

it('replaces a value posted for a field under a disabled container with the record value before any condition reads it', function (): void {
    $form = Form::make('/x')->schema([
        Section::make('S')->disabled()->schema([TextInput::make('locked')->required()]),
        TextInput::make('after')->required(),
    ]);

    $request = Request::create('/x', 'POST', ['locked' => 'forged', 'after' => 'x']);

    expect($form->getValidationRules($request))->toBe(['locked' => ['exclude'], 'after' => ['required']]);
});

it('keeps an own dehydrated() override on a disabled repeater, as the repeater is then still dehydrated', function (): void {
    $form = Form::make('/x')->schema([
        Repeater::make('lines')->disabled()->dehydrated()->schema([TextInput::make('label')->required()]),
    ]);

    $rules = $form->getValidationRules(Request::create('/x', 'POST'));

    expect($rules['lines'])->not->toBe(['exclude']);
});

it('cascades into the members of a fused group and no longer refuses disabled() on the group', function (): void {
    $group = FusedGroup::make()->disabled()->schema([TextInput::make('a')->label('A'), TextInput::make('b')->label('B')->disabled(false)]);
    $node = Form::make('/x')->schema([$group])->toNode();

    expect($node['children'][0]['children'][0]['props']['disabled'])->toBeTrue()
        ->and($node['children'][0]['children'][1]['props']['disabled'])->toBeTrue()
        ->and(Form::make('/x')->schema([$group])->getValidationRules(Request::create('/x', 'POST')))->toBe(['a' => ['exclude'], 'b' => ['exclude']]);
});

it('treats a field under a container disabled on this operation as not saved on that operation only', function (): void {
    $edit = Section::make('S')->disabled(fn (string $operation): bool => $operation === Operation::Edit->value)->schema([TextInput::make('code')]);

    expect(Form::make('/x')->operation(Operation::Edit)->schema([$edit])->getValidationRules(Request::create('/x', 'POST')))->toBe(['code' => ['exclude']]);
});

it('disables a container only on the operations disabledOn() names, as a field does', function (string $operation, array $expected): void {
    $form = Form::make('/x')->operation($operation)->schema([
        Section::make('S')->disabledOn([Operation::Edit, 'view'])->schema([TextInput::make('code')->required()]),
    ]);

    $node = $form->toNode()['children'][0]['children'][0]['props'];

    expect($form->getValidationRules(Request::create('/x', 'POST')))
        ->toBe(['code' => $expected])
        ->and($node['disabled'] ?? false)->toBe($expected === ['exclude']);
})->with([
    'edit disables' => ['edit', ['exclude']],
    'create leaves it writable' => ['create', ['required']],
]);

it('refuses an operation disabledOn() does not know, on a container too', function (): void {
    expect(fn () => Grid::make()->disabledOn('archive'))->toThrow(InvalidArgumentException::class, 'Unknown operation "archive". The operations are create, edit, view.');
});

it('skips a field that calls dehydrated() under a disabled container, as v5 skips the whole child schema', function (): void {
    $form = Form::make('/x')->schema([
        Section::make('S')->disabled()->schema([TextInput::make('opted')->required()->dehydrated()]),
        TextInput::make('own')->required()->disabled()->dehydrated(),
    ]);

    expect($form->getValidationRules(Request::create('/x', 'POST')))->toBe(['opted' => ['exclude'], 'own' => ['required']]);
});

it('keeps a modal form drawn enabled when its action sits in a disabled container, and disabled under its own disabled container', function (): void {
    $modalField = TextInput::make('name');
    $lockedField = TextInput::make('locked');
    $action = Action::make('Go')->key('go')->action('/go')->schema([$modalField, Section::make('L')->disabled()->schema([$lockedField])]);

    $node = Form::make('/x')->schema([Section::make('S')->disabled()->schema([$action])])->toNode();
    $modal = $node['children'][0]['children'][0]['children'];

    expect($modal[0]['props'] ?? [])->not->toHaveKey('disabled')
        ->and($modal[1]['children'][0]['props']['disabled'])->toBeTrue();
});

it('reads a container closure that needs form state as enabled where no state is known, and a literal as disabled', function (): void {
    $stateful = Select::make('pick')->options(['a' => 'A']);
    $literal = Select::make('pick')->options(['a' => 'A']);

    Form::make('/x')->reactive('/x')->schema([
        TextInput::make('flag'),
        Section::make('S')->disabled(fn (Get $get): bool => $get('flag') === 'lock')->schema([$stateful]),
        Section::make('L')->disabled()->schema([$literal]),
    ]);

    expect($stateful->isDisabledWithoutState())->toBeFalse()
        ->and($literal->isDisabledWithoutState())->toBeTrue();
});

/** No other closure reads state, so only the container's own disabled() can make this form reactive. */
class DccStateDisabledPage extends Page
{
    protected function content(): array
    {
        return [Form::make('/dcc')->schema([
            Section::make('S')->disabled(fn (Get $get): bool => (bool) $get('locked'))->schema([TextInput::make('a')]),
        ])];
    }
}

it('draws a page whose only state reader is a container disabled() closure', function (): void {
    Page::route('dcc-state', DccStateDisabledPage::class);

    $props = $this->get('/dcc-state', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props');

    $section = $props['envelope']['schema']['children'][0]['children'][0];

    expect($section['children'][0]['props']['name'])->toBe('a')
        ->and($section['children'][0]['props'] ?? [])->not->toHaveKey('disabled');
});

it('evaluates a container condition on the cloned container once a subtree is cloned', function (): void {
    $seen = null;
    $section = Section::make('S')->disabled(function (Component $component) use (&$seen): bool {
        $seen = $component;

        return false;
    })->schema([TextInput::make('a')]);

    $copy = clone $section;
    Form::make('/x')->schema([$copy])->toNode();

    expect($seen)->toBe($copy)->not->toBe($section);
});

it('validates the rows of a disabled repeater that calls dehydrated()', function (): void {
    $form = Form::make('/x')->schema([
        Repeater::make('lines')->disabled()->dehydrated()->schema([TextInput::make('label')->required()]),
    ]);
    $rules = $form->getValidationRules(Request::create('/x', 'POST', ['lines' => [['label' => '']]]));

    expect(validator(['lines' => [['label' => '']]], $rules)->errors()->keys())->toBe(['lines.0.label']);
});

it('fails closed when a container closure cannot be evaluated where the operation is unknown', function (): void {
    $form = Form::make('/x')->schema([
        Section::make('S')->disabled(fn (string $operation): bool => $operation === 'edit')->schema([TextInput::make('locked')]),
    ]);

    expect($form->getValidationRules(Request::create('/x', 'POST')))->toBe(['locked' => ['exclude']]);
});

it('keeps a field cut off from a disabled container by no form built around it afterwards', function (): void {
    $field = TextInput::make('locked');
    Form::make('/x')->schema([Section::make('S')->disabled()->schema([$field])]);
    Form::make('/y')->schema([$field]);

    expect($field->isDisabled())->toBeTrue();
});

it('lets a builder block be disabled, as v5 does', function (): void {
    $block = Block::make('note')->disabled()->schema([TextInput::make('body')]);

    expect(Form::make('/x')->schema([Builder::make('blocks')->blocks([$block])])->toNode()['children'][0])->toHaveKey('type');
});
