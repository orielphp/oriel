<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

// disableOptionWhen() on the four option fields, one concern: a disabled option is drawn flagged
// and leaves the derived `in` whitelist, so the server refuses what the control greyed out.

function dowPlans(): array
{
    return ['free' => 'Free', 'pro' => 'Pro', 'enterprise' => 'Enterprise'];
}

/** @param  array<string, mixed>  $data */
function dowPasses(Field $field, array $data): bool
{
    $name = (string) $field->toNode()['props']['name'];

    return Validator::make($data, [
        $name => $field->getValidationRules(),
        $name.'.*' => $field->getNestedRecursiveValidationRules(),
    ])->passes();
}

dataset('single option fields', [
    'select' => fn (): Field => Select::make('plan')->options(dowPlans()),
    'radio' => fn (): Field => Radio::make('plan')->options(dowPlans()),
    'toggle buttons' => fn (): Field => ToggleButtons::make('plan')->options(dowPlans()),
]);

dataset('multiple option fields', [
    'select' => fn (): Field => Select::make('plan')->options(dowPlans())->multiple(),
    'checkbox list' => fn (): Field => CheckboxList::make('plan')->options(dowPlans()),
    'toggle buttons' => fn (): Field => ToggleButtons::make('plan')->options(dowPlans())->multiple(),
]);

it('flags a disabled option on the wire and leaves the others bare', function (Field $field): void {
    $options = $field->disableOptionWhen(fn (string $value): bool => $value === 'enterprise')->toNode()['props']['options'];

    expect($options)->toBe([
        ['value' => 'free', 'label' => 'Free'],
        ['value' => 'pro', 'label' => 'Pro'],
        ['value' => 'enterprise', 'label' => 'Enterprise', 'disabled' => true],
    ]);
})->with([
    'select' => fn (): Field => Select::make('plan')->options(dowPlans()),
    'radio' => fn (): Field => Radio::make('plan')->options(dowPlans()),
    'checkbox list' => fn (): Field => CheckboxList::make('plan')->options(dowPlans()),
    'toggle buttons' => fn (): Field => ToggleButtons::make('plan')->options(dowPlans()),
]);

it('refuses a disabled value and accepts an enabled one', function (Field $field): void {
    $field->disableOptionWhen(fn (string $label): bool => $label === 'Enterprise');

    expect(dowPasses($field, ['plan' => 'enterprise']))->toBeFalse()
        ->and(dowPasses($field, ['plan' => 'pro']))->toBeTrue();
})->with('single option fields');

it('refuses a disabled value among several and accepts the enabled ones', function (Field $field): void {
    $field->disableOptionWhen(fn (string $value): bool => $value === 'enterprise');

    expect(dowPasses($field, ['plan' => ['pro', 'enterprise']]))->toBeFalse()
        ->and(dowPasses($field, ['plan' => ['free', 'pro']]))->toBeTrue();
})->with('multiple option fields');

it('accepts every option without a condition, and with one that disables nothing', function (Field $field): void {
    expect(dowPasses($field, ['plan' => 'enterprise']))->toBeTrue()
        ->and(dowPasses($field->disableOptionWhen(false), ['plan' => 'enterprise']))->toBeTrue()
        ->and($field->toNode()['props']['options'][2])->toBe(['value' => 'enterprise', 'label' => 'Enterprise']);
})->with('single option fields');

it('merges conditions with merge and replaces them without it, as v5 does', function (): void {
    $merged = Radio::make('plan')->options(dowPlans())
        ->disableOptionWhen(fn (string $value): bool => $value === 'free')
        ->disableOptionWhen(fn (string $value): bool => $value === 'pro', merge: true);
    $replaced = Radio::make('plan')->options(dowPlans())
        ->disableOptionWhen(fn (string $value): bool => $value === 'free')
        ->disableOptionWhen(fn (string $value): bool => $value === 'pro');

    expect(array_column(array_filter($merged->toNode()['props']['options'], fn (array $o): bool => isset($o['disabled'])), 'value'))->toBe(['free', 'pro'])
        ->and(array_column(array_filter($replaced->toNode()['props']['options'], fn (array $o): bool => isset($o['disabled'])), 'value'))->toBe(['pro']);
});

it('refuses a disabled boolean value, which the boolean rule alone would accept', function (): void {
    $radio = Radio::make('active')->boolean()->disableOptionWhen(fn (int $value): bool => $value === 0);

    expect(dowPasses($radio, ['active' => 0]))->toBeFalse()
        ->and(dowPasses($radio, ['active' => false]))->toBeFalse()
        ->and(dowPasses($radio, ['active' => 1]))->toBeTrue()
        ->and(dowPasses(Radio::make('active')->boolean(), ['active' => 0]))->toBeTrue();
});

it('refuses disableOptionWhen() over an open option set, at render and at validation', function (): void {
    $select = fn (): Select => Select::make('owner_id')->optionsUrl('/owners')->disableOptionWhen(fn (): bool => true);
    $message = "Select::make('owner_id') declares disableOptionWhen() over options the server does not list (a relationship, an options endpoint or a search closure), so a disabled option would be greyed out and still accepted. Use options(), or refuse the value in your form request.";

    expect(fn () => $select()->toNode())->toThrow(LogicException::class, $message)
        ->and(fn () => $select()->getValidationRules())->toThrow(LogicException::class, $message)
        // Positive control: the same endpoint select without the condition draws.
        ->and(Select::make('owner_id')->optionsUrl('/owners')->toNode()['props']['optionsUrl'])->toBe('/owners');
});
