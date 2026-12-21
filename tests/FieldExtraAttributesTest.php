<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\Country;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect;
use Oriel\Oriel\Schema\Components\Fields\MorphToSelect\Type;
use Oriel\Oriel\Schema\Components\Fields\Phone;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;
use Oriel\Oriel\Tests\Fixtures\FixtureProject;
use Oriel\Oriel\Tests\Fixtures\FixtureProjectsTable;
use Oriel\Oriel\Tests\Fixtures\FixtureTask;

// v5's base extraAttributes() on every form field, beside extraInputAttributes() and
// extraFieldWrapperAttributes(). The bag rides the node as `extraAttributes`, only when set, behind
// the shared belt, and the three bags stay three props.

function fieldMakers(): array
{
    return [
        'text input' => fn () => TextInput::make('f'),
        'textarea' => fn () => Textarea::make('f'),
        'select' => fn () => Select::make('f')->options(['a' => 'A']),
        'country' => fn () => Country::make('f'),
        'checkbox' => fn () => Checkbox::make('f'),
        'checkbox list' => fn () => CheckboxList::make('f')->options(['a' => 'A']),
        'radio' => fn () => Radio::make('f')->options(['a' => 'A']),
        'toggle' => fn () => Toggle::make('f'),
        'toggle buttons' => fn () => ToggleButtons::make('f')->options(['a' => 'A']),
        'date picker' => fn () => DatePicker::make('f'),
        'date time picker' => fn () => DateTimePicker::make('f'),
        'time picker' => fn () => TimePicker::make('f'),
        'color picker' => fn () => ColorPicker::make('f'),
        'file upload' => fn () => FileUpload::make('f')->uploadUrl('/uploads'),
        'hidden' => fn () => Hidden::make('f'),
        'key value' => fn () => KeyValue::make('f'),
        'markdown editor' => fn () => MarkdownEditor::make('f'),
        'rich editor' => fn () => RichEditor::make('f'),
        'tags input' => fn () => TagsInput::make('f'),
        'slider' => fn () => Slider::make('f'),
        'repeater' => fn () => Repeater::make('f')->schema([TextInput::make('x')]),
        'builder' => fn () => Builder::make('f')->blocks([Block::make('note')->schema([TextInput::make('text')])]),
        'modal table select' => fn () => ModalTableSelect::make('f')->relationship('project', 'name')->tableConfiguration(FixtureProjectsTable::class),
        'morph to select' => fn () => MorphToSelect::make('f')->types([Type::make(FixtureProject::class)->options([1 => 'A']), Type::make(FixtureTask::class)->options([2 => 'B'])]),
        'currency' => fn () => Currency::make('f'),
        'phone' => fn () => Phone::make('f'),
        'rule builder' => fn () => RuleBuilder::make('f')->constraints([TextConstraint::make('name')]),
    ];
}

function fieldBagProps(Component $component): array
{
    $node = Form::make('/tasks')->reactive('/tasks/_oriel/reactive')->model(FixtureTask::class)->schema([$component])->toNode()['children'][0];

    return json_decode((string) json_encode($node['props'] ?? []), true);
}

beforeEach(function (): void {
    Schema::dropIfExists('fixture_projects');
    Schema::create('fixture_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
});

dataset('fields', array_map(static fn (Closure $make): array => [$make], fieldMakers()));

it('covers every field class that takes the bag, so a new field without a test fails here', function (): void {
    $users = [];

    foreach (glob(__DIR__.'/../src/Schema/Components/Fields/*.php') as $file) {
        $class = 'Oriel\\Oriel\\Schema\\Components\\Fields\\'.basename($file, '.php');
        $reflection = class_exists($class) ? new ReflectionClass($class) : null;

        if ($reflection !== null && ! $reflection->isAbstract() && in_array(CanReceiveExtraAttributes::class, class_uses_recursive($class), true)) {
            $users[] = $class;
        }
    }

    $covered = array_map(static fn (Closure $make): string => $make()::class, array_values(fieldMakers()));

    expect(array_values(array_diff($users, $covered)))->toBe([])
        ->and(array_values(array_diff($covered, $users)))->toBe([])
        ->and(array_unique($covered))->toHaveCount(26);
});

it('gives every concrete field the setter, so none can be added without it', function (): void {
    foreach (glob(__DIR__.'/../src/Schema/Components/Fields/*.php') as $file) {
        $class = 'Oriel\\Oriel\\Schema\\Components\\Fields\\'.basename($file, '.php');

        if (! class_exists($class) || (new ReflectionClass($class))->isAbstract() || ! is_subclass_of($class, Field::class)) {
            continue;
        }

        expect(method_exists($class, 'extraAttributes'), $class)->toBeTrue();
    }
});

it('sends a bag only when the author set one', function (Closure $make): void {
    expect(fieldBagProps($make()))->not->toHaveKey('extraAttributes')
        ->and(fieldBagProps($make()->extraAttributes(['data-testid' => 'x']))['extraAttributes'])->toBe(['data-testid' => 'x']);
})->with('fields');

it('runs the belt and passes hostile values raw', function (Closure $make): void {
    $hostile = ['onclick' => 'alert(1)', 'style' => 'position:fixed;inset:0', 'srcdoc' => '<b>'];

    expect(fieldBagProps($make()->extraAttributes($hostile))['extraAttributes'])->toBe($hostile);

    foreach (['a b', 'a>b', 'innerHTML', 'onVnodeMounted', '__proto__', 'key'] as $name) {
        expect(fn () => $make()->extraAttributes([$name => 'x']), $name)->toThrow(InvalidArgumentException::class);
    }
})->with('fields');

it('replaces by default and merges on request', function (Closure $make): void {
    $props = fieldBagProps($make()->extraAttributes(['data-a' => '1'])->extraAttributes(['data-b' => '2'])->extraAttributes(fn (): array => ['data-c' => '3'], merge: true));

    expect($props['extraAttributes'])->toBe(['data-b' => '2', 'data-c' => '3']);
})->with('fields');

it('keeps the three bags three props, so none collides with another', function (Closure $make): void {
    $field = $make()->extraAttributes(['data-bag' => 'base']);
    $expected = ['extraAttributes' => ['data-bag' => 'base']];

    if (method_exists($field, 'extraFieldWrapperAttributes') && ! $field instanceof Hidden) {
        $field->extraFieldWrapperAttributes(['data-bag' => 'wrapper']);
        $expected['extraFieldWrapperAttributes'] = ['data-bag' => 'wrapper'];
    }

    if (method_exists($field, 'extraInputAttributes')) {
        $field->extraInputAttributes(['data-bag' => 'input']);
        $expected['extraInputAttributes'] = ['data-bag' => 'input'];
    }

    $props = fieldBagProps($field);

    foreach ($expected as $key => $bag) {
        expect($props[$key], $key)->toBe($bag);
    }
})->with('fields');

it('resolves a closure with the form state, inside a repeater item too', function (): void {
    $repeater = Repeater::make('lines')->schema([
        TextInput::make('kind')->default('hours'),
        TextInput::make('rate')->extraAttributes(fn (Get $get): array => ['data-kind' => (string) $get('kind')]),
    ]);

    $form = Form::make('/tasks')->reactive('/tasks/_oriel/reactive')->schema([
        TextInput::make('method')->default('express')->live(),
        TextInput::make('title')->extraAttributes(fn (Get $get): array => ['data-method' => (string) $get('method')]),
        $repeater,
    ])->fill(['lines' => [['kind' => 'fixed']]]);

    $node = $form->toNode();
    $bag = static fn (array $field): array => json_decode((string) json_encode($field['props']['extraAttributes']), true);

    expect($bag($node['children'][1]))->toBe(['data-method' => 'express'])
        ->and($bag($node['children'][2]['children'][0]['children'][1]))->toBe(['data-kind' => 'fixed']);

    // The reactive pass serializes the same tree again against the changed state, so the bag follows it.
    $form->fill(['method' => 'standard', 'lines' => [['kind' => 'hours']]]);
    $again = $form->toNode();

    expect($bag($again['children'][1]))->toBe(['data-method' => 'standard'])
        ->and($bag($again['children'][2]['children'][0]['children'][1]))->toBe(['data-kind' => 'hours']);
});
