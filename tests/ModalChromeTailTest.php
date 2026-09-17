<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

// ADR-0082, the modal chrome tail. Every member is emitted only at its
// non-default, so a modal that asks for none of them is byte identical to the
// one it was before this record.

function tailModal(): Action
{
    return Action::make('Edit')
        ->action('/projects/1')
        ->schema([TextInput::make('name')->label('Name')]);
}

it('emits no modal chrome block at all on a modal that asks for none of it', function () {
    // Stronger than "none of the seven keys": the whole `modal` object is
    // omitted, because canonical form drops an empty container. A form modal
    // with nothing customised is byte identical to the one before this record.
    expect(tailModal()->toNode()['props'])->not->toHaveKey('modal')
        // POSITIVE CONTROL: one member is enough to bring the block back, so
        // the assertion above is about emptiness rather than about the key
        // never existing.
        ->and(tailModal()->stickyModalHeader()->toNode()['props'])->toHaveKey('modal');
});

it('pins the header and the footer independently', function () {
    expect((array) tailModal()->stickyModalHeader()->toNode()['props']['modal'])
        ->toHaveKey('stickyHeader')
        ->and((array) tailModal()->stickyModalHeader()->toNode()['props']['modal'])
        ->not->toHaveKey('stickyFooter')
        ->and((array) tailModal()->stickyModalFooter()->toNode()['props']['modal'])
        ->toHaveKey('stickyFooter');
});

it('carries the three suppressions as their non-default only', function () {
    $off = (array) tailModal()
        ->modalCloseButton(false)
        ->modalAutofocus(false)
        ->modalHidden()
        ->toNode()['props']['modal'];

    expect($off['closeButton'])->toBeFalse()
        ->and($off['autofocus'])->toBeFalse()
        ->and($off['hidden'])->toBeTrue();

    // POSITIVE CONTROL: asking for the DEFAULT writes nothing, so the wire
    // never carries a key that says "behave as you already do".
    expect(tailModal()->modalCloseButton()->modalAutofocus()->modalHidden(false)->toNode()['props'])
        ->not->toHaveKey('modal');
});

it('takes the footer controls away, and refuses anything but their removal', function () {
    $chrome = (array) tailModal()->modalSubmitAction(false)->modalCancelAction(false)->toNode()['props']['modal'];

    expect($chrome['submitAction'])->toBeFalse()
        ->and($chrome['cancelAction'])->toBeFalse();

    expect(fn () => tailModal()->modalSubmitAction(true))
        ->toThrow(InvalidArgumentException::class, 'accepts only false');
    expect(fn () => tailModal()->modalCancelAction(true))
        ->toThrow(InvalidArgumentException::class, 'accepts only false');
});

it('closes the ancestors on a dismissal as well as on a success', function () {
    $chrome = (array) tailModal()->cancelParentActionsOnClose()->toNode()['props']['modal'];

    expect($chrome['cancelParentActionsOnClose'])->toBeTrue()
        // The shipped success-time flag is a DIFFERENT key, because the two
        // moments are different: one fires when the submit lands, the other
        // when the reader gives up.
        ->and($chrome)->not->toHaveKey('cancelParentActions');
});

it('refuses the dismissal flag on an action that opens no modal', function () {
    Action::make('Ping')->action('/ping')->cancelParentActionsOnClose()->toNode();
})->throws(InvalidArgumentException::class, 'cancelParentActionsOnClose()');

it('has no overlayParentActions to set, because the stack already overlays', function () {
    // The member DISSOLVED rather than being refused (ADR-0082): v5 needs it
    // because its default replaces the parent modal, and Oriel's stack renders
    // every entry, so a nested modal already sits over a visible parent. A
    // setter would either change nothing or promise a mode nothing implements.
    expect(method_exists(Action::class, 'overlayParentActions'))->toBeFalse()
        // POSITIVE CONTROL: its sibling on the same concern does exist, so this
        // is a missing METHOD rather than a mistyped class name.
        ->and(method_exists(Action::class, 'cancelParentActions'))->toBeTrue();
});
