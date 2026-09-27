<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Tests\Fixtures\FixtureProject;
use Oriel\Oriel\Tests\Fixtures\FixtureTask;

/**
 * The polymorphic picker. The assertion that carries it is the first one: this builder adds no
 * node type. Everything else follows from that.
 */
function morphForm(MorphToSelect $field): array
{
    return Form::make('/tasks')->reactive('/tasks/_oriel/reactive')->schema([$field])->toNode();
}

function morphField(): MorphToSelect
{
    return MorphToSelect::make('assignable')
        ->label('Assigned to')
        ->types([
            Type::make(FixtureProject::class)->label('Project')->options([1 => 'Apollo']),
            Type::make(FixtureTask::class)->label('Task')->options([7 => 'Ship it']),
        ]);
}

it('emits a fieldset over two selects and no node type of its own', function () {
    $fieldset = morphForm(morphField())['children'][0];

    expect($fieldset['type'])->toBe('fieldset')
        ->and($fieldset['props']['label'])->toBe('Assigned to')
        ->and($fieldset['children'])->toHaveCount(2)
        ->and($fieldset['children'][0]['type'])->toBe('select')
        ->and($fieldset['children'][1]['type'])->toBe('select');
});

// Laravel's own morphTo() convention, which is what lets this field work on a
// page form with no model behind it.
it('derives both column names from the relationship name', function () {
    $children = morphForm(morphField())['children'][0]['children'];

    expect($children[0]['props']['name'])->toBe('assignable_type')
        ->and($children[1]['props']['name'])->toBe('assignable_id');
});

it('takes explicit column names for a relation that renamed them', function () {
    $field = morphField()->columnNames('owner_kind', 'owner_ref');
    $children = morphForm($field)['children'][0]['children'];

    expect($children[0]['props']['name'])->toBe('owner_kind')
        ->and($children[1]['props']['name'])->toBe('owner_ref');
});

it('offers one option per type, keyed by its morph alias', function () {
    $type = morphForm(morphField())['children'][0]['children'][0];

    expect($type['props']['options'])->toBe([
        ['value' => FixtureProject::class, 'label' => 'Project'],
        ['value' => FixtureTask::class, 'label' => 'Task'],
    ]);
});

it('takes an explicit alias where the application registered a morph map', function () {
    $field = MorphToSelect::make('assignable')->types([
        Type::make(FixtureProject::class)->alias('project')->label('Project'),
    ]);

    expect(morphForm($field)['children'][0]['children'][0]['props']['options'])
        ->toBe([['value' => 'project', 'label' => 'Project']]);
});

it('marks the type selector live, because the key selector reads it', function () {
    expect(morphForm(morphField())['children'][0]['children'][0]['props']['live'])->toBeTrue();
});

// The DIVERGENCE from v5, asserted rather than only written down: v5 hides the
// key selector until a type is chosen and then needs dehydratedWhenHidden() to
// keep the column in the payload. A hidden Oriel field is absent from the tree
// and therefore absent from the submitted body, so hiding it would let an edit
// form clear the type while the stale foreign key survived.
it('disables the key selector rather than hiding it while no type is chosen', function () {
    $key = morphForm(morphField())['children'][0]['children'][1];

    expect($key['props']['disabled'])->toBeTrue()
        ->and($key['props']['options'])->toBe([]);
});

// The positive control for the suppression above: with a type chosen the key
// selector is enabled and carries that type's records, so "disabled" is the
// empty state rather than the field being broken.
it('enables the key selector and fills it once a type is chosen', function () {
    $form = Form::make('/tasks')
        ->reactive('/tasks/_oriel/reactive')
        ->schema([morphField()])
        ->state(FormState::make(['assignable_type' => FixtureTask::class]));

    $key = $form->toNode()['children'][0]['children'][1];

    expect($key['props'])->not->toHaveKey('disabled')
        ->and($key['props']['options'])->toBe([['value' => 7, 'label' => 'Ship it']])
        ->and($key['props']['label'])->toBe('Task');
});

// The key is disabled with no type, yet still written, so clearing the type clears the key; with
// no options only null passes, so a forged key cannot ride the cleared type.
it('writes the cleared key when the type is cleared, and refuses a forged one', function () {
    $validate = function (array $body): array {
        $form = Form::make('/tasks')->schema([morphField()]);
        $request = Request::create('/tasks', 'POST', $body);

        return Validator::make($body, $form->getValidationRules($request))->validate();
    };

    expect($validate(['assignable_type' => null, 'assignable_id' => null]))->toBe(['assignable_type' => null, 'assignable_id' => null])
        ->and(fn () => $validate(['assignable_type' => null, 'assignable_id' => 7]))->toThrow(ValidationException::class);
});

it('refuses a picker with no candidates', function () {
    expect(fn () => MorphToSelect::make('assignable')->types([]))
        ->toThrow(InvalidArgumentException::class, 'can pick nothing');
});

it('refuses two candidates that would store the same alias', function () {
    expect(fn () => MorphToSelect::make('assignable')->types([
        Type::make(FixtureProject::class)->alias('same'),
        Type::make(FixtureTask::class)->alias('same'),
    ]))->toThrow(InvalidArgumentException::class, 'same alias');
});

it('refuses serialization with no types at all', function () {
    expect(fn () => morphForm(MorphToSelect::make('assignable')))
        ->toThrow(InvalidArgumentException::class, 'no types()');
});

it('refuses a nameless relationship and a model class that does not exist', function () {
    expect(fn () => MorphToSelect::make(''))->toThrow(InvalidArgumentException::class, 'polymorphic relation');
    // The model is checked where it is first NEEDED rather than at make(), so
    // a fragment may name a model this package does not have; the failure lands
    // when the alias is derived.
    expect(fn () => Type::make('App\\Nope')->resolvedAlias())->toThrow(InvalidArgumentException::class, 'does not exist');
    expect(fn () => Type::make('')->resolvedAlias())->toThrow(InvalidArgumentException::class, 'does not exist');
});

// v5 swaps only the type half and leaves the key select alone
// (`forms/src/Components/MorphToSelect.php:85-99` at v5.8.4), so the assertions that matter are
// the swap, the untouched sibling, and the one call the toggle branch does not inherit.
it('draws the type half as toggle buttons when asked, and leaves the key half a select', function () {
    $children = morphForm(morphField()->typeSelectToggleButtons())['children'][0]['children'];
    $asSelect = morphForm(morphField())['children'][0]['children'];

    expect($children[0]['type'])->toBe('toggle-buttons')
        // The candidates are the same list under either drawing, which is what
        // makes this a presentation flag rather than a second type vocabulary.
        ->and($children[0]['props']['options'])->toBe($asSelect[0]['props']['options'])
        ->and($children[0]['props']['inline'])->toBeTrue()
        ->and($children[0]['props']['hiddenLabel'])->toBeTrue()
        ->and($children[1]['type'])->toBe('select');
});

it('keeps the type half a select by default and when the flag is turned back off', function () {
    expect(morphForm(morphField())['children'][0]['children'][0]['type'])->toBe('select')
        ->and(morphForm(morphField()->typeSelectToggleButtons(false))['children'][0]['children'][0]['type'])->toBe('select');
});

// searchable() reaches the key selector, which can hold an unbounded list, and
// never the toggle bar, which cannot be searched in either framework.
it('does not forward searchable to the toggle bar', function () {
    $children = morphForm(morphField()->searchable()->typeSelectToggleButtons())['children'][0]['children'];

    expect($children[0]['props'])->not->toHaveKey('searchable')
        ->and($children[1]['props']['searchable'])->toBeTrue();
});
