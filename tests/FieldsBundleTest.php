<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/*
 * ADR-0164, the fields bundle: each member as v5 5.x names and behaves it.
 */

describe('TextInput minValue() and maxValue()', function () {
    it('sends the bounds as the input attributes and derives v5\'s min and max rules, a closure resolved', function () {
        $field = TextInput::make('quantity')->integer()->minValue(1)->maxValue(fn (): int => 99);

        expect($field->toNode()['props'])->toMatchArray(['minValue' => 1, 'maxValue' => 99, 'step' => 1])
            ->and($field->getValidationRules())->toContain('min:1')
            ->and($field->getValidationRules())->toContain('max:99')
            ->and(Validator::make(['quantity' => 0], ['quantity' => $field->getValidationRules()])->fails())->toBeTrue()
            ->and(Validator::make(['quantity' => 100], ['quantity' => $field->getValidationRules()])->fails())->toBeTrue()
            ->and(Validator::make(['quantity' => 99], ['quantity' => $field->getValidationRules()])->fails())->toBeFalse();
    });

    it('derives nothing for a bound that resolves blank (positive control above)', function () {
        $field = TextInput::make('quantity')->numeric()->minValue(fn (): ?int => null);

        expect($field->toNode()['props'])->not->toHaveKey('minValue')
            ->and($field->getValidationRules())->toBe(['nullable', 'numeric']);
    });
});
