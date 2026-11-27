<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/** v5's CanOpenModal modalIcon() and modalIconColor(): an icon drawn in the modal's header (ADR-0160). */
it('sends the modal icon and its colour in the modal chrome, a closure resolved', function () {
    $modal = (array) Action::make('Archive')
        ->action('/archive')
        ->requiresConfirmation()
        ->modalIcon(fn (): string => 'archive')
        ->modalIconColor('warning')
        ->toNode()['props']['modal'];

    expect($modal)->toMatchArray(['icon' => 'archive', 'iconColor' => 'warning']);
});

it('leaves the colour to the renderer, which draws the action colour as v5 does, when none is set', function () {
    $modal = (array) Action::make('Archive')->action('/archive')->requiresConfirmation()->modalIcon('archive')->toNode()['props']['modal'];

    expect($modal['icon'])->toBe('archive')
        ->and($modal)->not->toHaveKey('iconColor');
});

it('falls back to the default for a null icon, which clears one set before', function () {
    $modal = (array) Action::make('Archive')->action('/archive')->requiresConfirmation()->modalIcon('archive')->modalIcon(null)->toNode()['props']['modal'];

    // A confirmation's default is v5's warning triangle (ADR-0163), as v5's getModalIcon() answers null.
    expect($modal['icon'])->toBe('triangle-alert');
});

it('refuses a modal icon on an action that opens no modal, and a colour where no icon is drawn', function () {
    expect(fn () => Action::make('Archive')->action('/archive')->modalIcon('archive')->toNode())
        ->toThrow(InvalidArgumentException::class, 'modalIcon() applies to an action that opens a modal')
        ->and(fn () => Action::make('Archive')->action('/archive')->schema([TextInput::make('reason')])->modalIconColor('danger')->toNode())
        ->toThrow(InvalidArgumentException::class, 'modalIconColor() colours a modal icon');
});

it('colours a confirmation\'s default icon', function () {
    $modal = (array) Action::make('Archive')->action('/archive')->requiresConfirmation()->modalIconColor('danger')->toNode()['props']['modal'];

    expect($modal)->toMatchArray(['icon' => 'triangle-alert', 'iconColor' => 'danger']);
});
