<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\Phone;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Enums\Size;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

/**
 * The second pass of the closure sweep over the field setters that took a scalar only. Each closure
 * serializes exactly as its literal does, the literal is shown to change the output (so the pairing
 * is not two defaults agreeing), and a check a literal meets at the call meets a closure when it
 * resolves.
 */

/**
 * @param  Closure(mixed): Component  $build  the field with the setter given the value
 */
function sweepPair(Closure $build, mixed $literal, Closure $default): void
{
    expect($build(fn (): mixed => $literal)->toNode())->toBe($build($literal)->toNode())
        ->and($build($literal)->toNode())->not->toBe($default()->toNode());
}

it('resolves a phone field\'s default country and country list', function (): void {
    sweepPair(fn (mixed $code): Component => Phone::make('phone')->defaultCountry($code), 'NZ', fn (): Component => Phone::make('phone'));
    sweepPair(fn (mixed $codes): Component => Phone::make('phone')->countries($codes), ['NZ', 'AU'], fn (): Component => Phone::make('phone'));

    expect(fn () => Phone::make('phone')->defaultCountry(fn (): string => 'AQ')->toNode())
        ->toThrow(InvalidArgumentException::class, '"AQ" has no country calling code of its own, so it cannot be a phone country.')
        ->and(fn () => Phone::make('phone')->countries(fn (): array => [])->toNode())
        ->toThrow(InvalidArgumentException::class, 'A phone field needs at least one country to pick from.');
});

it('resolves a colour picker\'s format, for the wire and for the derived rule', function (): void {
    sweepPair(fn (mixed $format): Component => ColorPicker::make('tint')->format($format), 'rgba', fn (): Component => ColorPicker::make('tint'));

    $rules = fn (ColorPicker $field): array => Form::make('/x')->schema([$field])->getValidationRules(Request::create('/x', 'POST'))['tint'];

    expect($rules(ColorPicker::make('tint')->format(fn (): string => 'rgb')))->toBe($rules(ColorPicker::make('tint')->format('rgb')))
        ->and(fn () => ColorPicker::make('tint')->format(fn (): string => 'hsla')->toNode())
        ->toThrow(InvalidArgumentException::class, 'Color format must be one of hex, hsl, rgb, rgba, got "hsla".');
});

it('resolves a date time picker\'s storage format everywhere the format is read', function (): void {
    sweepPair(fn (mixed $format): Component => DateTimePicker::make('at')->format($format), 'Y-m-d\TH:i:s', fn (): Component => DateTimePicker::make('at'));

    $field = DateTimePicker::make('at')->format(fn (): string => 'Y-m-d\TH:i:s');
    $errors = fn (string $value): array => Validator::make(['at' => $value], Form::make('/x')->schema([DateTimePicker::make('at')->format(fn (): string => 'Y-m-d\TH:i:s')])->getValidationRules(Request::create('/x', 'POST', ['at' => $value])))->errors()->toArray();

    expect($field->storageFormat())->toBe('Y-m-d\TH:i:s')
        ->and($errors('2026-08-14T13:45:30'))->toBe([])
        ->and($errors('2026-08-14 13:45:30'))->toHaveKey('at')
        ->and(fn () => DateTimePicker::make('at')->format(fn (): string => 'd/m/Y')->toNode())
        ->toThrow(InvalidArgumentException::class, 'Storage format must be one of')
        ->and(fn () => DateTimePicker::make('at')->format(fn (): string => 'Y-m-d H:i')->toNode())
        ->toThrow(InvalidArgumentException::class, 'format("Y-m-d H:i") stores no seconds while the control still offers a seconds unit');
});

it('resolves the time tuners', function (string $setter, mixed $literal): void {
    sweepPair(fn (mixed $value): Component => TimePicker::make('at')->{$setter}($value), $literal, fn (): Component => TimePicker::make('at'));
})->with([
    'seconds' => ['seconds', false],
    'hoursStep' => ['hoursStep', 2],
    'minutesStep' => ['minutesStep', 15],
    'secondsStep' => ['secondsStep', 10],
]);

it('derives the storage format from a closure seconds()', function (): void {
    expect(TimePicker::make('at')->seconds(fn (): bool => false)->storageFormat())->toBe('H:i')
        ->and(TimePicker::make('at')->seconds(fn (): bool => true)->storageFormat())->toBe('H:i:s');
});

it('resolves a toggle buttons size, folding the default away', function (): void {
    $buttons = fn (): ToggleButtons => ToggleButtons::make('plan')->options(['a' => 'A']);

    sweepPair(fn (mixed $size): Component => $buttons()->size($size), Size::Large, $buttons);

    expect($buttons()->size(fn (): string => 'md')->toNode())->toBe($buttons()->toNode())
        ->and(fn () => $buttons()->size(fn (): string => 'huge')->toNode())
        ->toThrow(InvalidArgumentException::class, 'A toggle button size is one of');
});

it('resolves a file upload\'s visibility and image editor mode', function (): void {
    $upload = fn (): FileUpload => FileUpload::make('photo')->uploadUrl('/u')->image()->imageEditor();

    sweepPair(fn (mixed $visibility): Component => $upload()->visibility($visibility), 'private', $upload);
    sweepPair(fn (mixed $mode): Component => $upload()->imageEditorMode($mode), 2, $upload);

    expect(fn () => $upload()->visibility(fn (): string => 'hidden')->toNode())
        ->toThrow(InvalidArgumentException::class, 'visibility() accepts \'public\' or \'private\', not \'hidden\'.')
        ->and(fn () => $upload()->imageEditorMode(fn (): int => 0)->toNode())
        ->toThrow(InvalidArgumentException::class, 'The file upload editor mode must be either 1, 2 or 3. [0] given');
});

it('resolves the first day of the week', function (): void {
    sweepPair(fn (mixed $day): Component => DatePicker::make('on')->firstDayOfWeek($day), 7, fn (): Component => DatePicker::make('on'));

    expect(fn () => DatePicker::make('on')->firstDayOfWeek(fn (): int => 9)->toNode())
        ->toThrow(InvalidArgumentException::class, 'The first day of the week is 1 (Monday) through 7 (Sunday), with 0 also accepted as Sunday; got 9.');
});

it('resolves a builder\'s picker columns and width, the width still derived from a closure count', function (): void {
    $builder = fn (): Builder => Builder::make('content')->blocks([Block::make('note')->schema([TextInput::make('text')])]);

    sweepPair(fn (mixed $columns): Component => $builder()->blockPickerColumns($columns), ['sm' => 3], $builder);
    sweepPair(fn (mixed $width): Component => $builder()->blockPickerWidth($width), Width::Large, $builder);

    expect($builder()->blockPickerColumns(fn (): int => 3)->toNode()['props']['blockPickerWidth'])->toBe(Width::TwoExtraLarge->value)
        ->and(fn () => $builder()->blockPickerWidth(fn (): string => 'lg')->toNode())
        ->toThrow(InvalidArgumentException::class, 'Builder::make(\'content\')->blockPickerWidth() must resolve to a Width; it resolved to string.');
});

it('resolves a rule builder\'s bounds, at the parse as well as on the wire, and its picker layout', function (): void {
    $rules = fn (): RuleBuilder => RuleBuilder::make('rules')->constraints([TextConstraint::make('name')]);
    $rule = ['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'a']];

    sweepPair(fn (mixed $count): Component => $rules()->maxRules($count), 2, $rules);
    sweepPair(fn (mixed $depth): Component => $rules()->maxNestingDepth($depth), 1, $rules);
    sweepPair(fn (mixed $columns): Component => $rules()->constraintPickerColumns($columns), 3, $rules);
    sweepPair(fn (mixed $width): Component => $rules()->constraintPickerWidth($width), Width::Small, $rules);

    expect($rules()->maxRules(fn (): int => 2)->parseFilterState([$rule, $rule]))->not->toBeNull()
        ->and(fn () => $rules()->maxRules(fn (): int => 1)->parseFilterState([$rule, $rule]))->toThrow(InvalidRuleTree::class)
        ->and(fn () => $rules()->maxRules(fn (): int => 0)->toNode())
        ->toThrow(InvalidArgumentException::class, 'maxRules(0) allows no rules at all.');
});

it('resolves a select\'s option modal width', function (): void {
    $select = fn (): Select => Select::make('owner_id')->options(['1' => 'Ada'])->createOptionForm([TextInput::make('name')])->createOptionUrl('/owners');

    sweepPair(fn (mixed $width): Component => $select()->optionModalWidth($width), Width::Large, $select);
});

it('resolves disableAllToolbarButtons() on an editor', function (): void {
    sweepPair(fn (mixed $condition): Component => MarkdownEditor::make('body')->disableAllToolbarButtons($condition), true, fn (): Component => MarkdownEditor::make('body'));

    expect(MarkdownEditor::make('body')->disableAllToolbarButtons(fn (): bool => false)->toNode())->toBe(MarkdownEditor::make('body')->toNode());
});
