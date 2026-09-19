<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\MarkdownEditor;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Entries\TextEntry;

// ADR-0060, the field tuner breadth: the seven `partial` rows the depth election
// clustered onto the ADR-0049 shared-concern seam.

// ---------------------------------------------------------------------------
// The shared placement (D2), enforced reflectively rather than by a hand-kept
// list, following tests/TextColumnEntryParityTest.php. A tuner added to one
// consumer and not the others fails here without anyone remembering to extend a
// fixture, which is the whole reason the concern exists.
// ---------------------------------------------------------------------------

/** Every class v5 gives the capability to, so the two sets are compared rather than asserted separately. */
$affixConsumers = [TextInput::class, TagsInput::class, Select::class, DatePicker::class, DateTimePicker::class, TimePicker::class, ColorPicker::class, TextEntry::class];

$lengthConsumers = [TextInput::class, Textarea::class, MarkdownEditor::class, RichEditor::class];

$toggleConsumers = [Toggle::class, ToggleColumn::class];

$inlineConsumers = [Checkbox::class, Toggle::class];

it('exposes the whole affix surface on every consumer v5 gives it to', function () use ($affixConsumers) {
    $shared = ['prefix', 'suffix', 'prefixIcon', 'suffixIcon', 'prefixIconColor', 'suffixIconColor'];

    foreach ($affixConsumers as $class) {
        foreach ($shared as $method) {
            expect(method_exists($class, $method))->toBeTrue("{$class} is missing {$method}()");
        }
    }
});

it('keeps the affix surface OFF the fields v5 does not affix', function () {
    // The positive control for the assertion above: a shared concern that had
    // simply been put on the base class would pass the reach test and fail this
    // one. v5 affixes neither a textarea nor a boolean control.
    foreach ([Textarea::class, Checkbox::class, Toggle::class, CheckboxList::class, KeyValue::class] as $class) {
        expect(method_exists($class, 'prefixIcon'))->toBeFalse("{$class} should carry no affixes");
    }
});

it('exposes the length surface on exactly v5\'s four length consumers', function () use ($lengthConsumers) {
    foreach ($lengthConsumers as $class) {
        expect(method_exists($class, 'maxLength'))->toBeTrue("{$class} is missing maxLength()")
            ->and(method_exists($class, 'minLength'))->toBeTrue("{$class} is missing minLength()");
    }

    // Not a rule-bearing field, so not a length consumer.
    expect(method_exists(Select::class, 'maxLength'))->toBeFalse();
});

it('shares the toggle appearance across the FIELD and the COLUMN, which is the placement the parity row missed', function () use ($toggleConsumers) {
    foreach ($toggleConsumers as $class) {
        foreach (['onIcon', 'offIcon', 'onColor', 'offColor'] as $method) {
            expect(method_exists($class, $method))->toBeTrue("{$class} is missing {$method}()");
        }
    }
});

it('shares inline() across both boolean fields and nothing else', function () use ($inlineConsumers) {
    foreach ($inlineConsumers as $class) {
        expect(method_exists($class, 'inline'))->toBeTrue("{$class} is missing inline()");
    }

    expect(method_exists(TextInput::class, 'inline'))->toBeFalse();
});

it('declares no getter v5 declares and never reads', function () {
    // v5's hasOnIcon()/hasOffIcon() have no consumer anywhere in its tree while
    // getOnIcon() has four. Not reproduced, and pinned so nobody adds them back
    // for symmetry.
    foreach ([Toggle::class, ToggleColumn::class] as $class) {
        expect(method_exists($class, 'hasOnIcon'))->toBeFalse()
            ->and(method_exists($class, 'hasOffIcon'))->toBeFalse();
    }
});

// ---------------------------------------------------------------------------
// Canonical minimisation: every tuner omits itself at v5's own default.
// ---------------------------------------------------------------------------

it('omits every tuner at its verified v5 default', function () {
    expect(TextInput::make('a')->toNode()['props'])->toBe(['name' => 'a'])
        ->and(Textarea::make('a')->autosize(false)->toNode()['props'])->toBe(['name' => 'a'])
        ->and(Checkbox::make('a')->inline()->toNode()['props'])->toBe(['name' => 'a'])
        // v5 resolves getOnColor() ?? 'primary' and getOffColor() ?? 'gray'.
        ->and(Toggle::make('a')->onColor('primary')->offColor('gray')->toNode()['props'])->toBe(['name' => 'a'])
        ->and(CheckboxList::make('a')->options(['x' => 'X'])->searchable(false)->bulkToggleable(false)->toNode()['props'])
        ->toHaveKeys(['name', 'options'])
        ->and(KeyValue::make('a')->editableKeys()->editableValues()->addable()->deletable()->toNode()['props'])
        ->not->toHaveKeys(['editableKeys', 'editableValues', 'addable', 'deletable']);
});

it('drops an affix icon colour that has no icon to colour', function () {
    expect(TextInput::make('a')->prefixIconColor('danger')->toNode()['props'])->toBe(['name' => 'a'])
        ->and(TextInput::make('a')->prefixIcon('hash')->prefixIconColor('danger')->toNode()['props'])
        ->toBe(['name' => 'a', 'prefixIcon' => 'hash', 'prefixIconColor' => 'danger']);
});

it('drops the add-row label when there is no add row button', function () {
    expect(KeyValue::make('a')->addable(false)->toNode()['props'])->not->toHaveKey('addActionLabel')
        ->and(KeyValue::make('a')->toNode()['props'])->toHaveKey('addActionLabel');
});

it('drops the remove aria when rows cannot be removed', function () {
    expect(KeyValue::make('a')->deletable(false)->toNode()['props']['translations'])->not->toHaveKey('remove')
        ->and(KeyValue::make('a')->toNode()['props']['translations'])->toHaveKey('remove');
});

// ---------------------------------------------------------------------------
// Construction guards.
// ---------------------------------------------------------------------------

it('refuses a search box or a select-all over a list with no options', function () {
    expect(fn () => CheckboxList::make('interests')->searchable()->toNode())
        ->toThrow(InvalidArgumentException::class, 'no options() to search')
        ->and(fn () => CheckboxList::make('interests')->bulkToggleable()->toNode())
        ->toThrow(InvalidArgumentException::class, 'no options() to toggle');
});

it('refuses a length bound nobody can satisfy', function () {
    expect(fn () => TextInput::make('a')->maxLength(0))
        ->toThrow(InvalidArgumentException::class, 'positive character count')
        ->and(fn () => TextInput::make('a')->minLength(-3))
        ->toThrow(InvalidArgumentException::class, 'positive character count');
});

it('refuses an input type or inputmode the renderer has never drawn', function () {
    expect(fn () => TextInput::make('a')->inputType('color'))
        ->toThrow(InvalidArgumentException::class, 'Unknown input type "color"')
        ->and(fn () => TextInput::make('a')->inputMode('shouty'))
        ->toThrow(InvalidArgumentException::class, 'Unknown inputmode "shouty"')
        ->and(fn () => TextInput::make('a')->step('soon'))
        ->toThrow(InvalidArgumentException::class, 'a number or "any"');
});

// ---------------------------------------------------------------------------
// D3: no tuner may make a form reactive. A closure here resolves at
// serialization (ADR-0017), and none of them is handed form state, so adding a
// prefix icon can never start a static form advertising a reactive endpoint.
// ---------------------------------------------------------------------------

it('never marks a form reactive through a tuner closure', function () {
    $form = Form::make('/save')->schema([
        TextInput::make('budget')->prefix(fn (): string => '$')->maxLength(fn (): int => 20),
        Toggle::make('live')->onIcon(fn (): string => 'check')->onColor(fn (): string => 'success'),
        Textarea::make('notes')->autosize(fn (): bool => true),
        CheckboxList::make('tags')->options(['a' => 'A'])->searchable(fn (): bool => true),
        KeyValue::make('limits')->editableKeys(fn (): bool => false),
    ]);

    // needsReactiveEvaluation() is the FORM-level entry point; needsReactivity()
    // on the form asks only about the form's own props and would pass here
    // vacuously, which is how the first cut of this test went green while
    // asserting nothing.
    expect($form->needsReactiveEvaluation())->toBeFalse();

    // The positive control: the marker still fires for something that really is
    // reactive, so the assertion above is not passing on a broken detector.
    expect(Form::make('/save')->schema([
        TextInput::make('a')->live(),
        TextInput::make('b')->disabled(fn (callable $get): bool => (bool) $get('a')),
    ])->needsReactiveEvaluation())->toBeTrue();
});

it('resolves every tuner closure at serialization', function () {
    $node = TextInput::make('budget')
        ->prefix(fn (): string => '$')
        ->prefixIcon(fn (): string => 'hash')
        ->maxLength(fn (): int => 20)
        ->toNode();

    expect($node['props'])->toBe(['name' => 'budget', 'maxLength' => 20, 'prefix' => '$', 'prefixIcon' => 'hash']);
});

// ---------------------------------------------------------------------------
// The shared toggle concern really is one implementation, not two copies.
// ---------------------------------------------------------------------------

it('serializes the same toggle appearance vocabulary on the field and the column', function () {
    $field = Toggle::make('done')->onIcon('check')->offIcon('circle-x')->onColor('success')->offColor('danger')->toNode()['props'];
    $column = ToggleColumn::make('done')->onIcon('check')->offIcon('circle-x')->onColor('success')->offColor('danger')->toArray();

    $appearance = ['onIcon' => 'check', 'offIcon' => 'circle-x', 'onColor' => 'success', 'offColor' => 'danger'];

    expect(array_intersect_key($field, $appearance))->toBe($appearance)
        ->and(array_intersect_key($column, $appearance))->toBe($appearance);
});

/**
 * The input-sugar four (ninth election verdict 3, 2026-09-08). Each is one
 * inputType() call plus the rule v5 pairs with it, riding ADR-0073's
 * composition so the FormRequest keeps sole enforcement authority. numeric() is
 * excluded BY NAME: v5's installs a NumberStateCast that changes the submitted
 * value's PHP type and Oriel has no field-level state-cast mechanism.
 */
describe('the input-sugar four', function () {
    it('writes v5\'s type attribute and v5\'s paired rule for each', function () {
        // Asserted as a pair per sugar, because the type half alone already
        // shipped through inputType(): a test that checked only the attribute
        // would pass with the rule never registered, which is the whole of
        // what these four add.
        $email = TextInput::make('a')->email();
        $url = TextInput::make('a')->url();
        $tel = TextInput::make('a')->tel();
        $password = TextInput::make('a')->password();

        expect($email->toNode()['props']['inputType'])->toBe('email')
            ->and($email->getValidationRules())->toBe(['nullable', 'email'])
            ->and($url->toNode()['props']['inputType'])->toBe('url')
            ->and($url->getValidationRules())->toBe(['nullable', 'url'])
            ->and($tel->toNode()['props']['inputType'])->toBe('tel')
            // v5 registers a REGEX rather than a named rule, because Laravel
            // has no `tel`. The pattern is v5's own, byte for byte.
            ->and($tel->getValidationRules())->toBe(['nullable', 'regex:/^[+]*[(]{0,1}[0-9]{1,4}[)]{0,1}[-\s\.\/0-9]*$/'])
            ->and($password->toNode()['props']['inputType'])->toBe('password')
            // password() registers NO rule in v5 either, so it registers none
            // here. This is the positive control's negative twin: it proves the
            // three above are contributing a rule rather than the harness
            // adding one for every sugar.
            ->and($password->getValidationRules())->toBe(['nullable']);
    });

    it('composes with an author\'s own rules rather than replacing them', function () {
        $field = TextInput::make('a')->required()->email()->maxLength(120)->rules(['not_in:root@example.com']);

        expect($field->getValidationRules())
            ->toBe(['required', 'max:120', 'email', 'not_in:root@example.com']);
    });

    it('leaves the field untouched when a sugar is declined', function () {
        // The Section::collapsed(false) idiom: a declined option writes
        // nothing, so it cannot overwrite an explicit inputType().
        $field = TextInput::make('a')->inputType('number')->email(false);

        expect($field->toNode()['props']['inputType'])->toBe('number')
            ->and($field->getValidationRules())->toBe(['nullable']);
    });

    it('keeps the type and its rule in step under a Closure condition', function () {
        $on = TextInput::make('a')->email(fn (): bool => true);
        $off = TextInput::make('a')->email(fn (): bool => false);

        expect($on->toNode()['props']['inputType'])->toBe('email')
            ->and($on->getValidationRules())->toBe(['nullable', 'email'])
            // Resolving false drops BOTH halves: the type falls back to the
            // wire default and is minimised away, and the rule is dropped with
            // it. Either half surviving alone would be the failure worth
            // catching, since it would validate a field that does not claim to
            // be an email or claim to be one it does not validate.
            ->and($off->toNode()['props'])->not->toHaveKey('inputType')
            ->and($off->getValidationRules())->toBe(['nullable']);
    });

    it('refuses numeric() by absence, and says so where an author would look', function () {
        // A suppression assertion with its positive control beside it: the same
        // reflection finds the four that DO exist, so "numeric is absent"
        // cannot pass on a broken lookup.
        $methods = get_class_methods(TextInput::class);

        expect($methods)->toContain('email')
            ->and($methods)->toContain('url')
            ->and($methods)->toContain('tel')
            ->and($methods)->toContain('password')
            ->and($methods)->not->toContain('numeric');
    });
});

// ---- ADR-0088: the calendar tuners ----

it('puts every calendar tuner on the wire, from both fields that carry the trait', function (string $class) {
    $props = $class::make('when')
        ->closeOnDateSelection()
        ->defaultFocusedDate('2026-03-04')
        ->disabledDates(['2026-03-05'])
        ->firstDayOfWeek(3)
        ->locale('de-DE')
        ->toNode()['props'];

    expect($props['closeOnDateSelection'])->toBeTrue()
        ->and($props['defaultFocusedDate'])->toBe('2026-03-04')
        ->and($props['disabledDates'])->toBe(['2026-03-05'])
        ->and($props['firstDayOfWeek'])->toBe(3)
        ->and($props['locale'])->toBe('de-DE');
})->with([DatePicker::class, DateTimePicker::class]);

it('leaves TimePicker without them, because v5 draws it no calendar to tune', function () {
    // v5's TimePicker overrides hasDate() to false (TimePicker.php, v5.8.2
    // 7f52d19) and the calendar grid is gated on it (DateTimePicker.php:245),
    // so scoring Oriel against those setters would score it against a v5
    // control that does nothing. Oriel's TimePicker does not use the trait.
    expect(method_exists(TimePicker::class, 'firstDayOfWeek'))->toBeFalse()
        ->and(method_exists(TimePicker::class, 'disabledDates'))->toBeFalse()
        // Positive control: its OWN tuners are there, so this is measuring the
        // trait boundary rather than a misspelled method name. It carries
        // HasTimeTuners and not HasDateTuners, which is why displayFormat()
        // would have been a WRONG control here — that one is on the date trait.
        ->and(method_exists(TimePicker::class, 'minutesStep'))->toBeTrue()
        ->and(method_exists(DatePicker::class, 'firstDayOfWeek'))->toBeTrue();
});

it('omits closeOnDateSelection at its false default, and keeps the rest absent when unset', function () {
    $props = DatePicker::make('when')->toNode()['props'];

    expect($props)->not->toHaveKey('closeOnDateSelection')
        ->and($props)->not->toHaveKey('defaultFocusedDate')
        ->and($props)->not->toHaveKey('disabledDates')
        ->and($props)->not->toHaveKey('firstDayOfWeek')
        ->and($props)->not->toHaveKey('locale');

    expect(DatePicker::make('when')->closeOnDateSelection(false)->toNode()['props'])
        ->not->toHaveKey('closeOnDateSelection');
});

it('spells v5\'s two week sugars as v5 spells them, and resets to the default', function () {
    expect(DatePicker::make('when')->weekStartsOnMonday()->toNode()['props']['firstDayOfWeek'])->toBe(1)
        ->and(DatePicker::make('when')->weekStartsOnSunday()->toNode()['props']['firstDayOfWeek'])->toBe(7)
        // null is the reset, and it stays ON the wire so the renderer can tell
        // "reset" from "never set" without a second flag.
        ->and(DatePicker::make('when')->weekStartsOnSunday()->resetFirstDayOfWeek()->toNode()['props']['firstDayOfWeek'])->toBeNull();
});

it('refuses a day outside the week rather than silently nulling it the way v5 does', function () {
    // v5 coerces an out-of-range day to null (DateTimePicker.php:378-387), so
    // firstDayOfWeek(9) there is a no-op the author never hears about.
    expect(fn () => DatePicker::make('when')->firstDayOfWeek(9))
        ->toThrow(InvalidArgumentException::class, '1 (Monday) through 7 (Sunday)');

    expect(fn () => DatePicker::make('when')->firstDayOfWeek(-1))
        ->toThrow(InvalidArgumentException::class);

    // 0 is accepted as Sunday, because v5's own client treats it that way.
    expect(DatePicker::make('when')->firstDayOfWeek(0)->toNode()['props']['firstDayOfWeek'])->toBe(0);
});

it('resolves a closure tuner, like every other authoring value', function () {
    $props = DatePicker::make('when')
        ->disabledDates(fn (): array => ['2026-03-05'])
        ->locale(fn (): string => 'fr-FR')
        ->toNode()['props'];

    expect($props['disabledDates'])->toBe(['2026-03-05'])
        ->and($props['locale'])->toBe('fr-FR');
});

// ---- ADR-0089: the TagsInput breadth ----

it('puts every new tags member on the wire', function () {
    $props = TagsInput::make('skills')
        ->splitKeys([',', ' '])
        ->tagPrefix('#')
        ->tagSuffix('!')
        ->color('success')
        ->reorderable()
        ->toNode()['props'];

    expect($props['splitKeys'])->toBe([',', ' '])
        ->and($props['tagPrefix'])->toBe('#')
        ->and($props['tagSuffix'])->toBe('!')
        ->and($props['color'])->toBe('success')
        ->and($props['reorderable'])->toBeTrue();
});

it('minimises the two members that have a default, and keeps the rest absent', function () {
    $props = TagsInput::make('skills')->toNode()['props'];

    expect($props)->not->toHaveKey('splitKeys')
        ->and($props)->not->toHaveKey('reorderable')
        ->and($props)->not->toHaveKey('tagPrefix')
        ->and($props)->not->toHaveKey('tagSuffix')
        ->and($props)->not->toHaveKey('color');

    expect(TagsInput::make('skills')->splitKeys([])->toNode()['props'])->not->toHaveKey('splitKeys')
        ->and(TagsInput::make('skills')->reorderable(false)->toNode()['props'])->not->toHaveKey('reorderable');
});

it('emits color whenever it is set, because no value of it means "what Oriel draws when absent"', function () {
    // Oriel's chips default to `secondary` and v5's to `primary`
    // (forms/src/Components/TagsInput.php:229, v5.8.2 7f52d19). Minimising
    // either name away would make that name inert for an author who writes it.
    expect(TagsInput::make('skills')->color('primary')->toNode()['props']['color'])->toBe('primary')
        ->and(TagsInput::make('skills')->color('secondary')->toNode()['props']['color'])->toBe('secondary');
});

it('resolves closure members like every other authoring value', function () {
    $props = TagsInput::make('skills')
        ->splitKeys(fn (): array => [';'])
        ->color(fn (): string => 'warning')
        ->reorderable(fn (): bool => true)
        ->toNode()['props'];

    expect($props['splitKeys'])->toBe([';'])
        ->and($props['color'])->toBe('warning')
        ->and($props['reorderable'])->toBeTrue();
});

it('still has no separator(), which is refused rather than unbuilt', function () {
    // It dehydrates the array into one delimited string and ADR-0005 gives
    // Oriel no save-time shaping step to do that in. Positive control: the
    // sibling that DID ship is found by the same check.
    expect(method_exists(TagsInput::class, 'separator'))->toBeFalse()
        ->and(method_exists(TagsInput::class, 'splitKeys'))->toBeTrue();
});
