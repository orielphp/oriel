<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

// A bool option takes any closure answer and casts it (v5 reads these as (bool) evaluate()). What
// the reader receives is the node's props: a default value is omitted, so a cast answer equal to
// the wire default is absent and one that differs from it is the bool itself.

/** @return array<string, array{0: Closure(Closure): Component, 1: string, 2: bool}> */
function boolOptionWireCases(): array
{
    return [
        'Tabs::contained' => [fn (Closure $c) => Tabs::make()->contained($c), 'contained', true],
        'Tabs::vertical' => [fn (Closure $c) => Tabs::make()->vertical($c), 'vertical', false],
        'Tabs::scrollable' => [fn (Closure $c) => Tabs::make()->scrollable($c), 'scrollable', true],
        'Section::secondary' => [fn (Closure $c) => Section::make('s')->secondary($c), 'secondary', false],
        'Section::divided' => [fn (Closure $c) => Section::make('s')->divided($c), 'divided', false],
        'Section::collapsible' => [fn (Closure $c) => Section::make('s')->collapsible($c), 'collapsible', false],
        'Section::compact' => [fn (Closure $c) => Section::make('s')->compact($c), 'compact', false],
        'Wizard::skippable' => [fn (Closure $c) => Wizard::make([Step::make('One')])->skippable($c), 'skippable', false],
        'Flex::sticky' => [fn (Closure $c) => Flex::make([Text::make()])->sticky($c), 'sticky', false],
        'Text::copyable' => [fn (Closure $c) => Text::make()->copyable($c), 'copyable', false],
        'Form::live' => [fn (Closure $c) => Form::make('/x')->method('get')->live(condition: $c), 'live', false],
        'Action::disabled' => [fn (Closure $c) => Action::make('a')->disabled($c), 'disabled', false],
        'Action::close' => [fn (Closure $c) => Action::make('a')->close($c), 'close', false],
        'Action::openUrlInNewTab' => [fn (Closure $c) => Action::make('a')->openUrlInNewTab($c), 'urlInNewTab', false],
        'Field::disabled' => [fn (Closure $c) => TextInput::make('a')->disabled($c), 'disabled', false],
        'Field::required' => [fn (Closure $c) => TextInput::make('a')->required($c), 'required', false],
        'Field::autofocus' => [fn (Closure $c) => TextInput::make('a')->autofocus($c), 'autofocus', false],
        'Repeater::cloneable' => [fn (Closure $c) => Repeater::make('a')->schema([TextInput::make('b')])->cloneable($c), 'cloneable', false],
        'Field::live' => [fn (Closure $c) => TextInput::make('a')->live(condition: $c), 'live', false],
        'TextInput::revealable' => [fn (Closure $c) => TextInput::make('a')->password()->revealable($c), 'revealable', false],
        'Textarea::autosize' => [fn (Closure $c) => Textarea::make('a')->autosize($c), 'autosize', false],
        'Currency::allowNegative' => [fn (Closure $c) => Currency::make('a')->allowNegative($c), 'allowNegative', false],
        'Toggle::default' => [fn (Closure $c) => Toggle::make('a')->default($c), 'default', false],
        'Checkbox::inline' => [fn (Closure $c) => Checkbox::make('a')->inline($c), 'inline', true],
        'Radio::inline' => [fn (Closure $c) => Radio::make('a')->inline($c), 'inline', false],
        'Select::multiple' => [fn (Closure $c) => Select::make('a')->options(['x' => 'X'])->multiple($c), 'multiple', false],
        'Select::selectablePlaceholder' => [fn (Closure $c) => Select::make('a')->options(['x' => 'X'])->selectablePlaceholder($c), 'selectablePlaceholder', true],
        'Select::searchable' => [fn (Closure $c) => Select::make('a')->options(['x' => 'X'])->searchable($c), 'searchable', false],
        'DatePicker::native' => [fn (Closure $c) => DatePicker::make('a')->native($c), 'native', true],
        'ToggleButtons::grouped' => [fn (Closure $c) => ToggleButtons::make('a')->options(['x' => 'X'])->grouped($c), 'grouped', false],
        'CheckboxList::bulkToggleable' => [fn (Closure $c) => CheckboxList::make('a')->options(['x' => 'X'])->bulkToggleable($c), 'bulkToggleable', false],
        'TagsInput::reorderable' => [fn (Closure $c) => TagsInput::make('a')->reorderable($c), 'reorderable', false],
        'KeyValue::addable' => [fn (Closure $c) => KeyValue::make('a')->addable($c), 'addable', true],
        'FileUpload::image' => [fn (Closure $c) => FileUpload::make('a')->uploadUrl('/up')->image($c), 'image', false],
        'FileUpload::multiple' => [fn (Closure $c) => FileUpload::make('a')->uploadUrl('/up')->multiple($c), 'multiple', false],
        'FileUpload::previewable' => [fn (Closure $c) => FileUpload::make('a')->uploadUrl('/up')->previewable($c), 'previewable', true],
        'FileUpload::deletable' => [fn (Closure $c) => FileUpload::make('a')->uploadUrl('/up')->deletable($c), 'deletable', true],
        'DatePicker::closeOnDateSelection' => [fn (Closure $c) => DatePicker::make('a')->closeOnDateSelection($c), 'closeOnDateSelection', false],
        'TimePicker::seconds' => [fn (Closure $c) => TimePicker::make('a')->seconds($c), 'seconds', true],
        'Slider::vertical' => [fn (Closure $c) => Slider::make('a')->vertical($c), 'vertical', false],
        'Builder::blockIcons' => [fn (Closure $c) => Builder::make('a')->blocks([Block::make('p')->icon('star')->schema([TextInput::make('t')])])->blockIcons($c), 'blockIcons', false],
        'Builder::blockHeaders' => [fn (Closure $c) => Builder::make('a')->blocks([Block::make('p')->schema([TextInput::make('t')])])->blockHeaders($c), 'itemHeaders', true],
        'Repeater::itemHeaders' => [fn (Closure $c) => Repeater::make('a')->schema([TextInput::make('b')])->itemHeaders($c), 'itemHeaders', true],
        'Repeater::truncateItemLabel' => [fn (Closure $c) => Repeater::make('a')->schema([TextInput::make('b')])->truncateItemLabel($c), 'truncateLabel', true],
    ];
}

it('casts a bool option closure answer on the wire', function (Closure $make, string $prop, bool $default, mixed $answer, bool $cast): void {
    $props = $make(fn () => $answer)->toNode()['props'] ?? [];

    // Omitted at the wire default, so a repeater that draws its own headers still shows only a bool.
    expect(array_key_exists($prop, $props) ? $props[$prop] : $default)->toBe($cast);
})->with(function (): Generator {
    foreach (boolOptionWireCases() as $name => [$make, $prop, $default]) {
        foreach ([['a truthy string', 'yes', true], ['an int 1', 1, true], ['an int 0', 0, false], ['an empty string', '', false], ['a numeric string zero', '0', false]] as [$label, $answer, $cast]) {
            yield $name.' answering '.$label => [$make, $prop, $default, $answer, $cast];
        }
    }
});

it('leaves a bool option unset when its closure answers null', function (Closure $make, string $prop, bool $default): void {
    expect($make(fn () => null)->toNode()['props'] ?? [])->not->toHaveKey($prop);
})->with(function (): Generator {
    foreach (boolOptionWireCases() as $name => [$make, $prop, $default]) {
        yield $name => [$make, $prop, $default];
    }
});

it('casts a slider rtl answer and keeps null as unset, where false is real', function (): void {
    $rtl = static fn (mixed $answer): array => Slider::make('a')->rtl(fn () => $answer)->toNode()['props'];

    expect($rtl('yes')['rtl'])->toBeTrue()
        ->and($rtl(1)['rtl'])->toBeTrue()
        ->and($rtl(0)['rtl'])->toBeFalse()
        ->and($rtl(null))->not->toHaveKey('rtl');
});

it('wraps an actions row unless its fullWidth closure answers truthy', function (): void {
    $wrap = static fn (mixed $answer): array => Actions::make([Action::make('x')])->fullWidth(fn () => $answer)->toNode()['props'] ?? [];

    expect($wrap('yes'))->not->toHaveKey('wrap')
        ->and($wrap(0)['wrap'])->toBeTrue();
});
