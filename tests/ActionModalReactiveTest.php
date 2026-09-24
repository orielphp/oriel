<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Support\DeferredRegion;

/**
 * ADR-0100 D6: the page's re-evaluation endpoint reaches an action's modal.
 * The page emits its endpoint on a keyed action whose modal schema reads state,
 * and a re-evaluation naming that action answers with the action alone, through
 * a sibling prop, so the envelope and every page form in it stay unbuilt.
 */
function amsEstimateAction(string $key = 'estimate'): Action
{
    return Action::make('Estimate delivery')
        ->key($key)
        ->action('/ams/estimate')
        ->schema([
            Select::make('method')
                ->options(['standard' => 'Standard', 'express' => 'Express'])
                ->live()
                ->afterStateUpdated(fn (?string $state, Set $set) => $set('eta', $state === 'express' ? '1 day' : '5 days')),
            TextInput::make('eta'),
            TextInput::make('fee')->visible(fn (Get $get): bool => $get('method') === 'express'),
        ]);
}

function amsPageForm(): Form
{
    return Form::make('/ams/submit')->schema([
        Select::make('plan')->options(['monthly' => 'Monthly', 'annual' => 'Annual'])->live(),
        TextInput::make('purchase_order')->visible(fn (Get $get): bool => $get('plan') === 'annual'),
    ]);
}

function amsOrdersTable(): Table
{
    return Table::make('orders')
        ->records([['_key' => 'o1', 'number' => 'A-1'], ['_key' => 'o2', 'number' => 'A-2']])
        ->columns([TextColumn::make('number')])
        ->recordActions([
            Action::make('Refund')
                ->key('refund')
                ->action('/ams/refund/{key}')
                ->schema([
                    Select::make('reason')->options(['damaged' => 'Damaged', 'other' => 'Other'])->live(),
                    TextInput::make('note')->visible(fn (Get $get): bool => $get('reason') === 'other'),
                ]),
        ]);
}

class AmsPage extends Page
{
    protected function content(): array
    {
        return [
            amsPageForm(),
            amsEstimateAction(),
            // Static modal schemas: nothing reads state, so nothing is wired.
            Action::make('Rename')->action('/ams/rename')->schema([TextInput::make('name')]),
            // A reactive modal the reader cannot see, alone and behind a hidden
            // parent: neither may be re-evaluated by naming it.
            amsEstimateAction('secret')->visible(false),
            Section::make('Hidden')->visible(false)->schema([amsEstimateAction('buried')]),
            amsOrdersTable(),
        ];
    }
}

class AmsRegionPage extends Page
{
    protected function content(): array
    {
        return [Region::make('orders')];
    }

    protected function regions(): array
    {
        return ['orders' => fn (): array => [amsOrdersTable()->queryStringIdentifier('orders')]];
    }
}

/**
 * The first node, depth first, carrying this key anywhere in a serialized tree,
 * including a table's record actions, which ride its props.
 *
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function amsFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = amsFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

/**
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function amsFieldNames(array $node): array
{
    return array_values(array_map(static fn (array $child): string => $child['props']['name'], $node['children'] ?? []));
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function amsScope(mixed $test, string $uri, array $payload): array
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props');
}

beforeEach(function (): void {
    Page::route('ams', AmsPage::class);
});

it('wires the page\'s endpoint onto a keyed action whose modal reads state, and onto nothing else', function (): void {
    $envelope = $this->get('/ams', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');

    $estimate = amsFind($envelope, 'estimate');
    $refund = amsFind($envelope, 'refund');
    $rename = collect($envelope['schema']['children'])->first(fn (array $node): bool => ($node['props']['label'] ?? null) === 'Rename');

    expect($estimate['props']['reactive'])->toEndWith('/ams/'.Page::REACTIVE_SEGMENT)
        ->and($refund['props']['reactive'])->toEndWith('/ams/'.Page::REACTIVE_SEGMENT)
        ->and($rename['props'])->not->toHaveKey('reactive')
        ->and(amsFind($envelope, 'secret'))->toBeNull();
});

it('paints a reactive modal first against its literal defaults', function (): void {
    $estimate = amsFind($this->get('/ams', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.envelope'), 'estimate');

    expect(amsFieldNames($estimate))->toBe(['method', 'eta'])
        ->and($estimate['props'])->not->toHaveKey('reactiveWrites');
});

it('answers a modal\'s re-evaluation with the action alone and leaves the envelope unbuilt', function (): void {
    $props = amsScope($this, '/ams', ['state' => ['method' => 'express'], 'updated' => 'method', 'action' => 'estimate']);

    $scope = $props[Page::ACTION_SCOPE_PROP];

    expect($props)->not->toHaveKey('envelope')
        ->and($scope['key'])->toBe('estimate')
        ->and(amsFieldNames($scope))->toBe(['method', 'eta', 'fee'])
        ->and($scope['children'][1]['props']['default'])->toBe('1 day')
        ->and($scope['props']['reactiveWrites'])->toBe(['eta']);
});

it('never hands a modal\'s state to the page\'s forms', function (): void {
    $post = fn (array $payload): array => $this->post('/ams/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])
        ->assertOk()->json('props.envelope.schema.children.0');

    // The same posted state, naming the modal and then naming the page form
    // (since 2026-09-24 a page form's re-evaluation names its form, ADR-0048
    // amendment). Only the second is the page form's own, so only it reveals the
    // field; a payload naming the modal AND the form still belongs to the modal.
    expect(amsFieldNames($post(['state' => ['plan' => 'annual'], 'updated' => 'plan', 'action' => 'estimate'])))->toBe(['plan'])
        ->and(amsFieldNames($post(['state' => ['plan' => 'annual'], 'updated' => 'plan', 'action' => 'estimate', Page::REACTIVE_FORM_KEY => '/ams/submit'])))->toBe(['plan'])
        ->and(amsFieldNames($post(['state' => ['plan' => 'annual'], 'updated' => 'plan', Page::REACTIVE_FORM_KEY => '/ams/submit'])))->toBe(['plan', 'purchase_order']);
});

it('finds a row action\'s modal inside its table, keeping the row placeholder for the client to fill', function (): void {
    $scope = amsScope($this, '/ams', ['state' => ['reason' => 'other'], 'updated' => 'reason', 'action' => 'refund'])[Page::ACTION_SCOPE_PROP];

    expect(amsFieldNames($scope))->toBe(['reason', 'note'])
        ->and($scope['props']['action'])->toBe('/ams/refund/{key}');
});

it('finds a row action inside the region the request names', function (): void {
    Page::route('ams-region', AmsRegionPage::class);

    $scope = amsScope($this, '/ams-region', ['state' => ['reason' => 'other'], 'updated' => 'reason', 'action' => 'refund', 'region' => 'orders'])[Page::ACTION_SCOPE_PROP];

    expect(amsFieldNames($scope))->toBe(['reason', 'note']);
});

class AmsCountedPage extends Page
{
    /** @var array<string, int> */
    public static array $built = [];

    protected function content(): array
    {
        self::$built['content'] = (self::$built['content'] ?? 0) + 1;

        return [amsEstimateAction('shared'), Region::make('orders'), Region::make('later')];
    }

    protected function regions(): array
    {
        return [
            'orders' => function (): array {
                self::$built['orders'] = (self::$built['orders'] ?? 0) + 1;

                return [amsEstimateAction('shared')->label('In the region')];
            },
            'later' => DeferredRegion::make(function (): array {
                self::$built['later'] = (self::$built['later'] ?? 0) + 1;

                return [];
            }),
        ];
    }
}

// Found by the refuter, as two findings with one cause: the request named an
// action but not WHERE it sat, so every region factory ran on every modal
// keystroke (deferred ones included) and a key shared between the content and a
// region rendered fine and failed only when the reader typed. The request now
// names its scope, and a key need only be unique within one, as a deferred
// node's is (ADR-0099).
it('builds only the scope the request names, and answers each scope\'s own action', function (): void {
    Page::route('ams-counted', AmsCountedPage::class);
    AmsCountedPage::$built = [];

    $content = amsScope($this, '/ams-counted', ['state' => ['method' => 'express'], 'updated' => 'method', 'action' => 'shared'])[Page::ACTION_SCOPE_PROP];

    expect(AmsCountedPage::$built)->toBe(['content' => 1])
        ->and($content['props']['label'])->toBe('Estimate delivery');

    AmsCountedPage::$built = [];
    $region = amsScope($this, '/ams-counted', ['state' => ['method' => 'express'], 'updated' => 'method', 'action' => 'shared', 'region' => 'orders'])[Page::ACTION_SCOPE_PROP];

    expect(AmsCountedPage::$built)->toBe(['orders' => 1])
        ->and($region['props']['label'])->toBe('In the region')
        ->and(amsFieldNames($region))->toBe(['method', 'eta', 'fee']);
});

it('answers nothing for a region the page does not declare', function (): void {
    Page::route('ams-counted', AmsCountedPage::class);

    expect(amsScope($this, '/ams-counted', ['state' => [], 'updated' => 'method', 'action' => 'shared', 'region' => 'nope'])[Page::ACTION_SCOPE_PROP])->toBeNull();
});

it('re-evaluates no action the reader cannot see, and none the page does not carry', function (): void {
    foreach (['secret', 'buried', 'nope'] as $key) {
        expect(amsScope($this, '/ams', ['state' => ['method' => 'express'], 'updated' => 'method', 'action' => $key])[Page::ACTION_SCOPE_PROP])->toBeNull();
    }
});

it('refuses a reactive modal action with no key, two sharing one, and one inside a form', function (Closure $content, string $message): void {
    $page = new class($content) extends Page
    {
        public function __construct(private Closure $build) {}

        protected function content(): array
        {
            return ($this->build)();
        }
    };

    // Each refusal runs before the endpoint's route is verified, so the page is
    // invoked directly rather than routed.
    expect(fn () => invokePage($page, inertiaRequest('/ams-refusal')))->toThrow(LogicException::class, $message);
})->with([
    'no key' => [fn (): array => [Action::make('Estimate')->action('/x')->schema([
        Select::make('method')->options(['a' => 'A'])->live(),
        TextInput::make('fee')->visible(fn (Get $get): bool => $get('method') === 'a'),
    ])], 'key()'],
    'a shared key' => [fn (): array => [amsEstimateAction(), amsEstimateAction()], 'share the key "estimate"'],
    'inside a form' => [fn (): array => [Form::make('/x')->schema([amsEstimateAction()])], 'inside a form'],
]);

// Found by the refuter: the modal's pass pushed its context onto an action
// nested in its schema, so that action's own live() field passed the refusal and
// shipped as a flag nothing answered. An action is the boundary of the scope.
it('keeps refusing a live field in an action nested inside a wired modal\'s schema', function (): void {
    $outer = fn (): array => [Action::make('Outer')->key('outer')->action('/x/o')->schema([
        Select::make('m')->options(['a' => 'A', 'b' => 'B'])->live(),
        TextInput::make('x')->visible(fn (Get $get): bool => $get('m') === 'b'),
        Action::make('Inner')->key('inner')->action('/x/i')->schema([Select::make('q')->options(['a' => 'A'])->live()]),
    ])];

    $page = new class($outer) extends Page
    {
        public function __construct(private Closure $build) {}

        protected function content(): array
        {
            return ($this->build)();
        }
    };

    Page::route('ams-nested', $page::class);
    app()->instance($page::class, $page);
    $this->withoutExceptionHandling();

    expect(fn () => invokePage($page, inertiaRequest('/ams-nested')))->toThrow(LogicException::class, 'The field "q" cannot be live()');
});

it('stops a page form\'s context at an action inside it, so that action\'s modal field cannot ride it', function (): void {
    $form = Form::make('/x')->reactive('/x/_oriel/reactive')->schema([
        Select::make('plan')->options(['a' => 'A'])->live(),
        TextInput::make('po')->visible(fn (Get $get): bool => $get('plan') === 'a'),
        Action::make('Help')->action('/x/help')->schema([Select::make('topic')->options(['a' => 'A'])->live()]),
    ]);

    expect(fn () => $form->toNode())->toThrow(LogicException::class, 'The field "topic" cannot be live()');
});

it('keeps refusing live() in a modal no page wires', function (): void {
    $unwired = Action::make('Estimate')->key('estimate')->action('/x')->schema([Select::make('method')->options(['a' => 'A'])->live()]);

    expect(fn () => $unwired->toNode())->toThrow(LogicException::class, 'cannot be live() inside a modal action schema');
});

it('takes the endpoint only for a modal form, and only a real one', function (): void {
    expect(fn () => Action::make('Go')->action('/x')->reactive('/x/_oriel/reactive'))->toThrow(InvalidArgumentException::class, 'schema()')
        ->and(fn () => amsEstimateAction()->reactive(''))->toThrow(InvalidArgumentException::class, 'URL');
});

it('refuses extraProps that declare the reserved action scope prop', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [];
        }

        protected function extraProps(): array
        {
            return [Page::ACTION_SCOPE_PROP => 'mine'];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))->toThrow(RuntimeException::class, Page::ACTION_SCOPE_PROP);
});

// Found by the refuter: the resource routes gave only create and edit a
// re-evaluation twin, so a reactive row action on a resource's list, or a
// reactive header action on its view page, was wired to an endpoint nothing
// answered and the page itself refused to render.
class AmsWidget extends Model
{
    protected $table = 'ams_widgets';

    protected $guarded = [];

    public $timestamps = false;
}

class AmsWidgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['name' => ['required']];
    }
}

class AmsWidgetView extends ViewRecord
{
    protected function getHeaderActions(): array
    {
        return [amsEstimateAction('view-estimate')->label('Estimate for '.$this->getRecord()->getAttribute('name'))];
    }
}

class AmsWidgetResource extends Resource
{
    protected static ?string $model = AmsWidget::class;

    protected static ?string $storeRequest = AmsWidgetRequest::class;

    protected static ?string $updateRequest = AmsWidgetRequest::class;

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'create' => CreateRecord::class, 'view' => AmsWidgetView::class, 'edit' => EditRecord::class];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(AmsWidget::query())->columns([TextColumn::make('name')])->recordActions([amsEstimateAction('row-estimate')]);
    }
}

it('answers a reactive modal on a resource\'s list and view pages, each through its own route', function (): void {
    Schema::create('ams_widgets', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    AmsWidgetResource::routes('ams-widgets');
    $widget = AmsWidget::create(['name' => 'Anvil']);

    $this->get('/ams-widgets', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();
    $this->get("/ams-widgets/{$widget->getKey()}", ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();

    $row = amsScope($this, '/ams-widgets', ['state' => ['method' => 'express'], 'updated' => 'method', 'action' => 'row-estimate'])[Page::ACTION_SCOPE_PROP];
    $header = amsScope($this, "/ams-widgets/{$widget->getKey()}", ['state' => ['method' => 'express'], 'updated' => 'method', 'action' => 'view-estimate'])[Page::ACTION_SCOPE_PROP];

    // The view page's header action is rebuilt with the record its own route
    // resolved, which is how a record page's modal reaches its record.
    expect(amsFieldNames($row))->toBe(['method', 'eta', 'fee'])
        ->and(amsFieldNames($header))->toBe(['method', 'eta', 'fee'])
        ->and($header['props']['label'])->toBe('Estimate for Anvil');

    Schema::dropIfExists('ams_widgets');
});
