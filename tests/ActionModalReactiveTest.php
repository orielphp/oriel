<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;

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

    // The same posted state, naming the modal and then naming nothing. Only the
    // second is the page form's own re-evaluation, so only it reveals the field.
    expect(amsFieldNames($post(['state' => ['plan' => 'annual'], 'updated' => 'plan', 'action' => 'estimate'])))->toBe(['plan'])
        ->and(amsFieldNames($post(['state' => ['plan' => 'annual'], 'updated' => 'plan'])))->toBe(['plan', 'purchase_order']);
});

it('finds a row action\'s modal inside its table, keeping the row placeholder for the client to fill', function (): void {
    $scope = amsScope($this, '/ams', ['state' => ['reason' => 'other'], 'updated' => 'reason', 'action' => 'refund'])[Page::ACTION_SCOPE_PROP];

    expect(amsFieldNames($scope))->toBe(['reason', 'note'])
        ->and($scope['props']['action'])->toBe('/ams/refund/{key}');
});

it('finds a row action inside a region', function (): void {
    Page::route('ams-region', AmsRegionPage::class);

    $scope = amsScope($this, '/ams-region', ['state' => ['reason' => 'other'], 'updated' => 'reason', 'action' => 'refund'])[Page::ACTION_SCOPE_PROP];

    expect(amsFieldNames($scope))->toBe(['reason', 'note']);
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
