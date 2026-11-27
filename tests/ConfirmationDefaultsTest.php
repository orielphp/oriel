<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;

/*
 * v5's confirmation defaults (ADR-0163 member 1): a confirmation is headed by its action's label,
 * described "Are you sure you would like to do this?", submitted "Confirm" and marked with the
 * warning triangle; the delete, force delete and restore presets head it "{verb} :label" with the
 * record's name, submit with their verb and draw their own glyph.
 */

class ConfirmationDefaultsInvoice extends Model {}

/** @return array<string, mixed> */
function confirmationModal(Component $component): array
{
    $node = json_decode(json_encode($component->toNode(), JSON_THROW_ON_ERROR), associative: true, flags: JSON_THROW_ON_ERROR);

    return $node['props']['modal'];
}

it('heads a bare confirmation with its label and describes it as v5 does', function (Action $action): void {
    expect(confirmationModal($action))->toBe([
        'heading' => 'Archive',
        'description' => 'Are you sure you would like to do this?',
        'submitLabel' => 'Confirm',
        'cancelLabel' => 'Cancel',
        'icon' => 'triangle-alert',
    ]);
})->with([
    'action' => [fn () => Action::make('Archive')->action('/x')->requiresConfirmation()],
    'bulk action' => [fn () => BulkAction::make('Archive')->action('/x')->requiresConfirmation()],
]);

it('keeps what the author set over every default', function (): void {
    $action = Action::make('Archive')->action('/x')->requiresConfirmation()
        ->modalHeading('Archive it?')->modalDescription('It can come back.')->modalSubmitActionLabel('Archive')->modalIcon('inbox');

    expect(confirmationModal($action))->toMatchArray(['heading' => 'Archive it?', 'description' => 'It can come back.', 'submitLabel' => 'Archive', 'icon' => 'inbox']);
});

it('draws no confirmation chrome on an action that confirms nothing (positive control)', function (): void {
    expect(Action::make('Open')->url('/x')->toNode()['props'])->not->toHaveKey('modal');
});

it('heads the record presets with the verb and the record, submits with the verb and draws the glyph', function (Action $action, string $heading, string $submit, string $icon): void {
    $action->record(new ConfirmationDefaultsInvoice);

    expect(confirmationModal($action))->toMatchArray([
        'heading' => $heading,
        'description' => 'Are you sure you would like to do this?',
        'submitLabel' => $submit,
        'icon' => $icon,
    ]);
})->with([
    'delete' => [fn () => DeleteAction::make()->action('/invoices/{key}'), 'Delete confirmation defaults invoice', 'Delete', 'trash-2'],
    'force delete' => [fn () => ForceDeleteAction::make()->action('/invoices/{key}'), 'Force delete confirmation defaults invoice', 'Delete', 'trash-2'],
    'restore' => [fn () => RestoreAction::make()->action('/invoices/{key}'), 'Restore confirmation defaults invoice', 'Restore', 'undo-2'],
]);

it('heads the bulk presets with their label, submits with the verb and draws the glyph', function (BulkAction $action, string $heading, string $submit, string $icon): void {
    expect(confirmationModal($action))->toMatchArray(['heading' => $heading, 'submitLabel' => $submit, 'icon' => $icon]);
})->with([
    'delete' => [fn () => DeleteBulkAction::make()->action('/invoices'), 'Delete selected', 'Delete', 'trash-2'],
    'force delete' => [fn () => ForceDeleteBulkAction::make()->action('/invoices'), 'Force delete selected', 'Delete', 'trash-2'],
    'restore' => [fn () => RestoreBulkAction::make()->action('/invoices'), 'Restore selected', 'Restore', 'undo-2'],
]);
