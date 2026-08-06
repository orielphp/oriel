<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/**
 * ADR-0053 D2: the editOptionForm() surface on Select, and the guards that keep an
 * incoherent edit modal from serializing at all.
 *
 * The two forms are symmetric on the wire (D2b, BREAKING): `create-option` and
 * `edit-option` slots, one chrome object each. The assertions below are written so
 * that a regression which put either form back into `children` fails here rather
 * than in the renderer.
 */
it('serializes the edit form into the edit-option slot and the chrome as one object', function () {
    $node = Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->editOptionForm([TextInput::make('name')->label('Name')])
        ->editOptionUrl('/teams/{key}')
        ->toNode();

    expect($node['props']['editOption'])->toBe([
        'url' => '/teams/{key}',
        'label' => 'Edit',
        'heading' => 'Edit',
        'submitLabel' => 'Save',
    ])
        ->and($node)->not->toHaveKey('children')
        ->and($node['slots']['edit-option'])->toHaveCount(1)
        ->and($node['slots']['edit-option'][0]['props']['name'])->toBe('name');
});

it('leaves the {key} placeholder on the wire for the client to substitute', function () {
    // A server-side substitution would be a different feature: the selected value
    // is client state, and the url is built once at serialization.
    $node = Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->default('1')
        ->editOptionForm([TextInput::make('name')])
        ->editOptionUrl('/teams/{key}/rename')
        ->toNode();

    expect($node['props']['editOption']['url'])->toBe('/teams/{key}/rename');
});

it('carries both forms and both chrome objects when a select can create and edit', function () {
    $node = Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->createOptionForm([TextInput::make('name')])
        ->createOptionUrl('/teams')
        ->editOptionForm([TextInput::make('name')])
        ->editOptionUrl('/teams/{key}')
        ->toNode();

    expect(array_keys($node['slots']))->toBe(['create-option', 'edit-option'])
        ->and($node['props'])->toHaveKeys(['createOption', 'editOption']);
});

it('sets both schemas from manageOptionForm, as v5 own sugar does', function () {
    $node = Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->manageOptionForm([TextInput::make('name')->label('Name')])
        ->createOptionUrl('/teams')
        ->editOptionUrl('/teams/{key}')
        ->toNode();

    expect($node['slots']['create-option'])->toBe($node['slots']['edit-option'])
        ->and($node['slots']['create-option'][0]['props']['label'])->toBe('Name');
});

it('overrides the edit heading and leaves the label and the submit word alone', function () {
    $node = Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->editOptionForm([TextInput::make('name')])
        ->editOptionUrl('/teams/{key}')
        ->editOptionModalHeading('Rename team')
        ->toNode();

    expect($node['props']['editOption']['heading'])->toBe('Rename team')
        ->and($node['props']['editOption']['label'])->toBe('Edit')
        ->and($node['props']['editOption']['submitLabel'])->toBe('Save');
});

it('resolves the url and the heading from closures at serialization', function () {
    $node = Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->editOptionForm([TextInput::make('name')])
        ->editOptionUrl(fn (): string => '/teams/{key}/from-closure')
        ->editOptionModalHeading(fn (): string => 'Closure heading')
        ->toNode();

    expect($node['props']['editOption']['url'])->toBe('/teams/{key}/from-closure')
        ->and($node['props']['editOption']['heading'])->toBe('Closure heading');
});

it('emits nothing at all when the field declares no edit form', function () {
    $node = Select::make('team_id')->options(['1' => 'Platform'])->toNode();

    expect($node)->not->toHaveKey('slots')
        ->and($node['props'])->not->toHaveKey('editOption');
});

it('refuses an edit form with no url to read from or submit to', function () {
    expect(fn (): array => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->editOptionForm([TextInput::make('name')])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'editOptionUrl()');
});

it('refuses edit chrome with no form, which describes a modal that can never open', function () {
    expect(fn (): array => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->editOptionUrl('/teams/{key}')
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'edit-option chrome without editOptionForm()');

    expect(fn (): array => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->editOptionModalHeading('Rename')
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'edit-option chrome without editOptionForm()');
});

it('refuses an empty edit form at the setter', function () {
    expect(fn (): Select => Select::make('team_id')->editOptionForm([]))
        ->toThrow(InvalidArgumentException::class, 'no fields');
});

it('refuses an edit url with no {key}, which would edit one record whatever is selected', function () {
    // The guard exists because the failure it prevents looks correct for the first
    // option an author tries and wrong for every other one.
    expect(fn (): array => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->editOptionForm([TextInput::make('name')])
        ->editOptionUrl('/teams/1')
        ->toNode())
        ->toThrow(InvalidArgumentException::class, '{key}');
});

it('refuses a url that resolves to something other than a non-empty string', function () {
    expect(fn (): array => Select::make('team_id')
        ->options(['1' => 'Platform'])
        ->editOptionForm([TextInput::make('name')])
        ->editOptionUrl(fn (): string => '')
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'non-empty string');
});

it('refuses editOptionForm beside multiple(), which v5 has no surface for either', function () {
    // D5: v5's getEditOptionAction() returns null under isMultiple() and its
    // label-refresh listener is gated off, so the CAPABILITY matches; what differs
    // is that v5 accepts the setter and silently renders nothing.
    expect(fn (): array => Select::make('team_ids')
        ->options(['1' => 'Platform'])
        ->multiple()
        ->editOptionForm([TextInput::make('name')])
        ->editOptionUrl('/teams/{key}')
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'multiple()');
});

it('still allows createOptionForm beside multiple(), which v5 does support', function () {
    // The positive control for the refusal above: the two halves differ in v5 and
    // they differ here, so the refusal is about the edit surface rather than about
    // option forms in general.
    $node = Select::make('team_ids')
        ->options(['1' => 'Platform'])
        ->multiple()
        ->createOptionForm([TextInput::make('name')])
        ->createOptionUrl('/teams')
        ->toNode();

    expect($node['props'])->toHaveKey('createOption');
});
