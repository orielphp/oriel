<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

it('builds a native date picker, omitting the native flag at its default', function () {
    expect(DatePicker::make('birthday')->label('Birthday')->toNode())->toBe([
        'type' => 'date-picker',
        'props' => ['name' => 'birthday', 'label' => 'Birthday'],
    ]);
});

it('emits native false only when the calendar is elected', function () {
    expect(DatePicker::make('birthday')->native(false)->toNode()['props'])
        ->toBe(['name' => 'birthday', 'label' => 'Birthday', 'native' => false])
        ->and(DatePicker::make('birthday')->native()->toNode()['props'])
        ->toBe(['name' => 'birthday', 'label' => 'Birthday']);
});

it('carries the date bounds and the calendar display format', function () {
    expect(DatePicker::make('birthday')->minDate('1900-01-01')->maxDate('2025-12-31')->displayFormat('d/m/Y')->toNode()['props'])
        ->toBe([
            'name' => 'birthday',
            'label' => 'Birthday',
            'minDate' => '1900-01-01',
            'maxDate' => '2025-12-31',
            'displayFormat' => 'd/m/Y',
        ]);
});

it('omits an empty date default and emits a set one', function () {
    expect(DatePicker::make('birthday')->default('')->toNode())
        ->toBe(['type' => 'date-picker', 'props' => ['name' => 'birthday', 'label' => 'Birthday']])
        ->and(DatePicker::make('birthday')->default('1990-05-01')->toNode()['props'])
        ->toBe(['name' => 'birthday', 'label' => 'Birthday', 'default' => '1990-05-01']);
});

it('opts the calendar caption into month and year dropdowns, omitted until chosen', function () {
    expect(DatePicker::make('birthday')->native(false)->toNode()['props'])
        ->not->toHaveKey('captionLayout')
        ->and(DatePicker::make('birthday')->native(false)->captionLayout()->toNode()['props'])
        ->toBe(['name' => 'birthday', 'label' => 'Birthday', 'native' => false, 'captionLayout' => 'month-and-year'])
        ->and(DatePicker::make('birthday')->captionLayout('year-only')->toNode()['props']['captionLayout'])
        ->toBe('year-only');
});

it('rejects an unknown caption layout', function () {
    DatePicker::make('birthday')->captionLayout('decade');
})->throws(InvalidArgumentException::class);

it('builds a radio from an associative options map through the shared normaliser', function () {
    expect(Radio::make('plan')->options(['free' => 'Free', 'pro' => 'Pro'])->toNode()['props'])
        ->toBe([
            'name' => 'plan',
            'label' => 'Plan',
            'options' => [
                ['value' => 'free', 'label' => 'Free'],
                ['value' => 'pro', 'label' => 'Pro'],
            ],
        ]);
});

it('carries radio descriptions and an inline flag, omitting inline when false', function () {
    expect(Radio::make('plan')->options(['free' => 'Free', 'pro' => 'Pro'])->descriptions(['pro' => 'For power users'])->inline()->toNode()['props'])
        ->toBe([
            'name' => 'plan',
            'label' => 'Plan',
            'options' => [
                ['value' => 'free', 'label' => 'Free'],
                ['value' => 'pro', 'label' => 'Pro'],
            ],
            'descriptions' => ['pro' => 'For power users'],
            'inline' => true,
        ])
        ->and(Radio::make('plan')->options(['a' => 'A'])->inline(false)->toNode()['props'])
        ->toBe(['name' => 'plan', 'label' => 'Plan', 'options' => [['value' => 'a', 'label' => 'A']]]);
});

it('emits the radio default scalar once set', function () {
    expect(Radio::make('plan')->options(['free' => 'Free'])->default('free')->toNode()['props']['default'])
        ->toBe('free');
});

it('builds the boolean radio sugar with localized labels and the integer 1/0 pair', function () {
    expect(Radio::make('agree')->boolean()->toNode()['props']['options'])
        ->toBe([
            ['value' => 1, 'label' => 'Yes'],
            ['value' => 0, 'label' => 'No'],
        ])
        ->and(Radio::make('agree')->boolean('Absolutely', 'Never')->toNode()['props']['options'])
        ->toBe([
            ['value' => 1, 'label' => 'Absolutely'],
            ['value' => 0, 'label' => 'Never'],
        ]);
});

it('builds a checkbox list with columns, omitting a single column', function () {
    expect(CheckboxList::make('interests')->options(['a' => 'A', 'b' => 'B'])->columns(2)->toNode()['props'])
        ->toBe([
            'name' => 'interests',
            'label' => 'Interests',
            'options' => [
                ['value' => 'a', 'label' => 'A'],
                ['value' => 'b', 'label' => 'B'],
            ],
            'columns' => 2,
        ])
        ->and(CheckboxList::make('interests')->options(['a' => 'A'])->columns(1)->toNode()['props'])
        ->toBe(['name' => 'interests', 'label' => 'Interests', 'options' => [['value' => 'a', 'label' => 'A']]]);
});

it('omits an empty checkbox-list default and emits a non-empty one as an array', function () {
    expect(CheckboxList::make('interests')->options(['a' => 'A'])->default([])->toNode()['props'])
        ->toBe(['name' => 'interests', 'label' => 'Interests', 'options' => [['value' => 'a', 'label' => 'A']]])
        ->and(CheckboxList::make('interests')->options(['a' => 'A'])->default(['a'])->toNode()['props']['default'])
        ->toBe(['a']);
});

it('builds a tags input with the remove aria in the translations bag', function () {
    expect(TagsInput::make('skills')->toNode())->toBe([
        'type' => 'tags-input',
        'props' => [
            'name' => 'skills',
            'label' => 'Skills',
            'translations' => ['remove' => 'Remove :label'],
        ],
    ]);
});

it('carries tag suggestions and the listbox chrome, omitting both when empty', function () {
    expect(TagsInput::make('skills')->suggestions(['PHP', 'Vue'])->toNode()['props'])
        ->toBe([
            'name' => 'skills',
            'label' => 'Skills',
            'suggestions' => ['PHP', 'Vue'],
            'translations' => [
                'remove' => 'Remove :label',
                'suggestions' => 'Suggestions',
                'no_suggestions' => 'No matching suggestions',
            ],
        ])
        ->and(TagsInput::make('skills')->suggestions([])->toNode()['props'])
        ->toBe(['name' => 'skills', 'label' => 'Skills', 'translations' => ['remove' => 'Remove :label']]);
});

it('emits showSuggestionsWhenEmpty false only when opted out, omitting it at the true default', function () {
    expect(TagsInput::make('skills')->suggestions(['PHP'])->showSuggestionsWhenEmpty(false)->toNode()['props']['showSuggestionsWhenEmpty'])
        ->toBeFalse()
        ->and(TagsInput::make('skills')->suggestions(['PHP'])->showSuggestionsWhenEmpty()->toNode()['props'])
        ->not->toHaveKey('showSuggestionsWhenEmpty')
        ->and(TagsInput::make('skills')->suggestions(['PHP'])->toNode()['props'])
        ->not->toHaveKey('showSuggestionsWhenEmpty');
});

it('omits an empty tags default and emits a non-empty one as an array', function () {
    expect(TagsInput::make('skills')->default(['PHP'])->toNode()['props']['default'])->toBe(['PHP'])
        ->and(TagsInput::make('skills')->default([])->toNode()['props'])
        ->toBe(['name' => 'skills', 'label' => 'Skills', 'translations' => ['remove' => 'Remove :label']]);
});

it('builds a key-value with translated labels and row arias always present', function () {
    expect(KeyValue::make('metadata')->toNode())->toBe([
        'type' => 'key-value',
        'props' => [
            'name' => 'metadata',
            'label' => 'Metadata',
            'keyLabel' => 'Key',
            'valueLabel' => 'Value',
            'addActionLabel' => 'Add row',
            'translations' => [
                'remove' => 'Remove row',
                'duplicate' => 'Keys must be unique.',
            ],
        ],
    ]);
});

it('overrides the key-value labels and adds the reorder aria only when reorderable', function () {
    expect(KeyValue::make('metadata')->keyLabel('Property')->valueLabel('Detail')->addActionLabel('Add property')->reorderable()->toNode()['props'])
        ->toBe([
            'name' => 'metadata',
            'label' => 'Metadata',
            'keyLabel' => 'Property',
            'valueLabel' => 'Detail',
            'addActionLabel' => 'Add property',
            'reorderable' => true,
            'translations' => [
                'remove' => 'Remove row',
                'duplicate' => 'Keys must be unique.',
                'reorder' => 'Reorder row',
            ],
        ]);
});

it('omits an empty key-value default and emits a non-empty map as an object', function () {
    $emptyDefault = KeyValue::make('metadata')->default([])->toNode()['props'];

    expect($emptyDefault)->not->toHaveKey('default')
        ->and(KeyValue::make('metadata')->default(['role' => 'admin'])->toNode()['props']['default'])
        ->toBe(['role' => 'admin']);
});
