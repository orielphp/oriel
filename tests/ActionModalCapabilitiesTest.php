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
 * ADR-0040 M1, M2, and M3: the presentation flag, the two dismissal flags, the
 * schema body and footer slots, the extra footer actions, and the parent-stack
 * close.
 */
function modalFormAction(): Action
{
    return Action::make('Edit')
        ->action('/users/7')
        ->schema([TextInput::make('name')->label('Name')]);
}

// M1: slideOver.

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

// M1: the dismissal flags. Both default true, so only false travels.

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

// M1: cancelParentActions.

it('flags the parent-stack close', function () {
    $modal = (array) modalFormAction()->cancelParentActions()->toNode()['props']['modal'];

    expect($modal['cancelParentActions'])->toBeTrue();
});

it('refuses the parent-stack close on an action that opens nothing', function () {
    expect(fn () => Action::make('Ping')->action('/ping')->cancelParentActions()->toNode())
        ->toThrow(InvalidArgumentException::class, 'opens a modal');
});

// M2: modalContent and modalContentFooter.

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

// M3: extraModalFooterActions.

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
 * COMPOUND AND REACTIVE FIELDS IN A MODAL SCHEMA (the depth-coverage sweep,
 * 2026-08-17).
 *
 * The sweep's charter said every modal-action schema test uses a bare TextInput,
 * "so nothing combines a modal schema with a Repeater, a Builder or a live()
 * field". Re-verified: one third of that is now false — a Repeater IS exercised
 * in a relation-manager modal (`../oriel-playground` TasksRelationManager, pinned
 * by OrielRepeaterTest's "grows, routes an error, and persists a repeater inside a
 * relation manager modal"). The Builder and the live() field were both still
 * absent, confirmed with a command over all three repos.
 *
 * Why this composition is worth a test rather than an assumption: a modal
 * schema is a bare component LIST rather than a Form node (the scoping ADR-0048's
 * reactive-endpoint fix turned on), and ADR-0031 walks that list separately to
 * preload relationship options. So a field whose machinery lives BELOW itself
 * travels a path here that a top-level Form never takes.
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
    // The charter's third sub-claim was "nothing combines a modal schema with a
    // live() field", and the answer is not a coverage gap: a modal schema is a
    // bare component LIST rather than a Form node, so there is no reactive form
    // for a state-reading closure to resolve against, and the ADR-0048 guard
    // says so instead of resolving it against nothing. This is disposition (iv):
    // the combination is illegal by design, and the guard is cited rather than
    // a test being written around it.
    //
    // The `live()` that used to sit on the Select here was REMOVED 2026-08-17 by
    // the fifth election's 0c C2: that flag is now refused in this position too,
    // and it is refused FIRST, so leaving it here would have turned this test's
    // subject into the other guard without the test's name changing. Rule 11's
    // shape at the level of which guard a test is actually exercising.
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
    // REWRITTEN 2026-08-17 by the fifth election's 0c C2. This test used to pin
    // the opposite: `live()` alone serialized here, reaching the wire while the
    // action node carried no reactive endpoint, and the pin existed so the
    // silence would not be rediscovered from scratch. The maintainer elected the
    // loud refusal over stripping the flag, so the two halves of one capability
    // now agree — the state-reading conditional above and the bare flag here are
    // both illegal in a container that cannot be reactive.
    //
    // The refusal's own coverage, including the positive controls that keep it
    // from over-refusing, lives in tests/InertReactivityTest.php.
    expect(fn (): array => Action::make('Filter')
        ->action('/reports/run')
        ->schema([Select::make('scope')->options(['all' => 'All'])->live()])
        ->toNode())
        ->toThrow(LogicException::class, 'cannot be live');
});
