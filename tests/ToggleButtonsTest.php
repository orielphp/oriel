<?php

declare(strict_types=1);

use Illuminate\Validation\Rules\In;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Enums\GridDirection;
use Oriel\Oriel\Schema\Enums\Size;

/**
 * The load-bearing assertion in this file is the one about what does not move: the colours,
 * icons and tooltips ride beside the options rather than inside them, which is why the shared
 * normaliser and every fixture that uses it stay where they are.
 */
function toggleOptions(): array
{
    return ['draft' => 'Draft', 'published' => 'Published'];
}

it('serializes the options through the shared normaliser and omits every default', function () {
    $node = ToggleButtons::make('status')->label('Status')->options(toggleOptions())->toNode();

    expect($node['type'])->toBe('toggle-buttons')
        ->and($node['props']['options'])->toBe([
            ['value' => 'draft', 'label' => 'Draft'],
            ['value' => 'published', 'label' => 'Published'],
        ])
        ->and($node['props'])->not->toHaveKey('multiple')
        ->and($node['props'])->not->toHaveKey('inline')
        ->and($node['props'])->not->toHaveKey('grouped')
        ->and($node['props'])->not->toHaveKey('hiddenButtonLabels')
        ->and($node['props'])->not->toHaveKey('columns')
        ->and($node['props'])->not->toHaveKey('colors')
        ->and($node['props'])->not->toHaveKey('icons')
        ->and($node['props'])->not->toHaveKey('tooltips');
});

// If the per-option chrome had to live inside the option entries, every builder sharing OptionList
// would move with it. This pins the shape so a later change cannot quietly migrate it inward.
it('keeps the per-option chrome BESIDE the options rather than inside them', function () {
    $props = ToggleButtons::make('status')
        ->options(toggleOptions())
        ->colors(['published' => 'success'])
        ->icons(['published' => 'circle-check'])
        ->tooltips(['draft' => 'Nobody can see it yet.'])
        ->toNode()['props'];

    expect($props['colors'])->toBe(['published' => 'success'])
        ->and($props['icons'])->toBe(['published' => 'circle-check'])
        ->and($props['tooltips'])->toBe(['draft' => 'Nobody can see it yet.']);

    foreach ($props['options'] as $option) {
        expect(array_keys($option))->toBe(['value', 'label']);
    }
});

it('emits the elected optional flags only when asked for', function () {
    $props = ToggleButtons::make('channels')
        ->options(toggleOptions())
        ->multiple()
        ->inline()
        ->grouped()
        ->hiddenButtonLabels()
        ->columns(3)
        ->toNode()['props'];

    expect($props['multiple'])->toBeTrue()
        ->and($props['inline'])->toBeTrue()
        ->and($props['grouped'])->toBeTrue()
        ->and($props['hiddenButtonLabels'])->toBeTrue()
        ->and($props['columns'])->toBe(3);
});

it('turns each flag back off without emitting a false', function () {
    $props = ToggleButtons::make('status')
        ->options(toggleOptions())
        ->multiple(false)
        ->inline(false)
        ->grouped(false)
        ->hiddenButtonLabels(false)
        ->columns(1)
        ->toNode()['props'];

    foreach (['multiple', 'inline', 'grouped', 'hiddenButtonLabels', 'columns'] as $key) {
        expect($props)->not->toHaveKey($key);
    }
});

it('resolves every flag from a closure too', function () {
    $props = ToggleButtons::make('status')
        ->options(fn (): array => toggleOptions())
        ->multiple(fn (): bool => true)
        ->grouped(fn (): bool => true)
        ->columns(fn (): int => 2)
        ->toNode()['props'];

    expect($props['multiple'])->toBeTrue()
        ->and($props['grouped'])->toBeTrue()
        ->and($props['columns'])->toBe(2)
        ->and($props['options'][0]['value'])->toBe('draft');
});

it('takes a scalar default on the single control and a list under multiple', function () {
    expect(ToggleButtons::make('status')->options(toggleOptions())->default('draft')->toNode()['props']['default'])
        ->toBe('draft')
        ->and(ToggleButtons::make('c')->options(toggleOptions())->multiple()->default(['draft'])->toNode()['props']['default'])
        ->toBe(['draft']);
});

it('omits an empty list default but keeps a scalar one', function () {
    expect(ToggleButtons::make('c')->options(toggleOptions())->multiple()->default([])->toNode()['props'])
        ->not->toHaveKey('default');
});

// boolean() is sugar over the same three setters in v5, so it is asserted as sugar: an author
// can override any of the three afterwards.
it('seeds boolean() with v5s own colours and icons, and lets an author override them', function () {
    $props = ToggleButtons::make('active')->boolean()->toNode()['props'];

    expect($props['options'])->toBe([
        ['value' => 1, 'label' => 'Yes'],
        ['value' => 0, 'label' => 'No'],
    ])
        ->and($props['colors'])->toBe([1 => 'success', 0 => 'danger'])
        ->and($props['icons'])->toBe([1 => 'check', 0 => 'circle-x']);

    expect(ToggleButtons::make('active')->boolean()->colors([1 => 'info', 0 => 'gray'])->toNode()['props']['colors'])
        ->toBe([1 => 'info', 0 => 'gray']);
});

it('takes custom words on boolean(), like Radio', function () {
    expect(ToggleButtons::make('active')->boolean('On', 'Off')->toNode()['props']['options'])
        ->toBe([
            ['value' => 1, 'label' => 'On'],
            ['value' => 0, 'label' => 'Off'],
        ]);
});

it('refuses boolean() with multiple(), because the two values are mutually exclusive', function () {
    expect(fn () => ToggleButtons::make('active')->boolean()->multiple()->toNode())
        ->toThrow(InvalidArgumentException::class, 'mutually exclusive');

    expect(fn () => ToggleButtons::make('active')->boolean()->colors([1 => 'primary', 0 => 'gray'])->multiple()->toNode())
        ->toThrow(InvalidArgumentException::class, 'mutually exclusive');
});

// The positive control the guard above needs: an ordinary multi-select over
// ordinary options is legal and serializes, so the refusal is about boolean()
// rather than about multiple().
it('allows multiple() over ordinary options', function () {
    expect(ToggleButtons::make('channels')->options(toggleOptions())->multiple()->toNode()['props']['multiple'])
        ->toBeTrue();
});

// The derived `in` rule. The single control puts the whitelist on the field's own key; multiple()
// moves it to `{name}.*`, because the state is a list and the whitelist is about each chosen
// value.
it('derives the option whitelist per item under multiple and whole otherwise', function () {
    $single = ToggleButtons::make('status')->options(toggleOptions());
    $many = ToggleButtons::make('channels')->options(toggleOptions())->multiple();

    expect(collect($single->getValidationRules())->filter(fn ($r) => $r instanceof In))->toHaveCount(1)
        ->and($single->getNestedRecursiveValidationRules())->toBe([])
        ->and(collect($many->getValidationRules())->filter(fn ($r) => $r instanceof In))->toHaveCount(0)
        ->and(collect($many->getNestedRecursiveValidationRules())->filter(fn ($r) => $r instanceof In))->toHaveCount(1);
});

it('derives the whitelist per item when multiple() is a closure too', function () {
    $field = ToggleButtons::make('channels')->options(toggleOptions())->multiple(fn (): bool => true);

    expect(collect($field->getValidationRules())->filter(fn ($r) => $r instanceof In))->toHaveCount(0)
        ->and(collect($field->getNestedRecursiveValidationRules())->filter(fn ($r) => $r instanceof In))->toHaveCount(1)
        ->and(validator(['channels' => ['draft']], ['channels' => $field->getValidationRules(), 'channels.*' => $field->getNestedRecursiveValidationRules()])->passes())->toBeTrue();
});

it('drops the derived whitelist on boolean(), the way Radio does', function () {
    expect(collect(ToggleButtons::make('active')->boolean()->getValidationRules())->filter(fn ($r) => $r instanceof In))
        ->toHaveCount(0);
});

// v5's layout members. Each travels only off its default: Column flow, natural width, `md`.
it('carries gridDirection as row only, fullWidth when on, and a size off md', function () {
    $props = ToggleButtons::make('priority')->options(toggleOptions())->columns(2)
        ->gridDirection('row')->fullWidth()->size(Size::Large)->toNode()['props'];

    expect($props['gridDirection'])->toBe('row')
        ->and($props['fullWidth'])->toBeTrue()
        ->and($props['size'])->toBe('lg');

    $defaults = ToggleButtons::make('priority')->options(toggleOptions())->columns(2)
        ->gridDirection(GridDirection::Column)->fullWidth(false)->size('md')->toNode()['props'];

    expect($defaults)->not->toHaveKeys(['gridDirection', 'fullWidth', 'size'])
        ->and(ToggleButtons::make('p')->options(toggleOptions())->gridDirection(fn (): GridDirection => GridDirection::Row)->toNode()['props']['gridDirection'])->toBe('row')
        ->and(ToggleButtons::make('p')->options(toggleOptions())->fullWidth(fn (): bool => true)->toNode()['props']['fullWidth'])->toBeTrue()
        ->and(ToggleButtons::make('p')->options(toggleOptions())->size('xl')->toNode()['props']['size'])->toBe('xl');
});

it('refuses a grid direction or a size outside v5\'s vocabularies', function () {
    expect(fn () => ToggleButtons::make('p')->gridDirection('diagonal'))
        ->toThrow(InvalidArgumentException::class, 'A grid direction is "row" or "column", not "diagonal".')
        ->and(fn () => ToggleButtons::make('p')->size('huge'))
        ->toThrow(InvalidArgumentException::class, 'A toggle button size is one of xs, sm, md, lg, xl, not "huge".');
});
