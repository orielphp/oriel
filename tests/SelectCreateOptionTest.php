<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * The createOptionForm() surface on Select. Its fields ride the named `create-option` slot,
 * symmetric with the edit form beside it, and the chrome rides one `createOption` object.
 */
it('serializes the create form into the create-option slot and the chrome as one object', function () {
    $node = Select::make('team_id')
        ->label('Team')
        ->options(['1' => 'Platform'])
        ->createOptionForm([
            TextInput::make('name')->label('Name')->required(),
        ])
        ->createOptionUrl('/teams')
        ->toNode();

    expect($node['props']['createOption'])->toBe([
        'url' => '/teams',
        'label' => 'Create',
        'heading' => 'Create',
    ])
        ->and($node)->not->toHaveKey('children')
        ->and($node['slots']['create-option'])->toHaveCount(1)
        ->and($node['slots']['create-option'][0]['type'])->toBe('text-input')
        ->and($node['slots']['create-option'][0]['props']['name'])->toBe('name');
});

// The two Oriel-only chrome setters, one pair serving both modals. v5 has neither name.

describe('the option modal chrome (ADR-0061 V3)', function () {
    $withBoth = fn (): Select => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->default('1')
        ->createOptionForm([TextInput::make('name')])
        ->createOptionUrl('/teams')
        ->editOptionForm([TextInput::make('name')])
        ->editOptionUrl('/teams/{key}');

    it('serializes neither by default, so no frozen fixture moves', function () use ($withBoth) {
        $props = $withBoth()->toNode()['props'];

        expect($props['createOption'])->not->toHaveKeys(['submitLabel', 'width'])
            // The edit modal keeps its hardcoded default.
            ->and($props['editOption']['submitLabel'])->toBe('Save')
            ->and($props['editOption'])->not->toHaveKey('width');
    });

    it('applies ONE declared submit label to BOTH modals', function () use ($withBoth) {
        $props = $withBoth()->optionModalSubmitActionLabel('Add it')->toNode()['props'];

        expect($props['createOption']['submitLabel'])->toBe('Add it')
            ->and($props['editOption']['submitLabel'])->toBe('Add it')
            // The create modal's own label is untouched: it names the affordance,
            // not the submit button.
            ->and($props['createOption']['label'])->toBe('Create');
    });

    it('applies ONE declared width to BOTH modals, over the Action modal vocabulary', function () use ($withBoth) {
        $props = $withBoth()->optionModalWidth(Width::TwoExtraLarge)->toNode()['props'];

        expect($props['createOption']['width'])->toBe('2xl')
            ->and($props['editOption']['width'])->toBe('2xl');
    });

    it('resolves the submit label from a closure at serialization', function () use ($withBoth) {
        $props = $withBoth()->optionModalSubmitActionLabel(fn (): string => 'From a closure')->toNode()['props'];

        expect($props['createOption']['submitLabel'])->toBe('From a closure');
    });

    it('tunes a create-only select without needing an edit form beside it', function () {
        // The common case, and the reason the setter is shared rather than doubled:
        // a select with one form should not have to name the other.
        $props = Select::make('team_id')
            ->options(['1' => 'Platform'])
            ->createOptionForm([TextInput::make('name')])
            ->createOptionUrl('/teams')
            ->optionModalSubmitActionLabel('Add it')
            ->optionModalWidth(Width::Small)
            ->toNode()['props'];

        expect($props['createOption']['submitLabel'])->toBe('Add it')
            ->and($props['createOption']['width'])->toBe('sm')
            ->and($props)->not->toHaveKey('editOption');
    });
});

it('overrides only the modal heading, which is the one setter v5 has', function () {
    $node = Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->createOptionForm([TextInput::make('name')])
        ->createOptionUrl('/teams')
        ->createOptionModalHeading('New team')
        ->toNode();

    expect($node['props']['createOption']['heading'])->toBe('New team')
        ->and($node['props']['createOption']['label'])->toBe('Create');
});

it('resolves the url and the heading from closures at serialization', function () {
    $node = Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->createOptionForm([TextInput::make('name')])
        ->createOptionUrl(fn (): string => '/teams/from-closure')
        ->createOptionModalHeading(fn (): string => 'Closure heading')
        ->toNode();

    expect($node['props']['createOption']['url'])->toBe('/teams/from-closure')
        ->and($node['props']['createOption']['heading'])->toBe('Closure heading');
});

it('emits nothing at all when the field declares no create form', function () {
    $node = Select::make('team_id')->options(['1' => 'Platform'])->toNode();

    expect($node)->not->toHaveKey('children')
        ->and($node)->not->toHaveKey('slots')
        ->and($node['props'])->not->toHaveKey('createOption');
});

it('refuses a create form with no url to submit to', function () {
    expect(fn (): array => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->createOptionForm([TextInput::make('name')])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'createOptionUrl()');
});

it('refuses a create url with no form to submit', function () {
    expect(fn (): array => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->createOptionUrl('/teams')
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'createOptionForm()');
});

it('refuses a heading with no form to head', function () {
    expect(fn (): array => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->createOptionModalHeading('New team')
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'createOptionForm()');
});

it('refuses an empty create form, which would open a modal with nothing to fill', function () {
    expect(fn (): Select => Select::make('team_id')->createOptionForm([]))
        ->toThrow(InvalidArgumentException::class, 'at least one field');
});

/**
 * The legality matrix. Every combination the wire admits is asserted legal here; SelectFilter is
 * absent from the matrix because the methods do not exist on it, which is v5's own answer at
 * v5.7.4.
 */
it('is legal on every options source the field has', function (callable $configure) {
    $node = $configure(Select::make('team_id'))
        ->createOptionForm([TextInput::make('name')])
        ->createOptionUrl('/teams')
        ->toNode();

    expect($node['props']['createOption']['url'])->toBe('/teams');
})->with([
    'static options' => [fn (Select $select): Select => $select->options(['1' => 'Platform'])],
    'searchable static' => [fn (Select $select): Select => $select->options(['1' => 'Platform'])->searchable()],
    'async options' => [fn (Select $select): Select => $select->optionsUrl('/teams/options')->searchable()],
    'multiple' => [fn (Select $select): Select => $select->options(['1' => 'Platform'])->multiple()],
]);

it('has no create-option surface on the filter side, matching v5', function () {
    expect(method_exists(SelectFilter::class, 'createOptionForm'))->toBeFalse()
        ->and(method_exists(SelectFilter::class, 'createOptionUrl'))->toBeFalse();
});
