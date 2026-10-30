<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

// `extraTriggerAttributes()`, v5's bag for the button that opens the calendar. A native picker
// draws no such button, so the bag would reach nothing and is refused there. A time-only picker has
// no popover at all, so it has no setter.

function triggerProps(DatePicker|DateTimePicker $field): array
{
    return json_decode((string) json_encode($field->toNode()['props']), true);
}

it('carries a trigger bag on a calendar picker and omits it when the author set none', function (DatePicker|DateTimePicker $plain, DatePicker|DateTimePicker $bagged): void {
    expect(triggerProps($plain))->not->toHaveKey('extraTriggerAttributes')
        ->and(triggerProps($bagged)['extraTriggerAttributes'])->toBe(['data-testid' => 'open-calendar']);
})->with([
    'date' => [fn () => DatePicker::make('due')->native(false), fn () => DatePicker::make('due')->native(false)->extraTriggerAttributes(['data-testid' => 'open-calendar'])],
    'date and time' => [fn () => DateTimePicker::make('due')->native(false), fn () => DateTimePicker::make('due')->native(false)->extraTriggerAttributes(['data-testid' => 'open-calendar'])],
]);

it('replaces by default, merges on request, and resolves a closure once', function (): void {
    $props = triggerProps(
        DatePicker::make('due')->native(false)
            ->extraTriggerAttributes(['data-a' => '1'])
            ->extraTriggerAttributes(['data-b' => '2'])
            ->extraTriggerAttributes(fn (): array => ['data-c' => '3'], merge: true),
    );

    expect($props['extraTriggerAttributes'])->toBe(['data-b' => '2', 'data-c' => '3']);
});

it('keeps the trigger bag apart from the field wrapper bag', function (): void {
    $props = triggerProps(
        DatePicker::make('due')->native(false)->extraTriggerAttributes(['data-a' => 'trigger'])->extraFieldWrapperAttributes(['data-b' => 'wrapper']),
    );

    expect($props['extraTriggerAttributes'])->toBe(['data-a' => 'trigger'])
        ->and($props['extraFieldWrapperAttributes'])->toBe(['data-b' => 'wrapper']);
});

it('passes hostile attributes through raw, which is the rule of the channel', function (): void {
    $hostile = ['onclick' => 'alert(1)', 'type' => 'submit', 'formaction' => 'https://evil.test/', 'aria-label' => '', 'style' => 'position:fixed;inset:0'];

    expect(triggerProps(DateTimePicker::make('due')->native(false)->extraTriggerAttributes($hostile))['extraTriggerAttributes'])->toBe($hostile);
});

it('refuses a list where a map was meant', function (): void {
    expect(fn () => DatePicker::make('due')->extraTriggerAttributes(['data-flag']))->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('refuses the bag on a native picker, which draws no trigger, and builds the same field without it', function (): void {
    expect(fn () => DatePicker::make('due')->extraTriggerAttributes(['data-a' => '1'])->toNode())
        ->toThrow(InvalidArgumentException::class, 'native')
        ->and(fn () => DateTimePicker::make('due')->native()->extraTriggerAttributes(['data-a' => '1'])->toNode())
        ->toThrow(InvalidArgumentException::class, 'native');

    // POSITIVE CONTROL: the same native fields without a bag build, and a calendar one with it does
    // too.
    expect(DatePicker::make('due')->toNode()['type'])->toBe('date-picker')
        ->and(DatePicker::make('due')->native(false)->extraTriggerAttributes(['data-a' => '1'])->toNode()['type'])->toBe('date-picker');
});

it('has no trigger setter on a time picker, which has no popover to hang one on', function (): void {
    expect(method_exists(TimePicker::class, 'extraTriggerAttributes'))->toBeFalse()
        ->and(method_exists(DatePicker::class, 'extraTriggerAttributes'))->toBeTrue();
});
