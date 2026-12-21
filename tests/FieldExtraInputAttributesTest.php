<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

// `extraInputAttributes()`, v5's bag for the control a field draws, beside the wrapper bag that
// reaches the frame around it. Only the field types v5 gives the setter have it.

function inputProps(object $field): array
{
    return json_decode((string) json_encode($field->toNode()['props']), true);
}

dataset('input bag fields', [
    'text input' => [fn () => TextInput::make('title')],
    'textarea' => [fn () => Textarea::make('notes')],
    'checkbox' => [fn () => Checkbox::make('terms')],
    'color picker' => [fn () => ColorPicker::make('brand')],
    'native date picker' => [fn () => DatePicker::make('due')],
    'native date and time picker' => [fn () => DateTimePicker::make('start')],
    'native time picker' => [fn () => TimePicker::make('at')],
    'radio' => [fn () => Radio::make('plan')->options(['a' => 'A', 'b' => 'B'])],
    'checkbox list' => [fn () => CheckboxList::make('tags')->options(['a' => 'A', 'b' => 'B'])],
    'toggle buttons' => [fn () => ToggleButtons::make('size')->options(['a' => 'A', 'b' => 'B'])],
    'select' => [fn () => Select::make('role')->options(['a' => 'A', 'b' => 'B'])],
    'tags input' => [fn () => TagsInput::make('tags')],
    'file upload' => [fn () => FileUpload::make('attachment')->uploadUrl('/uploads')],
    'rich editor' => [fn () => RichEditor::make('body')],
]);

it('carries an input bag and omits it when the author set none', function (Closure $make): void {
    expect(inputProps($make()))->not->toHaveKey('extraInputAttributes')
        ->and(inputProps($make()->extraInputAttributes(['data-testid' => 'control']))['extraInputAttributes'])->toBe(['data-testid' => 'control']);
})->with('input bag fields');

it('keeps the input bag apart from the wrapper bag', function (Closure $make): void {
    $props = inputProps($make()->extraInputAttributes(['data-a' => 'control'])->extraFieldWrapperAttributes(['data-b' => 'wrapper']));

    expect($props['extraInputAttributes'])->toBe(['data-a' => 'control'])
        ->and($props['extraFieldWrapperAttributes'])->toBe(['data-b' => 'wrapper']);
})->with('input bag fields');

it('replaces by default, merges on request, and resolves a closure once', function (): void {
    $props = inputProps(
        TextInput::make('title')
            ->extraInputAttributes(['data-a' => '1'])
            ->extraInputAttributes(['data-b' => '2'])
            ->extraInputAttributes(fn (): array => ['data-c' => '3'], merge: true),
    );

    expect($props['extraInputAttributes'])->toBe(['data-b' => '2', 'data-c' => '3']);
});

it('passes hostile attributes through raw, the control identity ones included', function (Closure $make): void {
    $hostile = [
        'onfocus' => 'alert(1)',
        'oninput' => 'alert(2)',
        'style' => 'position:fixed;inset:0',
        'form' => 'other-form',
        'formaction' => 'https://evil.test/',
        'name' => 'admin',
        'type' => 'hidden',
        'value' => 'forged',
        'id' => 'stolen',
        'aria-describedby' => 'nowhere',
        'disabled' => 'false',
        'autofocus' => '',
    ];

    expect(inputProps($make()->extraInputAttributes($hostile))['extraInputAttributes'])->toBe($hostile);
})->with('input bag fields');

it('runs the belt on the rich editor bag too', function (string $name): void {
    expect(fn () => RichEditor::make('body')->extraInputAttributes([$name => 'x']))->toThrow(InvalidArgumentException::class);
})->with(['a b', 'a>b', 'innerHTML', 'onVnodeMounted', '__proto__', 'ref']);

it('refuses a list where a map was meant', function (): void {
    expect(fn () => TextInput::make('title')->extraInputAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('refuses the bag on a calendar picker, which draws a trigger button and no input', function (Closure $make): void {
    expect(fn () => $make()->native(false)->extraInputAttributes(['data-a' => '1'])->toNode())
        ->toThrow(InvalidArgumentException::class, 'extraTriggerAttributes');

    // POSITIVE CONTROL: the same picker native, with the bag, builds.
    expect($make()->extraInputAttributes(['data-a' => '1'])->toNode()['type'])->toBeString();
})->with([
    'date' => [fn () => DatePicker::make('due')],
    'date and time' => [fn () => DateTimePicker::make('start')],
]);

it('refuses the bag on a segmented time picker, which draws unit fields and no single input', function (): void {
    expect(fn () => TimePicker::make('at')->native(false)->extraInputAttributes(['data-a' => '1'])->toNode())
        ->toThrow(InvalidArgumentException::class, 'native');
});

it('is absent from the field types v5 gives no input bag', function (): void {
    foreach ([Toggle::class, Slider::class, Hidden::class] as $class) {
        expect(method_exists($class, 'extraInputAttributes'))->toBeFalse($class);
    }

    expect(method_exists(TextInput::class, 'extraInputAttributes'))->toBeTrue();
});
