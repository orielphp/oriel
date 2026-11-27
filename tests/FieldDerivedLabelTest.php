<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/*
 * v5's Field::getDefaultLabel() (ADR-0163 member 2): an unlabelled field is labelled by the last
 * segment of its name, kebab cased, spaced and capitalised, as columns and entries already are.
 */

it('derives a field label from the last segment of its name, as v5 does', function (string $name, string $label): void {
    expect(TextInput::make($name)->toNode()['props']['label'])->toBe($label);
})->with([
    'snake' => ['first_name', 'First name'],
    'camel' => ['firstName', 'First name'],
    'dotted' => ['address.postal_code', 'Postal code'],
    'a foreign key keeps its id' => ['customer_id', 'Customer id'],
    'an item field' => ['lines.*.unit_price', 'Unit price'],
]);

it('keeps a set label over the derived one (positive control)', function (): void {
    expect(Select::make('customer_id')->label('Customer')->toNode()['props']['label'])->toBe('Customer');
});

it('labels a collection field from its name too', function (): void {
    expect(Repeater::make('expenseLines')->schema([TextInput::make('quantity')])->toNode()['props']['label'])->toBe('Expense lines');
});

it('keeps the derived label as the accessible name of a hiddenLabel() field', function (): void {
    expect(TextInput::make('search_term')->hiddenLabel()->toNode()['props'])->toMatchArray(['label' => 'Search term', 'hiddenLabel' => true]);
});

it('translates a set or derived label under translateLabel(), as v5 does', function (): void {
    app('translator')->addLines(['*.Postal code' => 'Postleitzahl', '*.Street' => 'Strasse'], 'de');
    app()->setLocale('de');

    expect(TextInput::make('postal_code')->translateLabel()->toNode()['props']['label'])->toBe('Postleitzahl')
        ->and(TextInput::make('street_line')->label('Street')->translateLabel()->toNode()['props']['label'])->toBe('Strasse')
        ->and(TextInput::make('postal_code')->toNode()['props']['label'])->toBe('Postal code');
});

it('names the field in a validation message by its derived label, as v5 does', function (): void {
    expect(TextInput::make('lines.0.unit_price')->getValidationAttribute())->toBe('unit price');
});

it('gives a Hidden field no label, as it draws nothing', function (): void {
    expect(Hidden::make('token')->toNode()['props'])->not->toHaveKey('label');
});
