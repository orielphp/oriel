<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Repeater\TableColumn as RepeaterTableColumn;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Support\FormState;

// ADR-0158: distinct(), disableOptionsWhenSelectedInSiblingRepeaterItems() and
// fixIndistinctState(), and the reactivity scan that counts a state-reading disable condition.

function distinctProducts(): array
{
    return ['chair' => 'Chair', 'desk' => 'Desk', 'lamp' => 'Lamp'];
}

function distinctOrderForm(?Closure $item = null): Form
{
    return Form::make('/orders')->schema([
        Repeater::make('items')->schema([
            ($item ?? fn (): Select => Select::make('product_id')->label('Product')->options(distinctProducts())->distinct())(),
            TextInput::make('qty'),
        ]),
    ]);
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, list<string>>
 */
function distinctErrors(Form $form, array $payload): array
{
    $request = Request::create('/orders', 'POST', $payload);

    return Validator::make(
        $payload,
        $form->getValidationRules($request),
        $form->getValidationMessages($request),
        $form->getValidationAttributes($request),
    )->errors()->toArray();
}

/**
 * @param  array<string, mixed>  $state
 * @return array<string, mixed>
 */
function distinctNode(Form $form, array $state, ?string $updated = null): array
{
    return $form->reactive('/re-evaluate')->state(FormState::make($state, $updated))->toNode();
}

/**
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>|null
 */
function distinctField(array $node, string $name): ?array
{
    if (($node['props']['name'] ?? null) === $name) {
        return $node;
    }

    foreach ([...($node['children'] ?? []), ...array_merge([], ...array_values($node['slots'] ?? []))] as $child) {
        if (($found = distinctField($child, $name)) !== null) {
            return $found;
        }
    }

    return null;
}

/**
 * @param  array<string, mixed>  $node
 * @return list<mixed>
 */
function disabledValues(array $node, string $name): array
{
    $field = distinctField($node, $name);

    expect($field)->not->toBeNull();

    return array_values(array_map(
        static fn (array $option): mixed => $option['value'],
        array_filter($field['props']['options'], static fn (array $option): bool => ($option['disabled'] ?? false) === true),
    ));
}

describe('distinct()', function (): void {
    it('is vacuous as a plain Laravel rule on an item field, which sees one row at a time', function (): void {
        $form = distinctOrderForm(fn (): Select => Select::make('product_id')->options(distinctProducts())->rules(['distinct']));

        expect(distinctErrors($form, ['items' => [['product_id' => 'chair'], ['product_id' => 'chair']]]))->toBe([]);
    });

    it('refuses a value another row holds, on every row holding it, with the row path and message', function (): void {
        $errors = distinctErrors(distinctOrderForm(), ['items' => [['product_id' => 'chair'], ['product_id' => 'desk'], ['product_id' => 'chair']]]);

        expect(array_keys($errors))->toBe(['items.0.product_id', 'items.2.product_id'])
            ->and($errors['items.2.product_id'])->toBe(['The product field has a duplicate value.']);
    });

    it('accepts distinct rows, a lone row re-saved unchanged, and blank rows', function (): void {
        $form = distinctOrderForm();

        expect(distinctErrors($form, ['items' => [['product_id' => 'chair'], ['product_id' => 'desk']]]))->toBe([])
            ->and(distinctErrors(distinctOrderForm(), ['items' => [['product_id' => 'chair']]]))->toBe([])
            ->and(distinctErrors(distinctOrderForm(), ['items' => [['product_id' => null], ['product_id' => null]]]))->toBe([]);
    });

    it('uses the field\'s own distinct message', function (): void {
        $form = distinctOrderForm(fn (): Select => Select::make('product_id')->options(distinctProducts())->distinct()->validationMessages(['distinct' => 'Pick each product once.']));

        expect(distinctErrors($form, ['items' => [['product_id' => 'chair'], ['product_id' => 'chair']]])['items.1.product_id'])->toBe(['Pick each product once.']);
    });

    it('refuses an overlap between multiple selects and accepts disjoint ones', function (): void {
        $form = fn (): Form => distinctOrderForm(fn (): Select => Select::make('product_id')->options(distinctProducts())->multiple()->distinct());

        expect(array_keys(distinctErrors($form(), ['items' => [['product_id' => ['chair', 'desk']], ['product_id' => ['desk', 'lamp']]]])))->toBe(['items.0.product_id', 'items.1.product_id'])
            ->and(distinctErrors($form(), ['items' => [['product_id' => ['chair']], ['product_id' => ['desk', 'lamp']]]]))->toBe([]);
    });

    it('allows one true boolean among the rows, and requires one when required', function (): void {
        $form = fn (bool $required): Form => distinctOrderForm(fn (): Toggle => Toggle::make('primary')->label('Primary')->distinct()->required($required));

        expect(distinctErrors($form(false), ['items' => [['primary' => true], ['primary' => true]]])['items.1.primary'])->toBe(['Only one primary field must be selected.'])
            ->and(distinctErrors($form(false), ['items' => [['primary' => true], ['primary' => false]]]))->toBe([])
            ->and(distinctErrors($form(false), ['items' => [['primary' => false], ['primary' => false]]]))->toBe([])
            ->and(distinctErrors($form(true), ['items' => [['primary' => false], ['primary' => false]]])['items.0.primary'])->toBe(['At least one primary field must be selected.']);
    });

    it('compares a builder block\'s field across the blocks', function (): void {
        $form = Form::make('/x')->schema([
            Builder::make('content')->blocks([
                Block::make('product')->schema([Select::make('product_id')->label('Product')->options(distinctProducts())->distinct()]),
                Block::make('note')->schema([TextInput::make('text')]),
            ]),
        ]);

        $errors = distinctErrors($form, ['content' => [
            ['type' => 'product', 'data' => ['product_id' => 'desk']],
            ['type' => 'note', 'data' => ['text' => 'x']],
            ['type' => 'product', 'data' => ['product_id' => 'desk']],
        ]]);

        expect(array_keys($errors))->toBe(['content.0.data.product_id', 'content.2.data.product_id']);
    });

    it('works the same in table mode', function (): void {
        $form = Form::make('/x')->schema([
            Repeater::make('items')->table([RepeaterTableColumn::make('Product')])->schema([
                Select::make('product_id')->label('Product')->options(distinctProducts())->distinct(),
            ]),
        ]);

        expect(array_keys(distinctErrors($form, ['items' => [['product_id' => 'lamp'], ['product_id' => 'lamp']]])))->toBe(['items.0.product_id', 'items.1.product_id']);
    });

    it('compares a simple repeater\'s bare values', function (): void {
        $form = Form::make('/x')->schema([Repeater::make('tags')->simple(TextInput::make('tag')->label('Tag')->distinct())]);

        expect(array_keys(distinctErrors($form, ['tags' => ['a', 'b', 'a']])))->toBe(['tags.0', 'tags.2']);
    });

    it('does nothing outside a repeater, as in v5', function (): void {
        $form = Form::make('/x')->schema([Select::make('product_id')->options(distinctProducts())->distinct()]);

        expect(distinctErrors($form, ['product_id' => 'chair']))->toBe([]);
    });
});

describe('disableOptionsWhenSelectedInSiblingRepeaterItems()', function (): void {
    $form = fn (): Form => distinctOrderForm(fn (): Select => Select::make('product_id')->label('Product')->options(distinctProducts())->searchable()->disableOptionsWhenSelectedInSiblingRepeaterItems());

    it('disables what the other rows hold on first paint, the template holding every row\'s pick', function () use ($form): void {
        $node = $form()->fill(['items' => [['product_id' => 'chair'], ['product_id' => 'lamp']]])->reactive('/re-evaluate')->toNode();

        expect($node['props']['reactive'] ?? null)->toBe('/re-evaluate')
            ->and(disabledValues($node, 'items.0.product_id'))->toBe(['lamp'])
            ->and(disabledValues($node, 'items.1.product_id'))->toBe(['chair'])
            ->and(disabledValues($node, 'items.*.product_id'))->toBe(['chair', 'lamp']);
    });

    it('follows a pick, a removal and a reorder on the round trip', function () use ($form): void {
        $picked = distinctNode($form(), ['items' => [['product_id' => 'chair'], ['product_id' => 'desk']]], 'items.1.product_id');
        $removed = distinctNode($form(), ['items' => [['product_id' => 'desk']]]);
        $reordered = distinctNode($form(), ['items' => [['product_id' => 'desk'], ['product_id' => 'chair'], ['product_id' => null]]]);

        expect(disabledValues($picked, 'items.0.product_id'))->toBe(['desk'])
            ->and(disabledValues($picked, 'items.1.product_id'))->toBe(['chair'])
            ->and(disabledValues($removed, 'items.0.product_id'))->toBe([])
            ->and(disabledValues($reordered, 'items.0.product_id'))->toBe(['chair'])
            ->and(disabledValues($reordered, 'items.2.product_id'))->toBe(['chair', 'desk']);
    });

    it('is live and refuses a sibling\'s value a client submits anyway', function () use ($form): void {
        $node = distinctNode($form(), ['items' => [['product_id' => 'chair']]]);

        expect(distinctField($node, 'items.0.product_id')['props']['live'] ?? null)->toBeTrue()
            ->and(array_keys(distinctErrors($form(), ['items' => [['product_id' => 'chair'], ['product_id' => 'chair']]])))->toBe(['items.0.product_id', 'items.1.product_id']);
    });

    it('leaves a value both this row and a sibling hold enabled, as v5 diffs out its own state', function () use ($form): void {
        $node = distinctNode($form(), ['items' => [['product_id' => 'chair'], ['product_id' => 'chair']]]);

        expect(disabledValues($node, 'items.0.product_id'))->toBe([]);
    });

    it('disables every value a multiple select\'s siblings hold', function (): void {
        $form = distinctOrderForm(fn (): Select => Select::make('product_id')->options(distinctProducts())->multiple()->disableOptionsWhenSelectedInSiblingRepeaterItems());
        $node = distinctNode($form, ['items' => [['product_id' => ['chair']], ['product_id' => ['desk', 'lamp']]]]);

        expect(disabledValues($node, 'items.0.product_id'))->toBe(['desk', 'lamp'])
            ->and(disabledValues($node, 'items.1.product_id'))->toBe(['chair']);
    });

    it('is offered on the other three option fields', function (string $class): void {
        $form = distinctOrderForm(fn () => $class::make('product_id')->options(distinctProducts())->disableOptionsWhenSelectedInSiblingRepeaterItems());

        expect(disabledValues(distinctNode($form, ['items' => [['product_id' => 'chair'], ['product_id' => 'desk']]]), 'items.0.product_id'))->toBe(['desk']);
    })->with([Radio::class, ToggleButtons::class]);

    it('is offered on a checkbox list', function (): void {
        $form = distinctOrderForm(fn (): CheckboxList => CheckboxList::make('product_id')->options(distinctProducts())->disableOptionsWhenSelectedInSiblingRepeaterItems());

        expect(disabledValues(distinctNode($form, ['items' => [['product_id' => ['chair']], ['product_id' => ['desk']]]]), 'items.0.product_id'))->toBe(['desk']);
    });

    it('accepts distinct rows on save, so the whitelist subtracts only what the siblings hold', function () use ($form): void {
        expect(distinctErrors($form(), ['items' => [['product_id' => 'chair'], ['product_id' => 'desk'], ['product_id' => 'lamp']]]))->toBe([]);
    });

    it('disables across a builder\'s blocks and a simple repeater\'s rows, template included', function (): void {
        $builder = Form::make('/x')->schema([Builder::make('content')->blocks([
            Block::make('product')->schema([Select::make('product_id')->options(distinctProducts())->disableOptionsWhenSelectedInSiblingRepeaterItems()]),
        ])]);
        $simple = Form::make('/x')->schema([Repeater::make('tags')->simple(Select::make('tag')->label('Tag')->options(distinctProducts())->disableOptionsWhenSelectedInSiblingRepeaterItems())]);
        $blocks = distinctNode($builder, ['content' => [['type' => 'product', 'data' => ['product_id' => 'desk']], ['type' => 'product', 'data' => ['product_id' => 'lamp']]]]);
        $rows = distinctNode($simple, ['tags' => ['chair', 'desk']]);

        expect(disabledValues($blocks, 'content.0.data.product_id'))->toBe(['lamp'])
            ->and(disabledValues($blocks, 'content.*.data.product_id'))->toBe(['desk', 'lamp'])
            ->and(disabledValues($rows, 'tags.0'))->toBe(['desk'])
            ->and(disabledValues($rows, 'tags.*'))->toBe(['chair', 'desk']);
    });

    it('is refused on an options set the server does not list, whose disabled values it could not refuse', function (): void {
        $form = distinctOrderForm(fn (): Select => Select::make('product_id')->searchable()->optionsUrl('/options')->disableOptionsWhenSelectedInSiblingRepeaterItems());

        expect(fn (): array => distinctNode($form, ['items' => [['product_id' => 'chair']]]))->toThrow(LogicException::class, 'disableOptionWhen()');
    });
});

describe('fixIndistinctState()', function (): void {
    it('clears the sibling holding the value just picked, through reactiveWrites', function (): void {
        $form = distinctOrderForm(fn (): Select => Select::make('product_id')->options(distinctProducts())->fixIndistinctState());
        $node = distinctNode($form, ['items' => [['product_id' => 'desk'], ['product_id' => 'desk'], ['product_id' => 'lamp']]], 'items.0.product_id');

        expect($node['props']['reactiveWrites'])->toBe(['items.1.product_id']);
    });

    it('turns the other true booleans off', function (): void {
        $form = distinctOrderForm(fn (): Toggle => Toggle::make('primary')->fixIndistinctState());
        $node = distinctNode($form, ['items' => [['primary' => false], ['primary' => true], ['primary' => true]]], 'items.2.primary');

        expect($node['props']['reactiveWrites'])->toBe(['items.1.primary']);
    });

    it('clears a sibling in a simple repeater and in a repeater named with a dot', function (): void {
        $simple = Form::make('/x')->schema([Repeater::make('tags')->simple(Select::make('tag')->label('Tag')->options(distinctProducts())->fixIndistinctState())]);
        $dotted = Form::make('/x')->schema([Repeater::make('meta.items')->schema([Select::make('product_id')->options(distinctProducts())->fixIndistinctState()])]);

        expect(distinctNode($simple, ['tags' => ['desk', 'desk']], 'tags.0')['props']['reactiveWrites'])->toBe(['tags.1'])
            ->and(distinctNode($dotted, ['meta' => ['items' => [['product_id' => 'desk'], ['product_id' => 'desk']]]], 'meta.items.0.product_id')['props']['reactiveWrites'])->toBe(['meta.items.1.product_id']);
    });

    it('removes the overlap from a multiple sibling', function (): void {
        $form = distinctOrderForm(fn (): CheckboxList => CheckboxList::make('product_id')->options(distinctProducts())->fixIndistinctState());
        $node = distinctNode($form, ['items' => [['product_id' => ['chair', 'desk']], ['product_id' => ['desk', 'lamp']], ['product_id' => ['lamp']]]], 'items.0.product_id');

        expect($node['props']['reactiveWrites'])->toBe(['items.1.product_id']);
    });
});

it('makes a form reactive when only a disable condition reads state', function (): void {
    $form = Form::make('/x')->schema([
        Select::make('first')->options(distinctProducts())->live(),
        Select::make('second')->options(distinctProducts())->disableOptionWhen(fn (Get $get, string $value): bool => $value === $get('first')),
    ]);

    expect($form->needsReactiveEvaluation())->toBeTrue()
        ->and(disabledValues(distinctNode($form, ['first' => 'desk']), 'second'))->toBe(['desk']);
});

it('keeps a form inert when its disable condition reads no state', function (): void {
    $form = Form::make('/x')->schema([
        Select::make('second')->options(distinctProducts())->disableOptionWhen(fn (string $value): bool => $value === 'desk'),
    ]);

    expect($form->needsReactiveEvaluation())->toBeFalse();
});

it('runs an item field\'s afterStateUpdated against its own row, so its state and a relative $set are the row\'s', function (): void {
    $form = distinctOrderForm(fn (): Select => Select::make('product_id')->options(distinctProducts())->live()
        ->afterStateUpdated(function (mixed $state, Set $set): void {
            $set('qty', $state === 'desk' ? '2' : '1');
        }));

    $node = distinctNode($form, ['items' => [['product_id' => 'chair', 'qty' => null], ['product_id' => 'desk', 'qty' => null]]], 'items.1.product_id');

    expect($node['props']['reactiveWrites'])->toBe(['items.1.qty'])
        ->and(distinctField($node, 'items.1.qty')['props']['default'] ?? null)->toBe('2');
});
