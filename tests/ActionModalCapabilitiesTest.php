<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use Oriel\Oriel\Testing\SchemaAssertions;

/**
 * The presentation flag, the two dismissal flags, the schema body and footer slots, the extra
 * footer actions, and the parent-stack close.
 */
function modalFormAction(): Action
{
    return Action::make('Edit')
        ->action('/users/7')
        ->schema([TextInput::make('name')->label('Name')]);
}

// slideOver.

it('flags a slide-over inside the existing modal chrome', function () {
    $modal = modalFormAction()->slideOver()->toNode()['props']['modal'];

    expect(((array) $modal)['slideOver'])->toBeTrue();
});

it('omits the slide-over flag on an ordinary modal', function () {
    $props = modalFormAction()->toNode()['props'];

    expect($props)->not->toHaveKey('modal');
});

it('refuses a slide-over on an action that opens nothing', function () {
    expect(fn () => Action::make('Ping')->action('/ping')->slideOver()->toNode())
        ->toThrow(InvalidArgumentException::class, 'slideOver()');
});

// The dismissal flags. Both default true, so only false travels.

it('emits a dismissal opt-out only when the author declares one', function () {
    $modal = (array) modalFormAction()
        ->closeModalByClickingAway(false)
        ->closeModalByEscaping(false)
        ->toNode()['props']['modal'];

    expect($modal['closeByClickingAway'])->toBeFalse()
        ->and($modal['closeByEscaping'])->toBeFalse();
});

it('omits a dismissal flag set back to the default', function () {
    $props = modalFormAction()
        ->closeModalByClickingAway(true)
        ->closeModalByEscaping(true)
        ->toNode()['props'];

    expect($props)->not->toHaveKey('modal');
});

it('refuses a dismissal flag on an action that opens nothing', function () {
    expect(fn () => Action::make('Ping')->action('/ping')->closeModalByClickingAway(false)->toNode())
        ->toThrow(InvalidArgumentException::class, 'closeModalByClickingAway()');
});

// cancelParentActions.

it('flags the parent-stack close', function () {
    $modal = (array) modalFormAction()->cancelParentActions()->toNode()['props']['modal'];

    expect($modal['cancelParentActions'])->toBeTrue();
});

it('refuses the parent-stack close on an action that opens nothing', function () {
    expect(fn () => Action::make('Ping')->action('/ping')->cancelParentActions()->toNode())
        ->toThrow(InvalidArgumentException::class, 'opens a modal');
});

// modalContent and modalContentFooter.

it('opens a modal on content alone, with no form and no confirmation', function () {
    $node = Action::make('View')
        ->modalHeading('Ada Lovelace')
        ->modalContent([Text::make('The first programmer.')])
        ->toNode();

    expect($node['slots']['modal-content'])->toHaveCount(1)
        ->and($node)->not->toHaveKey('children')
        ->and($node['props'])->not->toHaveKey('confirm');
});

it('carries content, form, and content footer together, as v5 does', function () {
    $node = Action::make('Edit')
        ->action('/users/7')
        ->modalContent([Text::make('Before')])
        ->schema([TextInput::make('name')->label('Name')])
        ->modalContentFooter([Text::make('After')])
        ->toNode();

    expect(array_keys($node['slots']))->toEqualCanonicalizing(['modal-content', 'modal-content-footer'])
        ->and($node['children'][0]['type'])->toBe('text-input');
});

it('refuses modal content on an action that navigates', function () {
    expect(fn () => Action::make('View')->url('/users/7')->modalContent([Text::make('Nope')]))
        ->toThrow(InvalidArgumentException::class, 'cannot sit on a url() action');
});

it('refuses a content footer with no modal to sit in', function () {
    expect(fn () => Action::make('Ping')->action('/ping')->modalContentFooter([Text::make('After')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'modalContentFooter()');
});

it('guards a bulk action modal body against shadowing a selection key', function () {
    expect(fn () => BulkAction::make('Change role')
        ->action('/bulk')
        ->modalContent([TextInput::make('records')->label('Records')]))
        ->toThrow(InvalidArgumentException::class, 'collides with the selection payload');
});

// extraModalFooterActions.

it('carries extra footer actions in their own slot', function () {
    $node = modalFormAction()
        ->extraModalFooterActions([Action::make('Save draft')->action('/draft')])
        ->toNode();

    expect($node['slots']['modal-footer-actions'][0]['props']['label'])->toBe('Save draft');
});

it('refuses a group in the modal footer, which would be a second overlay', function () {
    expect(fn () => modalFormAction()->extraModalFooterActions([
        ActionGroup::make([Action::make('Save draft')->action('/draft')]),
    ]))->toThrow(InvalidArgumentException::class, 'plain Action components only');
});

it('refuses a bulk action in the modal footer', function () {
    expect(fn () => modalFormAction()->extraModalFooterActions([
        BulkAction::make('Archive')->action('/archive'),
    ]))->toThrow(InvalidArgumentException::class, 'plain Action components only');
});

it('refuses footer actions with no modal to sit in', function () {
    expect(fn () => Action::make('Ping')->action('/ping')
        ->extraModalFooterActions([Action::make('Save draft')->action('/draft')])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'extraModalFooterActions()');
});

it('scans a footer action for placeholders the way it scans a grouped one', function () {
    $action = modalFormAction()->extraModalFooterActions([
        Action::make('Save draft')->action('/posts/{key}/draft'),
    ]);

    expect($action->placeholderCandidates())->toContain('/posts/{key}/draft');
});

it('forwards the registration scope into a footer action', function () {
    $footer = Action::make('Save draft')->action(fn (): string => '/posts/{slug}/draft');

    $action = modalFormAction()->extraModalFooterActions([$footer])->placeholderScope(PlaceholderScope::Toolbar);

    // A toolbar has no row, so any token is refused, and the refusal has to
    // reach a Closure that only resolves inside the footer action.
    expect(fn () => $action->toNode())->toThrow(InvalidArgumentException::class);
});

/**
 * Compound and reactive fields in a modal schema. A modal schema is a bare component list rather
 * than a Form node, and relationship options preload by walking that list separately, so a field
 * whose machinery lives below itself travels a path here that a top-level Form never takes.
 */
it('carries a Builder inside a modal schema, blocks and template intact', function () {
    $node = Action::make('Compose')
        ->action('/posts/7')
        ->schema([
            TextInput::make('subject')->label('Subject'),
            Builder::make('body')->blocks([
                Block::make('paragraph')->schema([Textarea::make('text')->label('Text')]),
                Block::make('quote')->schema([TextInput::make('cite')->label('Cite')]),
            ]),
        ])
        ->toNode();

    // The builder reached the modal body at all, which is the claim.
    expect($node['children'][1]['type'])->toBe('builder');

    // And it brought its own subtree machinery with it: a wildcard template per
    // block, in a SLOT, which is the half a modal-schema walk could drop while
    // the node itself still looked present.
    SchemaAssertions::assertSchemaComponentExists($node, 'body.*.data.text');
    SchemaAssertions::assertSchemaComponentExists($node, 'body.*.data.cite');

    // The can-fail control: an undeclared block's field is not there.
    SchemaAssertions::assertSchemaComponentDoesNotExist($node, 'body.*.data.heading');
});

it('refuses a state-reading conditional inside a modal schema, loudly', function () {
    // A live() field in a modal schema is illegal by design, not a coverage gap: a modal schema is
    // a bare component list rather than a Form node, so there is no reactive form for a
    // state-reading closure to resolve against, and the guard says so. The Select here carries no
    // live() flag, because that flag is refused first in this position and would turn this test's
    // subject into the other guard.
    expect(fn (): array => Action::make('Filter')
        ->action('/reports/run')
        ->schema([
            Select::make('scope')->options(['all' => 'All', 'mine' => 'Mine']),
            TextInput::make('owner')->label('Owner')->visible(fn (Get $get): bool => $get('scope') === 'mine'),
        ])
        ->toNode())
        ->toThrow(LogicException::class, 'needs a reactive form');
});

it('refuses live() in a modal schema, the half that used to be silent', function () {
    // The bare live() flag is refused too, so both halves of the capability agree: a state-reading
    // conditional and the bare flag are both illegal in a container that cannot be reactive. The
    // refusal's own coverage, with the positive controls that keep it from over-refusing, is in
    // tests/InertReactivityTest.php.
    expect(fn (): array => Action::make('Filter')
        ->action('/reports/run')
        ->schema([Select::make('scope')->options(['all' => 'All'])->live()])
        ->toNode())
        ->toThrow(LogicException::class, 'cannot be live');
});
