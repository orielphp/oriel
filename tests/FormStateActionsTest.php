<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Enums\Operation;

/*
 * Actions that write form state, as v5's do: a section header action and a repeater item action
 * whose action() closure asks for `$set` run on the form's reactive pass, and an item action's
 * url() and visibility are asked per item.
 */

const FSA_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

class FsaPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/fsa/orders')->key('order')->operation(request()->query('edit') === '1' ? Operation::Edit : Operation::Create)->schema([
                Section::make('Order items')
                    ->afterHeader([
                        Action::make('Reset')
                            ->requiresConfirmation()
                            ->color('danger')
                            ->action(fn (Set $set) => $set('items', [])),
                        // A hidden action is never run, whatever a payload names.
                        Action::make('Wipe')->hidden()->action(fn (Set $set) => $set('items', [])),
                        // Nor is a disabled one.
                        Action::make('Clear')->disabled()->action(fn (Set $set) => $set('items', [])),
                    ])
                    ->schema([
                        Repeater::make('items')
                            ->schema([TextInput::make('product_id')->live(), TextInput::make('unit_price')])
                            ->extraItemActions([
                                Action::make('Open product')
                                    ->key('open-product')
                                    ->url(function (array $arguments, Repeater $component): ?string {
                                        $product = $component->getItemStateSnapshot($arguments['item'])['product_id'];

                                        return blank($product) ? null : '/products/'.$product.'/edit';
                                    })
                                    ->openUrlInNewTab()
                                    ->hidden(fn (array $arguments, Repeater $component): bool => blank($component->getItemStateSnapshot($arguments['item'])['product_id'])),
                                // A url closure answering null hides the action on that item, with no hidden() beside it.
                                Action::make('Track')
                                    ->key('track')
                                    ->url(fn (array $arguments, Repeater $component): ?string => blank($product = $component->getItemStateSnapshot($arguments['item'])['product_id']) ? null : '/track/'.$product),
                                Action::make('Clear price')
                                    ->key('clear-price')
                                    ->action(fn (Set $set, array $arguments) => $set('items.'.$arguments['item'].'.unit_price', '0.00')),
                                Action::make('Only on edit')->key('only-on-edit')->action('/fsa/edit-only')->hiddenOn(Operation::Create),
                            ]),
                    ]),
                // A section hidden for this state hides its header actions with it.
                Section::make('Archived')
                    ->hidden(fn (Get $get): bool => $get('items') !== [])
                    ->afterHeader([Action::make('Restore')->action(fn (Set $set) => $set('items', []))])
                    ->schema([TextInput::make('note')]),
            ]),
        ];
    }
}

/** @return array<string, mixed> */
function fsaScope(mixed $test, array $payload, string $query = ''): array
{
    return $test->post('/fsa/'.Page::REACTIVE_SEGMENT.$query, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'order', ...$payload]], [
        ...FSA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);
}

/**
 * @param  array<mixed>  $tree
 * @return list<array<string, mixed>>
 */
function fsaOfType(array $tree, string $type): array
{
    $found = ($tree['type'] ?? null) === $type ? [$tree] : [];

    foreach ($tree as $value) {
        if (is_array($value)) {
            $found = [...$found, ...fsaOfType($value, $type)];
        }
    }

    return $found;
}

beforeEach(function (): void {
    Page::route('fsa', FsaPage::class);
});

$rows = [['product_id' => '7', 'unit_price' => '12.00'], ['product_id' => '', 'unit_price' => '']];

it('draws a state writing action with its key in place of a route, and no closure on the wire', function (): void {
    $envelope = $this->get('/fsa', FSA_INERTIA)->assertOk()->json('props.envelope');
    $reset = collect(fsaOfType($envelope, 'action'))->firstWhere('props.label', 'Reset');

    expect($reset['props']['writesState'])->toBe('reset')
        ->and($reset['props'])->not->toHaveKey('action')
        ->and($reset['props']['confirm'] ?? null)->toBeTrue()
        ->and(collect(fsaOfType($envelope, 'action'))->firstWhere('props.label', 'Wipe'))->toBeNull()
        ->and(fsaOfType($envelope, 'form')[0]['props']['reactive'] ?? null)->toEndWith('/fsa/'.Page::REACTIVE_SEGMENT);
});

it('runs a section header action\'s closure on the pass its click sends, and answers the write', function () use ($rows): void {
    $form = fsaScope($this, ['state' => ['items' => $rows], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'reset']]);

    expect($form['props']['reactiveWrites'])->toBe(['items'])
        ->and(fsaOfType($form, 'repeater-item'))->toHaveCount(1); // only the template

    // The positive control's pair: the same pass naming no call writes nothing.
    $plain = fsaScope($this, ['state' => ['items' => $rows], 'updated' => null]);

    expect($plain['props'])->not->toHaveKey('reactiveWrites')
        ->and(fsaOfType($plain, 'repeater-item'))->toHaveCount(3);
});

it('runs nothing for a hidden or disabled action, one inside a hidden section, or a key naming none', function () use ($rows): void {
    foreach (['wipe', 'clear', 'restore', 'nothing'] as $key) {
        expect(fsaScope($this, ['state' => ['items' => $rows], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => $key]])['props'])->not->toHaveKey('reactiveWrites');
    }

    // The positive control: once the section shows, its action runs.
    expect(fsaScope($this, ['state' => ['items' => []], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'restore']])['props']['reactiveWrites'])->toBe(['items']);
});

it('runs no item action for an item the state does not hold', function () use ($rows): void {
    foreach ([2, -1] as $item) {
        expect(fsaScope($this, ['state' => ['items' => $rows], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'clear-price', 'field' => 'items', 'item' => $item]])['props'])->not->toHaveKey('reactiveWrites');
    }
});

it('runs an item action\'s closure told its item, and writes into that row', function () use ($rows): void {
    $form = fsaScope($this, ['state' => ['items' => $rows], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'clear-price', 'field' => 'items', 'item' => 1]]);

    expect($form['props']['reactiveWrites'])->toBe(['items.1.unit_price'])
        ->and(collect(fsaOfType($form, 'text-input'))->firstWhere('props.name', 'items.1.unit_price')['props']['default'])->toBe('0.00')
        // An item action is found on the field the click names.
        ->and(fsaScope($this, ['state' => ['items' => $rows], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'clear-price', 'field' => 'other', 'item' => 1]])['props'])->not->toHaveKey('reactiveWrites');
});

it('asks an item action\'s url and visibility per item, the template as a blank item, and hiddenOn() of the form\'s operation', function () use ($rows): void {
    $form = fsaScope($this, ['state' => ['items' => $rows], 'updated' => null]);
    $repeater = fsaOfType($form, 'repeater')[0];
    [$first, $second] = $repeater['children'];

    $drawn = array_column($repeater['slots']['item-actions'], 'key');

    expect($first['props']['itemActions'])->toBe(['open-product' => ['url' => '/products/7/edit'], 'track' => ['url' => '/track/7']])
        ->and($second['props']['itemActions'])->toBe(['open-product' => ['hidden' => true], 'track' => ['hidden' => true]])
        ->and($repeater['slots']['template'][0]['props']['itemActions'])->toBe(['open-product' => ['hidden' => true], 'track' => ['hidden' => true]])
        // The url closure is the item's to answer, so the shared node carries none.
        ->and($repeater['slots']['item-actions'][0]['props'])->not->toHaveKey('url')
        ->and($repeater['slots']['item-actions'][0]['props']['urlInNewTab'])->toBeTrue()
        // hiddenOn() answers from the form's operation.
        ->and($drawn)->toBe(['open-product', 'track', 'clear-price'])
        // The positive control: on an edit form the same action is drawn.
        ->and(array_column(fsaOfType(fsaScope($this, ['state' => ['items' => $rows], 'updated' => null], '?edit=1'), 'repeater')[0]['slots']['item-actions'], 'key'))->toBe(['open-product', 'track', 'clear-price', 'only-on-edit']);
});

it('refuses a state writing action that also opens a modal form or visits a url', function (): void {
    expect(fn () => Action::make('Both')->action(fn (Set $set) => $set('a', 1))->schema([TextInput::make('a')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'writes form state');
});

it('answers a builder\'s item action per block', function (): void {
    $form = Form::make('/pages')->schema([
        Builder::make('content')
            ->blocks([Block::make('heading')->schema([TextInput::make('text')])])
            ->extraItemActions([
                Action::make('Peek')->key('peek')->action('/peek')->hidden(fn (array $arguments, Builder $component): bool => blank($component->getItemStateSnapshot($arguments['item'])['text'] ?? null)),
            ]),
    ])->fill(['content' => [['type' => 'heading', 'data' => ['text' => 'Hello']], ['type' => 'heading', 'data' => ['text' => '']]]]);
    $node = fsaOfType($form->toNode(), 'builder')[0];

    expect($node['children'][0]['props'])->not->toHaveKey('itemActions')
        ->and($node['children'][1]['props']['itemActions'])->toBe(['peek' => ['hidden' => true]])
        ->and(array_column($node['slots']['item-actions'], 'key'))->toBe(['peek']);
});

class FsaRefusedPage extends Page
{
    protected function content(): array
    {
        $refused = static fn (Action $action): Action => $action->authorize(fn (): bool => FsaGate::$allowed)->authorizationMessage('Not allowed')->authorizationNotification();

        return [
            Form::make('/fsa/orders')->key('order')->schema([
                Section::make('Order items')
                    ->afterHeader([$refused(Action::make('Forbid'))->action(fn (Set $set) => $set('items', []))])
                    ->schema([
                        Repeater::make('items')
                            ->schema([TextInput::make('unit_price')])
                            ->extraItemActions([$refused(Action::make('Zero')->key('zero'))->action(fn (Set $set, array $arguments) => $set('items.'.$arguments['item'].'.unit_price', '0.00'))]),
                    ]),
            ]),
        ];
    }
}

final class FsaGate
{
    public static bool $allowed = false;
}

// v5 refuses the mount of an action refused under authorizationNotification() with the refusal as a toast (actions/src/Concerns/InteractsWithActions.php:179-185).
it('runs no state writing action refused under authorizationNotification(), and sends the refusal as a toast', function () use ($rows): void {
    Page::route('fsa-refused', FsaRefusedPage::class);
    $pass = fn (array $call): array => $this->post('/fsa-refused/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'order', 'state' => ['items' => $rows], 'updated' => null, Page::REACTIVE_CALL_KEY => $call]], [
        ...FSA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props');
    $header = ['action' => 'forbid'];
    $item = ['action' => 'zero', 'field' => 'items', 'item' => 1];

    FsaGate::$allowed = false;

    foreach ([$header, $item] as $call) {
        $this->flushSession();

        $props = $pass($call);

        expect($props[Page::FORM_SCOPE_PROP]['props'])->not->toHaveKey('reactiveWrites')
            ->and(array_column($props['oriel']['notifications'], 'title'))->toBe(['Not allowed']);
    }

    // The positive control: the reader the actions allow runs both.
    FsaGate::$allowed = true;

    expect($pass($header)[Page::FORM_SCOPE_PROP]['props']['reactiveWrites'])->toBe(['items'])
        ->and($pass($item)[Page::FORM_SCOPE_PROP]['props']['reactiveWrites'])->toBe(['items.1.unit_price']);
});

it('draws the refusal toast of a refused state writing action on the reactive answer itself', function () use ($rows): void {
    Page::route('fsa-refused', FsaRefusedPage::class);
    FsaGate::$allowed = false;

    $props = $this->post('/fsa-refused/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'order', 'state' => ['items' => $rows], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'forbid']]], [
        ...FSA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props');

    expect(array_column($props['oriel']['notifications'], 'title'))->toBe(['Not allowed']);
});

class FsaTwinPage extends Page
{
    protected function content(): array
    {
        // v5's idiom: one factory on many fields, each clearing its own field through `$component`.
        $clear = fn (): Action => Action::make('Clear')->action(fn (Set $set, TextInput $component) => $set((string) $component->stateName(), null));

        return [
            Form::make('/fsa/twins')->key('twins')->schema([
                TextInput::make('first')->suffixAction($clear()),
                TextInput::make('second')->hintAction($clear()),
            ]),
        ];
    }
}

it('runs the closure of the field a call names when two fields carry an action of one key, and the first match without a field', function (): void {
    Page::route('fsa-twins', FsaTwinPage::class);

    $pass = fn (array $call): array => $this->post('/fsa-twins/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'twins', 'state' => ['first' => 'a', 'second' => 'b'], 'updated' => null, Page::REACTIVE_CALL_KEY => $call]], [
        ...FSA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP.'.props');

    expect($pass(['action' => 'clear', 'field' => 'second'])['reactiveWrites'])->toBe(['second'])
        ->and($pass(['action' => 'clear', 'field' => 'first'])['reactiveWrites'])->toBe(['first'])
        // A request from a renderer that names no field keeps the first match.
        ->and($pass(['action' => 'clear'])['reactiveWrites'])->toBe(['first'])
        // A field that carries no such action runs nothing.
        ->and($pass(['action' => 'clear', 'field' => 'third']))->not->toHaveKey('reactiveWrites');
});

it('reads a negative item as no item, as the call route reads it, so a forged one does not unname the field', function (): void {
    Page::route('fsa-twins', FsaTwinPage::class);

    $pass = fn (array $call): array => $this->post('/fsa-twins/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'twins', 'state' => ['first' => 'a', 'second' => 'b'], 'updated' => null, Page::REACTIVE_CALL_KEY => $call]], [
        ...FSA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP.'.props');

    // A field that carries no such action runs nothing, beside a forged item as without one.
    expect($pass(['action' => 'clear', 'field' => 'third']))->not->toHaveKey('reactiveWrites')
        ->and($pass(['action' => 'clear', 'field' => 'third', 'item' => -1]))->not->toHaveKey('reactiveWrites')
        // The positive control: a named field still runs its own action beside a negative item.
        ->and($pass(['action' => 'clear', 'field' => 'second', 'item' => -1])['reactiveWrites'])->toBe(['second']);
});

it('answers a re-evaluation naming a form with an empty name with no form, and the form it names with its own', function (): void {
    $pass = fn (string $form): mixed => $this->post('/fsa/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => $form, 'state' => ['items' => []], 'updated' => null]], [
        ...FSA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);

    expect($pass(''))->toBeNull()
        ->and($pass('order'))->not->toBeNull();
});

class FsaGroupedTwinPage extends Page
{
    protected function content(): array
    {
        $clear = fn (): Action => Action::make('Clear')->action(fn (Set $set, TextInput $component) => $set((string) $component->stateName(), null));

        return [
            Form::make('/fsa/grouped')->key('twins')->schema([
                TextInput::make('first')->hintActions([ActionGroup::make([$clear()])]),
                TextInput::make('second')->suffixActions([ActionGroup::make([ActionGroup::make([$clear()])->label('More')])]),
            ]),
        ];
    }
}

// v5 hands a group's members the component the group sits on (schemas Components/Concerns/HasActions.php prepareActionGroup()).
it('runs the closure of the field a call names when the action sits in a group in the field\'s slot', function (): void {
    Page::route('fsa-grouped', FsaGroupedTwinPage::class);

    $pass = fn (array $call): array => $this->post('/fsa-grouped/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'twins', 'state' => ['first' => 'a', 'second' => 'b'], 'updated' => null, Page::REACTIVE_CALL_KEY => $call]], [
        ...FSA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP.'.props');

    expect($pass(['action' => 'clear', 'field' => 'second'])['reactiveWrites'])->toBe(['second'])
        ->and($pass(['action' => 'clear', 'field' => 'first'])['reactiveWrites'])->toBe(['first'])
        ->and($pass(['action' => 'clear'])['reactiveWrites'])->toBe(['first']);
});
