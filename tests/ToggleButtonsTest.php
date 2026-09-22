<?php

declare(strict_types=1);

use Illuminate\Validation\Rules\In;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

/**
 * ADR-0091: the segmented choice field.
 *
 * The load-bearing assertion in this file is the one about what does NOT move:
 * the colours, icons and tooltips ride beside the options rather than inside
 * them, which is why the shared normaliser and every fixture that uses it stay
 * where they are.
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

// The whole reason this member is S. If the per-option chrome had to live
// inside the option entries, every builder sharing OptionList would move with
// it; it does not, and this pins the shape so a later change cannot quietly
// migrate it inward.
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

// boolean() is sugar over the same three setters in v5 (ToggleButtons.php:242-260),
// so it is asserted as sugar: an author can override any of the three afterwards.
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
});

// The positive control the guard above needs: an ordinary multi-select over
// ordinary options is legal and serializes, so the refusal is about boolean()
// rather than about multiple().
it('allows multiple() over ordinary options', function () {
    expect(ToggleButtons::make('channels')->options(toggleOptions())->multiple()->toNode()['props']['multiple'])
        ->toBeTrue();
});

// ADR-0073's derived `in` rule. The single control puts the whitelist on the
// field's own key; multiple() moves it to `{name}.*`, because the state is a
// list and the whitelist is about each chosen value.
it('derives the option whitelist per item under multiple and whole otherwise', function () {
    $single = ToggleButtons::make('status')->options(toggleOptions());
    $many = ToggleButtons::make('channels')->options(toggleOptions())->multiple();

    expect(collect($single->getValidationRules())->filter(fn ($r) => $r instanceof In))->toHaveCount(1)
        ->and($single->getNestedRecursiveValidationRules())->toBe([])
        ->and(collect($many->getValidationRules())->filter(fn ($r) => $r instanceof In))->toHaveCount(0)
        ->and(collect($many->getNestedRecursiveValidationRules())->filter(fn ($r) => $r instanceof In))->toHaveCount(1);
});

it('drops the derived whitelist on boolean(), the way Radio does', function () {
    expect(collect(ToggleButtons::make('active')->boolean()->getValidationRules())->filter(fn ($r) => $r instanceof In))
        ->toHaveCount(0);
});
