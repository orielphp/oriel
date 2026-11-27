<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Enums\Width;

// deleteAction(), cloneAction() and addAction() in selectAction()'s bounded shape: the closure
// receives the built control, and only its label and a confirmation reach the wire.

function icaRepeater(): Repeater
{
    return Repeater::make('members')->schema([TextInput::make('name')])->cloneable();
}

function icaBuilder(): Builder
{
    return Builder::make('content')->blocks([Block::make('heading')->schema([TextInput::make('text')])])->cloneable();
}

it('draws no confirmation and keeps the default chrome without a customiser', function (): void {
    $props = icaRepeater()->toNode()['props'];

    expect($props)->not->toHaveKeys(['deleteConfirmation', 'cloneConfirmation', 'addConfirmation'])
        ->and($props['translations']['remove'])->toBe('Remove item :position');
});

it('carries a delete confirmation with its modal chrome and color', function (): void {
    $props = icaRepeater()
        ->deleteAction(fn (Action $action): Action => $action->requiresConfirmation()->modalHeading('Remove this member?')->modalDescription('Their row is deleted on save.'))
        ->toNode()['props'];

    expect($props['deleteConfirmation'])->toBe([
        'heading' => 'Remove this member?',
        'description' => 'Their row is deleted on save.',
        'submitLabel' => 'Confirm',
        'cancelLabel' => 'Cancel',
        'icon' => 'triangle-alert',
        'color' => 'danger',
    ])->and($props)->not->toHaveKey('cloneConfirmation');
});

it('accepts a closure that mutates the action and returns nothing, as selectAction() does', function (): void {
    $props = icaRepeater()->cloneAction(function (Action $action): void {
        $action->requiresConfirmation();
    })->toNode()['props'];

    expect($props['cloneConfirmation']['heading'])->toBe('Duplicate item :position');
});

it('makes a remove or duplicate label the accessible name, keeping the position', function (): void {
    $props = icaRepeater()
        ->deleteAction(fn (Action $action): Action => $action->label('Remove member'))
        ->cloneAction(fn (Action $action): Action => $action->label('Copy member :position'))
        ->toNode()['props'];

    expect($props['translations']['remove'])->toBe('Remove member :position')
        ->and($props['translations']['clone'])->toBe('Copy member :position')
        ->and($props)->not->toHaveKey('deleteConfirmation');
});

it('makes an add label the add control\'s label, and lets the repeater\'s add confirm', function (): void {
    $props = icaRepeater()
        ->addAction(fn (Action $action): Action => $action->label('Add member')->requiresConfirmation())
        ->toNode()['props'];

    expect($props['addActionLabel'])->toBe('Add member')
        ->and($props['addConfirmation']['submitLabel'])->toBe('Confirm');
});

it('customises a builder\'s block controls the same way', function (): void {
    $props = icaBuilder()
        ->deleteAction(fn (Action $action): Action => $action->requiresConfirmation())
        ->addAction(fn (Action $action): Action => $action->label('Add section'))
        ->toNode()['props'];

    expect($props['deleteConfirmation']['heading'])->toBe('Remove block :position')
        ->and($props['addActionLabel'])->toBe('Add section');
});

it('refuses a confirmation on a builder\'s add, which opens the block picker', function (): void {
    expect(fn () => icaBuilder()->addAction(fn (Action $action): Action => $action->requiresConfirmation())->toNode())
        ->toThrow(LogicException::class, "addAction() on Builder::make('content') asks for a confirmation, and the add control opens the block picker, which has no confirmation step. Drop requiresConfirmation().");
});

it('refuses a setting the control does not draw', function (Closure $modify, string $setting): void {
    expect(fn () => icaRepeater()->deleteAction($modify)->toNode())
        ->toThrow(LogicException::class, "deleteAction() on Repeater::make('members') {$setting}, which the remove control does not draw. It draws a label and a confirmation; keep to those.");
})->with([
    'a url' => [fn (Action $action): Action => $action->url('/elsewhere'), 'sets url'],
    'an icon' => [fn (Action $action): Action => $action->icon('trash'), 'sets icon'],
    'a modal width' => [fn (Action $action): Action => $action->requiresConfirmation()->modalWidth(Width::Large), "sets the modal's width"],
    'a color without a confirmation' => [fn (Action $action): Action => $action->color('warning'), 'sets color'],
    'a hidden action' => [fn (Action $action): Action => $action->hidden(), 'hides the action (turn the control off with deletable(false), addable(false) or cloneable(false))'],
]);

it('leaves a customiser alone when its control is off', function (): void {
    $props = icaRepeater()->deletable(false)
        ->deleteAction(fn (Action $action): Action => $action->requiresConfirmation())
        ->toNode()['props'];

    expect($props)->not->toHaveKey('deleteConfirmation')
        ->and($props['deletable'])->toBeFalse();
});
