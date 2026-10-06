<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Text;

/*
 * v5's FusedGroup: several fields drawn as one bordered control under one label and one error. The
 * node is plain props over ordinary field children; the fusing, the error placement and the
 * accessible names of the frameless members are the renderer's, and the wire only carries what the
 * renderer cannot derive.
 */

function fusedNode(FusedGroup $group): array
{
    return $group->toNode();
}

it('serializes as a fused-group node over its member fields, with nothing the renderer can derive', function (): void {
    $node = fusedNode(FusedGroup::make([
        TextInput::make('city')->label('City')->placeholder('City'),
        Select::make('country')->label('Country')->options(['lk' => 'Sri Lanka']),
    ]));

    expect($node['type'])->toBe('fused-group')
        ->and($node)->not->toHaveKey('props')
        ->and(array_column($node['children'], 'type'))->toBe(['text-input', 'select']);
});

it('carries the label, a hidden label, the columns and a member\'s column span', function (): void {
    $node = fusedNode(FusedGroup::make([
        TextInput::make('city')->label('City')->columnSpan(2),
        TextInput::make('zip')->label('ZIP'),
    ])->label('Location')->columns(3));

    expect($node['props'])->toBe(['label' => 'Location', 'columns' => 3])
        ->and($node['children'][0]['props']['columnSpan'])->toBe(2);

    expect(fusedNode(FusedGroup::make()->label('Location')->hiddenLabel())['props'])->toBe(['label' => 'Location', 'hiddenLabel' => true]);
});

it('keeps one column, v5\'s default of one row per member, off the wire', function (): void {
    expect(fusedNode(FusedGroup::make()->columns(1)))->not->toHaveKey('props')
        ->and(fusedNode(FusedGroup::make()->columns(2))['props']['columns'])->toBe(2)
        ->and(fusedNode(FusedGroup::make()->columns(['default' => 1, 'md' => 2]))['props']['columns'])->toBe(['md' => 2]);
});

it('marks the group required when a member is, as v5\'s isRequired() reads its fields', function (): void {
    $required = fusedNode(FusedGroup::make([TextInput::make('city')->label('City')->required(), TextInput::make('zip')->label('ZIP')]));
    $optional = fusedNode(FusedGroup::make([TextInput::make('city')->label('City'), TextInput::make('zip')->label('ZIP')]));
    $closure = fusedNode(FusedGroup::make([TextInput::make('city')->label('City')->required(fn (): bool => true)]));

    expect($required['props']['required'])->toBeTrue()
        ->and($optional)->not->toHaveKey('props')
        ->and($closure['props']['required'])->toBeTrue();
});

it('draws the group\'s inline label and stops the cascade at the frameless members', function (): void {
    $node = fusedNode(FusedGroup::make([TextInput::make('city')->label('City')])->label('Location')->inlineLabel());

    expect($node['props']['inlineLabel'])->toBeTrue()
        ->and($node['children'][0]['props'] ?? [])->not->toHaveKey('inlineLabel');

    $inherited = Grid::make()->inlineLabel()->schema([FusedGroup::make([TextInput::make('city')->label('City')])->label('Location')])->toNode();

    expect($inherited['children'][0]['props']['inlineLabel'])->toBeTrue()
        ->and($inherited['children'][0]['children'][0]['props'] ?? [])->not->toHaveKey('inlineLabel');
});

it('offers the ten extra content positions a field offers, as v5\'s group does', function (): void {
    $slots = fusedNode(FusedGroup::make([TextInput::make('city')->label('City')])
        ->aboveLabel([Text::make('a')])
        ->belowLabel([Text::make('b')])
        ->beforeLabel([Text::make('c')])
        ->afterLabel([Text::make('d')])
        ->aboveContent([Text::make('e')])
        ->belowContent([Text::make('f')])
        ->beforeContent([Text::make('g')])
        ->afterContent([Text::make('h')])
        ->aboveErrorMessage([Text::make('i')])
        ->belowErrorMessage([Text::make('j')]))['slots'];

    expect(array_keys($slots))->toEqualCanonicalizing([
        'above-label', 'below-label', 'before-label', 'after-label', 'above-content',
        'below-content', 'before-content', 'after-content', 'above-error-message', 'below-error-message',
    ]);
});

it('carries a raw attribute bag for its wrapper, as a field does', function (): void {
    $props = fusedNode(FusedGroup::make()->extraFieldWrapperAttributes(['data-probe' => 'x']))['props'];

    expect((array) $props['extraFieldWrapperAttributes'])->toBe(['data-probe' => 'x']);
});

it('refuses the members v5 accepts but cannot be fused, naming the member', function (object $member, string $needle): void {
    expect(fn () => FusedGroup::make([$member]))->toThrow(InvalidArgumentException::class, $needle);
})->with([
    'a checkbox' => [fn () => Checkbox::make('agree'), 'checkbox'],
    'a textarea' => [fn () => Textarea::make('notes'), 'textarea'],
    'a repeater' => [fn () => Repeater::make('rows'), 'repeater'],
    'a layout component' => [fn () => Grid::make(), 'grid'],
    'a prime' => [fn () => Text::make('x'), 'text'],
]);

it('accepts the controls v5 names as fusing best, and the time and date pickers it folds into one', function (): void {
    $group = FusedGroup::make([
        TextInput::make('a')->label('a'),
        Select::make('b')->label('b'),
        DatePicker::make('c')->label('c'),
        DateTimePicker::make('d')->label('d'),
        TimePicker::make('e')->label('e'),
        ColorPicker::make('f')->label('f'),
    ]);

    expect(array_column(fusedNode($group)['children'], 'type'))->toHaveCount(6);
});

it('draws a helper text below the group as belowContent does, and a blank one draws nothing', function (): void {
    $member = fn (): TextInput => TextInput::make('city')->label('City');

    $drawn = fusedNode(FusedGroup::make([$member()])->helperText('Where you live'));
    $viaBelow = fusedNode(FusedGroup::make([$member()])->belowContent([Text::make('Where you live')]));

    expect($drawn['slots']['below-content'][0]['props']['content'])->toBe('Where you live')
        ->and($drawn['slots'])->toBe($viaBelow['slots']);

    $fromClosure = fusedNode(FusedGroup::make([$member()])->helperText(fn (): string => 'Closure text'));

    expect($fromClosure['slots']['below-content'][0]['props']['content'])->toBe('Closure text');

    foreach ([null, '', fn (): ?string => null, fn (): string => ''] as $blank) {
        expect(fusedNode(FusedGroup::make([$member()])->helperText($blank)))->not->toHaveKey('slots');
    }
});

it('lets the last of helperText and belowContent win, as v5 sets one below content schema', function (): void {
    $node = fusedNode(FusedGroup::make([TextInput::make('city')->label('City')])->helperText('first')->belowContent([Text::make('second')]));

    expect(array_column(array_column($node['slots']['below-content'], 'props'), 'content'))->toBe(['second']);
});

it('disables each member through a disabled group, as v5 cascades it', function (): void {
    $node = Form::make('/x')->schema([FusedGroup::make([TextInput::make('city')->label('City'), TextInput::make('zip')->label('ZIP')->disabled(false)])->disabled()])->toNode();

    expect(array_column(array_column($node['children'][0]['children'], 'props'), 'disabled'))->toBe([true, true]);
});

it('sits in a form with its members as ordinary fields, and a hidden member leaves the wire', function (): void {
    $form = Form::make('/x')->schema([FusedGroup::make([TextInput::make('city')->label('City')->required(), TextInput::make('zip')->label('ZIP')->hidden()])])->toNode();

    expect($form['children'][0]['type'])->toBe('fused-group')
        ->and(array_column($form['children'][0]['children'], 'type'))->toBe(['text-input'])
        ->and($form['children'][0]['children'][0]['props']['name'])->toBe('city');
});

it('drops the whole group and its members from the wire when hidden', function (): void {
    expect(Grid::make()->schema([FusedGroup::make([TextInput::make('city')->label('City')])->hidden()])->toNode())->not->toHaveKey('children')
        ->and(Grid::make()->schema([FusedGroup::make([TextInput::make('city')->label('City')])])->toNode())->toHaveKey('children');
});

it('refuses a member with no label, which the frameless draw needs as the member\'s accessible name', function (): void {
    expect(fn () => FusedGroup::make([TextInput::make('city')->placeholder('City')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'The text input "city" needs a label()')
        ->and(FusedGroup::make([TextInput::make('city')->label(fn (): string => 'City')])->toNode())->toHaveKey('children');
});

it('refuses a member whose label resolves to nothing, whether it is a closure or an empty string', function (mixed $label): void {
    expect(fn () => FusedGroup::make([TextInput::make('city')->label($label)])->toNode())
        ->toThrow(InvalidArgumentException::class, 'needs a label()');
})->with([
    'a closure returning null' => [fn (): mixed => static fn (): ?string => null],
    'an empty string' => [''],
]);
