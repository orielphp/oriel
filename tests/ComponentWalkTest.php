<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;

// The one tree walk: where it ends is named once, as a boundary (another scope's own, skipped whole)
// or a leaf (visited, not entered). A field's own slots are form state, as in v5.

/** @return array{Section, array<string, Component>} a section holding a field with a slot, an action with a modal field, an inner form, and a relation container */
function cwTree(): array
{
    $parts = [
        'slotted' => TextInput::make('below')->belowErrorMessage([TextInput::make('inSlot')]),
        'action' => Action::make('Go')->key('go')->schema([TextInput::make('inModal')]),
        'form' => Form::make('/inner')->schema([TextInput::make('inForm')]),
        'container' => Section::make('C')->relationship('owner')->schema([TextInput::make('inContainer')]),
        'plain' => TextInput::make('plain'),
    ];

    return [Section::make('Root')->schema(array_values($parts)), $parts];
}

/** @return list<string> */
function cwNames(Section $root, int $stops): array
{
    $names = [];
    $root->walk(function (Component $component) use (&$names): void {
        $names[] = $component instanceof TextInput ? Str::afterLast($component->toNode()['props']['name'], '.') : class_basename($component);
    }, $stops);

    return $names;
}

it('enters everything with no stop named, a field\'s slots, an action\'s modal and a form included', function (): void {
    [$root] = cwTree();

    expect(cwNames($root, 0))->toContain('below', 'inSlot', 'inModal', 'inForm', 'inContainer', 'plain');
});

it('skips a boundary whole and enters nothing below it', function (): void {
    [$root] = cwTree();

    expect(cwNames($root, Component::STOP_AT_ACTION | Component::STOP_AT_FORM))
        ->toContain('below', 'inSlot', 'inContainer', 'plain')
        ->not->toContain('Action', 'inModal', 'Form', 'inForm');
});

it('enters a field through its form state slots, and a leaf not at all', function (): void {
    [$root] = cwTree();

    expect(cwNames($root, Component::STATE_SLOTS_ONLY))->toContain('below', 'inSlot', 'plain', 'inContainer');
    expect(cwNames($root, Component::STOP_AT_RELATION_CONTAINER))->toContain('Section', 'inSlot')->not->toContain('inContainer');
});

it('stops below a component whose visitor answers false', function (): void {
    [$root] = cwTree();
    $names = [];
    $root->walk(function (Component $component) use (&$names): bool {
        $names[] = $component instanceof TextInput ? Str::afterLast($component->toNode()['props']['name'], '.') : class_basename($component);

        return ! $component instanceof Action;
    });

    expect($names)->toContain('Action')->not->toContain('inModal');
});

it('keeps subtreeComponents() as this component and every descendant, in document order', function (): void {
    [$root] = cwTree();
    $classes = array_map(class_basename(...), $root->subtreeComponents());

    expect($classes[0])->toBe('Section')->and(count($classes))->toBeGreaterThan(8);
});
