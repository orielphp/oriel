<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * ADR-0046: the createOptionForm() surface on Select. The form's fields ride
 * the node's own children, exactly as ADR-0018 D2 put a modal form's fields on
 * the action node, and the chrome rides one `createOption` object beside them.
 */
it('serializes the create form as the select node children and the chrome as one object', function () {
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
        ->and($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['type'])->toBe('text-input')
        ->and($node['children'][0]['props']['name'])->toBe('name');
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
 * The legality matrix (ADR-0046 S1). Every combination the wire admits is
 * asserted legal here; SelectFilter is absent from the matrix because the
 * methods do not exist on it, which is v5's own answer at v5.7.4.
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
