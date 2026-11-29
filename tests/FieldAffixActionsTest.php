<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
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
