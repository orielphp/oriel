<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/*
 * v5's prefixAction(), suffixAction() and hintAction() (forms/src/Components/Concerns/HasAffixes.php,
 * HasHint.php): a field's own action whose closure receives `$set`, `$get`, the field as
 * `$component` and its `$state`, run on the form's reactive pass (ADR-0159), its writes returned as
 * a reactive pass returns them (ADR-0060 and ADR-0081 amendments of 2026-11-29).
 */

const FAA_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

class FaaPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/faa/products')->key('product')->schema([
                TextInput::make('cost')->suffixAction(
                    Action::make('Copy to price')->key('copy-cost')->action(fn (Set $set, mixed $state) => $set('price', $state)),
                ),
                TextInput::make('price')->prefixAction(
                    Action::make('Double')->key('double-price')->action(fn (Set $set, Get $get) => $set('price', (string) ((float) $get('price') * 2))),
                ),
                TextInput::make('sku')->hintAction(
                    Action::make('Generate')->key('generate-sku')->action(fn (Set $set, Field $component) => $set($component->stateName() ?? '', 'SKU-'.$component->stateName())),
                ),
                TextInput::make('locked')->disabled(),
                TextInput::make('secret')->hidden(),
                TextInput::make('code')->suffixActions([
                    Action::make('Fill hidden')->key('fill-hidden')->action(fn (Set $set) => [$set('locked', 'L'), $set('secret', 'S')]),
                ]),
                TextInput::make('gone')->hidden()->suffixAction(Action::make('Never')->key('never')->action(fn (Set $set) => $set('price', 'never'))),
            ]),
        ];
    }
}

class FaaClosurePage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/faa/closures')->key('closures')->fill(['unit' => 'kg', 'note' => '', 'lines' => [['qty' => '2'], ['qty' => '5']]])->schema([
                TextInput::make('unit')->suffixAction(fn (Get $get): Action => Action::make('Per '.$get('unit'))->key('per-unit')->action(fn (Set $set) => $set('note', 'per')))
                    ->prefixActions([fn (): ?Action => null, Action::make('Plain')->key('plain')->url('/x'), fn (Field $component): Action => Action::make('From '.$component->stateName())->key('from-name')->url('/y')]),
                TextInput::make('note')->hintActions([fn (): array => [Action::make('One')->key('one')->url('/1'), Action::make('Two')->key('two')->url('/2')]]),
                Repeater::make('lines')->schema([
                    TextInput::make('qty')->suffixAction(fn (Get $get): Action => Action::make('Qty '.$get('qty'))->key('qty')->url('/q')),
                ]),
            ]),
        ];
    }
}

/** @return array<string, mixed> */
function faaScope(mixed $test, array $payload): array
{
    return $test->post('/faa/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'product', ...$payload]], [
        ...FAA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);
}

/** @return array<string, mixed>|null */
function faaField(array $tree, string $name): ?array
{
    if (($tree['props']['name'] ?? null) === $name && ($tree['type'] ?? null) !== 'action') {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = faaField($value, $name)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    Page::route('faa', FaaPage::class);
});

$state = ['cost' => '12.50', 'price' => '20', 'sku' => '', 'locked' => '', 'secret' => '', 'code' => '', 'gone' => ''];

it('draws a field\'s prefix, suffix and hint actions in its own slots, keyed for the reactive pass', function (): void {
    $envelope = $this->get('/faa', FAA_INERTIA)->assertOk()->json('props.envelope');

    expect(faaField($envelope, 'cost')['slots']['suffix-actions'][0]['props'])->toMatchArray(['label' => 'Copy to price', 'writesState' => 'copy-cost'])
        ->and(faaField($envelope, 'price')['slots']['prefix-actions'][0]['props']['writesState'])->toBe('double-price')
        ->and(faaField($envelope, 'sku')['slots']['after-label'][0]['props']['writesState'])->toBe('generate-sku')
        ->and(faaField($envelope, 'code')['slots']['suffix-actions'][0]['props']['writesState'])->toBe('fill-hidden')
        ->and(faaField($envelope, 'cost')['slots'])->not->toHaveKey('prefix-actions');
});

it('runs a suffix action with the field\'s own state and writes another field', function () use ($state): void {
    $form = faaScope($this, ['state' => $state, 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'copy-cost']]);

    expect($form['props']['reactiveWrites'])->toBe(['price'])
        ->and(faaField($form, 'price')['props']['default'])->toBe('12.50');
});

it('runs a prefix action through $get and a hint action through the field as $component', function () use ($state): void {
    expect(faaField(faaScope($this, ['state' => $state, 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'double-price']]), 'price')['props']['default'])->toBe('40')
        ->and(faaField(faaScope($this, ['state' => $state, 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'generate-sku']]), 'sku')['props']['default'])->toBe('SKU-sku');
});

it('writes a disabled and a hidden target, as v5\'s Set writes any component by its path', function () use ($state): void {
    $form = faaScope($this, ['state' => $state, 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'fill-hidden']]);

    expect($form['props']['reactiveWrites'])->toEqualCanonicalizing(['locked', 'secret'])
        ->and(faaField($form, 'locked')['props']['default'])->toBe('L');
});

it('runs nothing for the action of a hidden field', function () use ($state): void {
    expect(faaScope($this, ['state' => $state, 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'never']])['props'])->not->toHaveKey('reactiveWrites');
});

it('refuses a hint action on a Hidden field, which draws no label row', function (): void {
    expect(fn () => Hidden::make('token')->hintAction(Action::make('Go')->url('/x')))->toThrow(InvalidArgumentException::class);
});

it('takes v5\'s Closure for an affix or hint action and a list holding closures, evaluated with the field\'s injections, null left out, order kept', function (): void {
    Page::route('faa-closures', FaaClosurePage::class);

    $envelope = $this->get('/faa-closures', FAA_INERTIA)->assertOk()->json('props.envelope');
    $labels = static fn (?array $field, string $slot): array => array_map(static fn (array $action): string => $action['props']['label'], $field['slots'][$slot] ?? []);

    expect($labels(faaField($envelope, 'unit'), 'suffix-actions'))->toBe(['Per kg'])
        ->and($labels(faaField($envelope, 'unit'), 'prefix-actions'))->toBe(['Plain', 'From unit'])
        ->and($labels(faaField($envelope, 'note'), 'after-label'))->toBe(['One', 'Two'])
        ->and(faaField($envelope, 'unit')['slots']['suffix-actions'][0]['props']['writesState'])->toBe('per-unit');

    expect($labels(faaField($envelope, 'lines.0.qty'), 'suffix-actions'))->toBe(['Qty 2'])
        ->and($labels(faaField($envelope, 'lines.1.qty'), 'suffix-actions'))->toBe(['Qty 5']);
});

it('runs a closure-made affix action on the reactive pass', function (): void {
    Page::route('faa-closures', FaaClosurePage::class);

    $form = $this->post('/faa-closures/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'closures', 'state' => ['unit' => 'kg', 'note' => '', 'lines' => []], 'updated' => null, Page::REACTIVE_CALL_KEY => ['action' => 'per-unit']]], [
        ...FAA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);

    expect($form['props']['reactiveWrites'])->toBe(['note']);
});

it('refuses a closure that returns something other than an action', function (): void {
    expect(fn () => TextInput::make('x')->suffixAction(fn (): string => 'nope')->toNode())->toThrow(InvalidArgumentException::class, 'Return an action, a list of actions, or null');
});

it('resolves a closure-made affix action again with the state a reactive pass sends', function (): void {
    Page::route('faa-closures', FaaClosurePage::class);

    $form = $this->post('/faa-closures/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [Page::REACTIVE_FORM_KEY => 'closures', 'state' => ['unit' => 'lb', 'note' => '', 'lines' => [['qty' => '7']]], 'updated' => 'unit']], [
        ...FAA_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => Page::FORM_SCOPE_PROP,
    ])->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);

    $labels = static fn (?array $field): array => array_map(static fn (array $action): string => $action['props']['label'], $field['slots']['suffix-actions'] ?? []);

    expect($labels(faaField($form, 'unit')))->toBe(['Per lb'])
        ->and($labels(faaField($form, 'lines.0.qty')))->toBe(['Qty 7']);
});
