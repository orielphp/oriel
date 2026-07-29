<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\HeaderActionsPosition;

/**
 * ADR-0044 H1: the table header region, the gap the ADR-0040 audit found UNDER
 * the headerActions() row rather than beside it.
 */
function headerTable(): Table
{
    return Table::make('members')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada Lovelace']]);
}

/** @return array<string, mixed> */
function headerProps(Table $table): array
{
    /** @var array<string, mixed> $props */
    $props = $table->toNode()['props'];

    return $props;
}

it('omits every header key when no header is declared', function () {
    $props = headerProps(headerTable());

    expect($props)->not->toHaveKey('heading')
        ->and($props)->not->toHaveKey('description')
        ->and($props)->not->toHaveKey('headerActions')
        ->and($props)->not->toHaveKey('headerActionsPosition');
});

it('emits the heading and description as plain strings', function () {
    $props = headerProps(
        headerTable()->heading('Team members')->description('Everyone with access.'),
    );

    expect($props['heading'])->toBe('Team members')
        ->and($props['description'])->toBe('Everyone with access.');
});

it('resolves a closure heading and description at serialization (ADR-0017 D2)', function () {
    $props = headerProps(
        headerTable()
            ->heading(fn (): string => 'Resolved heading')
            ->description(fn (): string => 'Resolved description'),
    );

    expect($props['heading'])->toBe('Resolved heading')
        ->and($props['description'])->toBe('Resolved description');
});

it('omits a heading or description whose closure resolves to null', function () {
    $props = headerProps(
        headerTable()
            ->heading(fn (): ?string => null)
            ->description(fn (): ?string => null),
    );

    expect($props)->not->toHaveKey('heading')
        ->and($props)->not->toHaveKey('description');
});

it('serializes header actions in document order, plain actions and groups alike', function () {
    $props = headerProps(
        headerTable()->headerActions([
            Action::make('New member')->url('/members/create'),
            ActionGroup::make([Action::make('Import')->url('/members/import')])->label('More'),
        ]),
    );

    expect($props['headerActions'])->toHaveCount(2)
        ->and($props['headerActions'][0]['type'])->toBe('action')
        ->and($props['headerActions'][0]['props']['label'])->toBe('New member')
        ->and($props['headerActions'][1]['type'])->toBe('action-group')
        ->and($props['headerActions'][1]['props']['label'])->toBe('More');
});

it('drops a hidden header action, and omits the key when every one is hidden', function () {
    $props = headerProps(
        headerTable()->headerActions([
            Action::make('Visible')->url('/a'),
            Action::make('Hidden')->url('/b')->hidden(),
        ]),
    );

    expect($props['headerActions'])->toHaveCount(1)
        ->and($props['headerActions'][0]['props']['label'])->toBe('Visible');

    // The positive control the suppression doctrine asks for: the same setter
    // with everything hidden emits no key at all, rather than an empty list.
    $empty = headerProps(
        headerTable()->headerActions([Action::make('Hidden')->url('/b')->hidden()]),
    );

    expect($empty)->not->toHaveKey('headerActions');
});

it('accepts a plain Action carrying accessSelectedRecords (ADR-0040 S1)', function () {
    $props = headerProps(
        headerTable()
            ->selectable()
            ->headerActions([
                Action::make('Archive selected')->action('/members/archive')->accessSelectedRecords(),
            ]),
    );

    expect($props['headerActions'][0]['props']['accessesSelectedRecords'])->toBeTrue();
});

it('refuses a bulk action in the header region, and names the alternative', function () {
    expect(fn () => headerTable()->headerActions([
        BulkAction::make('Deactivate selected')->action('/members/deactivate'),
    ]))->toThrow(InvalidArgumentException::class, 'toolbarActions()');
});

it('refuses a bulk action hiding inside a header action group', function () {
    expect(fn () => headerTable()->headerActions([
        ActionGroup::make([
            Action::make('Import')->url('/members/import'),
            BulkAction::make('Deactivate selected')->action('/members/deactivate'),
        ])->label('More'),
    ]))->toThrow(InvalidArgumentException::class, 'REVEALED by a selection');
});

it('refuses a row placeholder in a header action, which acts on the whole table', function () {
    expect(fn () => headerTable()->headerActions([
        Action::make('Edit')->url('/members/{key}/edit'),
    ]))->toThrow(InvalidArgumentException::class, '{key}');
});

it('omits the position when it is Adaptive, which is what every table already does', function () {
    $props = headerProps(
        headerTable()
            ->headerActions([Action::make('New')->url('/new')])
            ->headerActionsPosition(HeaderActionsPosition::Adaptive),
    );

    expect($props)->not->toHaveKey('headerActionsPosition');
});

it('emits the position when it is Bottom, set either way round', function () {
    $chained = headerProps(
        headerTable()
            ->headerActions([Action::make('New')->url('/new')])
            ->headerActionsPosition(HeaderActionsPosition::Bottom),
    );

    $positional = headerProps(
        headerTable()->headerActions(
            [Action::make('New')->url('/new')],
            HeaderActionsPosition::Bottom,
        ),
    );

    expect($chained['headerActionsPosition'])->toBe('bottom')
        ->and($positional['headerActionsPosition'])->toBe('bottom');
});

it('resolves a closure position', function () {
    $props = headerProps(
        headerTable()
            ->headerActions([Action::make('New')->url('/new')])
            ->headerActionsPosition(fn (): HeaderActionsPosition => HeaderActionsPosition::Bottom),
    );

    expect($props['headerActionsPosition'])->toBe('bottom');
});

it('keeps the header region in columns-layout mode, where there is no table element at all', function () {
    // H2. The region is chrome outside the row model, so the mode that drops
    // the <table> entirely (ADR-0034 L1) must not drop the heading with it.
    // v5 agrees: its header block precedes fi-ta-content-ctn and is
    // independent of $hasContentLayout.
    $props = headerProps(
        Table::make('members')
            ->heading('Team members')
            ->description('Everyone with access.')
            ->headerActions([Action::make('New member')->url('/members/create')])
            ->columns([
                Stack::make([TextColumn::make('name')]),
            ])
            ->records([['_key' => '1', 'name' => 'Ada Lovelace']]),
    );

    expect($props['columnsLayout'])->toBeTrue()
        ->and($props['heading'])->toBe('Team members')
        ->and($props['description'])->toBe('Everyone with access.')
        ->and($props['headerActions'])->toHaveCount(1);
});

it('keeps the header region on a table with no rows at all', function () {
    // H2 again, and v5's own answer: $hasHeader carries no record-count term,
    // and the empty-state block is a SIBLING after the content container.
    $props = headerProps(
        Table::make('members')
            ->heading('Team members')
            ->headerActions([Action::make('New member')->url('/members/create')])
            ->columns([TextColumn::make('name')])
            ->records([]),
    );

    expect($props)->not->toHaveKey('rows')
        ->and($props['heading'])->toBe('Team members')
        ->and($props['headerActions'])->toHaveCount(1);
});

it('serializes a modal-bearing header action exactly as its toolbar sibling does', function () {
    // The users-table demo is the only place a header action carries modal
    // chrome, so the equivalence rested on one playground page. Pinned as an
    // equivalence rather than as a shape: the two slots differ in WHERE an
    // action sits and in what H1b refuses there (a BulkAction), never in how an
    // action serializes, so a divergence between them is the defect to catch.
    $action = fn (): Action => Action::make('Invite member')
        ->action('/members/invite')
        ->modalHeading('Invite a member')
        ->modalSubmitActionLabel('Send invite')
        ->schema([TextInput::make('email')->label('Email')]);

    $header = headerProps(
        headerTable()->headerActions([$action()]),
    )['headerActions'][0];

    $toolbar = headerProps(
        headerTable()->toolbarActions([$action()]),
    )['toolbarActions'][0];

    // Compared as the JSON both slots actually ship, which pins key ORDER too
    // and sidesteps the modal chrome's stdClass identity: the canonical form is
    // the wire, not the PHP array that produced it.
    expect(json_encode($header))->toBe(json_encode($toolbar))
        // And the round trip actually carries the chrome, so the equivalence is
        // not two identically empty nodes agreeing with each other.
        ->and((array) $header['props']['modal'])->toBe(['heading' => 'Invite a member', 'submitLabel' => 'Send invite'])
        ->and($header['children'])->toHaveCount(1)
        ->and($header['children'][0]['type'])->toBe('text-input');
});
