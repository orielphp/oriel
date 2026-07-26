<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

// ADR-0033: editable columns, the D2 security posture, and cell links/actions.

/** @return array<string, mixed> */
function editableColumnWire(Column $column): array
{
    return $column->toArray();
}

// ---- D2: endpoint emission and minimisation ----

it('emits no editable block until the author declares an endpoint', function (): void {
    $wire = editableColumnWire(ToggleColumn::make('done'));

    expect($wire)->not->toHaveKey('editable')
        ->and($wire['type'])->toBe('toggle');
});

it('reports a column of an editable type as not editable without an endpoint', function (): void {
    expect(ToggleColumn::make('done')->isEditable())->toBeFalse()
        ->and(ToggleColumn::make('done')->updateStateUsing('/cell')->isEditable())->toBeTrue();
});

it('omits the post method and the disabled flag at their defaults', function (): void {
    $wire = editableColumnWire(ToggleColumn::make('done')->updateStateUsing('/cell'));

    expect($wire['editable'])->toBe(['url' => '/cell']);
});

it('carries a non-default method and a disabled flag', function (): void {
    $wire = editableColumnWire(
        ToggleColumn::make('done')->updateStateUsing('/cell', 'patch')->disabled(),
    );

    expect($wire['editable'])->toBe(['url' => '/cell', 'method' => 'patch', 'disabled' => true]);
});

it('evaluates a closure disabled condition at serialization', function (): void {
    $wire = editableColumnWire(
        ToggleColumn::make('done')->updateStateUsing('/cell')->disabled(fn (): bool => true),
    );

    expect($wire['editable']['disabled'])->toBeTrue();
});

it('rejects an update method outside post, put, and patch', function (): void {
    expect(fn () => ToggleColumn::make('done')->updateStateUsing('/cell', 'delete'))
        ->toThrow(InvalidArgumentException::class, 'post, put, or patch');
});

it('rejects a placeholder other than {key} in an update endpoint', function (): void {
    expect(fn () => ToggleColumn::make('done')->updateStateUsing('/cell/{id}'))
        ->toThrow(InvalidArgumentException::class, '{id}');
});

// ---- C1/C2: cell shapes ----

it('serializes a toggle cell as a real boolean', function (): void {
    expect(ToggleColumn::make('done')->serializeCell(1))->toBe(['value' => true])
        ->and(ToggleColumn::make('done')->serializeCell(null))->toBe(['value' => false]);
});

it('serializes a select cell as the raw stored value, never the label', function (): void {
    $column = SelectColumn::make('status')->options(['todo' => 'To do']);

    expect($column->serializeCell('todo'))->toBe(['value' => 'todo']);
});

it('normalizes select options through the shared ADR-0006 encoding', function (): void {
    $associative = editableColumnWire(SelectColumn::make('s')->options(['a' => 'A', 'b' => 'B']));
    $scalarList = editableColumnWire(SelectColumn::make('s')->options(['a', 'b']));
    $pairs = editableColumnWire(SelectColumn::make('s')->options([
        ['value' => 1, 'label' => 'One'],
    ]));

    expect($associative['options'])->toBe([
        ['value' => 'a', 'label' => 'A'],
        ['value' => 'b', 'label' => 'B'],
    ])
        ->and($scalarList['options'])->toBe([
            ['value' => 'a', 'label' => 'a'],
            ['value' => 'b', 'label' => 'b'],
        ])
        // An explicit pair keeps its integer value where an associative key
        // would have coerced it to a string.
        ->and($pairs['options'])->toBe([['value' => 1, 'label' => 'One']]);
});

it('resolves a closure options list once at serialization', function (): void {
    $calls = 0;
    $column = SelectColumn::make('s')->options(function () use (&$calls): array {
        $calls++;

        return ['a' => 'A'];
    });

    editableColumnWire($column);

    expect($calls)->toBe(1);
});

it('rejects a select column that declares no options', function (): void {
    expect(fn () => editableColumnWire(SelectColumn::make('status')))
        ->toThrow(InvalidArgumentException::class, 'declares no options');
});

it('omits the selectable placeholder flag at its true default', function (): void {
    $wire = editableColumnWire(SelectColumn::make('s')->options(['a' => 'A']));

    expect($wire)->not->toHaveKey('selectablePlaceholder');
});

it('bounds the text input type and omits the text default', function (): void {
    $default = editableColumnWire(TextInputColumn::make('n'));
    $number = editableColumnWire(TextInputColumn::make('n')->type('number'));

    expect($default)->not->toHaveKey('inputType')
        ->and($number['inputType'])->toBe('number')
        ->and(fn () => TextInputColumn::make('n')->type('color'))
        ->toThrow(InvalidArgumentException::class, 'must be one of text, number, email, url');
});

it('validates a closure-resolved input type on the resolved value', function (): void {
    $column = TextInputColumn::make('n')->type(fn (): string => 'color');

    expect(fn () => editableColumnWire($column))->toThrow(InvalidArgumentException::class, 'color');
});

it('keeps formatStateUsing governing what a text input cell shows', function (): void {
    $column = TextInputColumn::make('n')->formatStateUsing(fn (string $state): string => strtoupper($state));

    expect($column->serializeCell('ada'))->toBe(['value' => 'ADA']);
});

// ---- C1: the editable chrome, including the 419 message ----

it('emits the editable chrome, expiry message included, only for an editable table', function (): void {
    $plain = Table::make('tasks')
        ->columns([TextColumn::make('name')])
        ->records([])
        ->toNode()['props']['translations'];

    $editable = Table::make('tasks')
        ->columns([ToggleColumn::make('done')->updateStateUsing('/cell')])
        ->records([])
        ->toNode()['props']['translations'];

    expect($plain)->not->toHaveKey('editExpired')
        ->and($editable['editExpired'])->toBe('Your session has expired. Reload the page and try again.')
        ->and($editable)->toHaveKeys(['editCell', 'editSaving', 'editFailed']);
});

// ---- D2b: validation authority, server side only ----

it('never serializes the declared rules', function (): void {
    $wire = editableColumnWire(
        TextInputColumn::make('n')->updateStateUsing('/cell')->rules(['required', 'max:10']),
    );

    expect($wire)->not->toHaveKey('rules')
        ->and(json_encode($wire))->not->toContain('max:10');
});

it('appends nullable unless the author declared required', function (): void {
    expect(TextInputColumn::make('n')->getRules())->toBe(['nullable'])
        ->and(TextInputColumn::make('n')->rules(['max:5'])->getRules())->toBe(['max:5', 'nullable'])
        ->and(TextInputColumn::make('n')->rules(['required'])->getRules())->toBe(['required']);
});

it('falls back to the column label as the validation attribute', function (): void {
    expect(TextInputColumn::make('due_date')->getValidationAttribute())->toBe('Due date')
        ->and(TextInputColumn::make('due_date')->validationAttribute('Deadline')->getValidationAttribute())
        ->toBe('Deadline');
});

// ---- D2: the server-side security gate ----

function editableTasksFixtureTable(): Table
{
    return Table::make('tasks')
        ->columns([
            TextColumn::make('title'),
            ToggleColumn::make('done')->updateStateUsing('/cell'),
            SelectColumn::make('status')
                ->updateStateUsing('/cell')
                ->options(['todo' => 'To do', 'doing' => 'Doing'])
                ->rules(['required']),
            TextInputColumn::make('estimate')->updateStateUsing('/cell')->rules(['numeric', 'max:99']),
            ToggleColumn::make('archived'),
        ])
        ->records([['_key' => '1', 'title' => 'a', 'done' => false, 'status' => 'todo', 'estimate' => 1, 'archived' => false]]);
}

it('refuses a column name the table never declared', function (): void {
    expect(fn () => editableTasksFixtureTable()->validateEdit('password', 'x'))
        ->toThrow(ValidationException::class);
});

it('refuses a declared column the author never made editable', function (): void {
    // title is a plain TextColumn and archived is a ToggleColumn with no
    // endpoint. Neither is writable, and both refuse identically: an editable
    // TYPE is not a grant of write access.
    expect(fn () => editableTasksFixtureTable()->validateEdit('title', 'x'))
        ->toThrow(ValidationException::class)
        ->and(fn () => editableTasksFixtureTable()->validateEdit('archived', true))
        ->toThrow(ValidationException::class);
});

it('refuses a select value outside the declared options', function (): void {
    expect(fn () => editableTasksFixtureTable()->validateEdit('status', 'deleted'))
        ->toThrow(ValidationException::class);
});

it('accepts a declared select option', function (): void {
    expect(editableTasksFixtureTable()->validateEdit('status', 'doing'))->toBe('doing');
});

it('matches a declared option across the JSON string and integer boundary', function (): void {
    $table = Table::make('t')
        ->columns([SelectColumn::make('level')->updateStateUsing('/cell')->options([
            ['value' => 3, 'label' => 'Three'],
        ])])
        ->records([['_key' => '1', 'level' => 3]]);

    // A wire value arrives as the string "3" where the declared option is the
    // integer 3; rejecting that is a false negative, not a security win.
    expect($table->validateEdit('level', '3'))->toBe('3');
});

it('refuses clearing a select whose placeholder is not selectable', function (): void {
    $table = Table::make('t')
        ->columns([
            SelectColumn::make('status')->updateStateUsing('/cell')
                ->options(['todo' => 'To do'])->selectablePlaceholder(false),
        ])
        ->records([['_key' => '1', 'status' => 'todo']]);

    expect(fn () => $table->validateEdit('status', null))->toThrow(ValidationException::class);
});

it('runs the column rules and reports them through the standard error bag', function (): void {
    try {
        editableTasksFixtureTable()->validateEdit('estimate', 'not-a-number');
        $this->fail('Expected a ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('estimate');
    }
});

it('exposes only editable columns through the editable lookup', function (): void {
    $table = editableTasksFixtureTable();

    expect($table->findEditableColumn('done'))->not->toBeNull()
        ->and($table->findEditableColumn('title'))->toBeNull()
        ->and($table->findEditableColumn('archived'))->toBeNull()
        ->and($table->findColumn('title'))->not->toBeNull();
});

// ---- L1/L2: cell links, cell actions, and anchor precedence ----

it('emits a static cell url on the column and a per-record url on the cell', function (): void {
    $static = editableColumnWire(TextColumn::make('t')->url('/docs/{key}'));
    $perRecord = TextColumn::make('o')->url(fn (): string => '/people/1');

    expect($static['url'])->toBe('/docs/{key}')
        ->and($static)->not->toHaveKey('urlPerRecord')
        ->and(editableColumnWire($perRecord)['urlPerRecord'])->toBeTrue()
        ->and(editableColumnWire($perRecord))->not->toHaveKey('url')
        ->and($perRecord->serializeCell('Ada'))->toBe(['value' => 'Ada', 'url' => '/people/1']);
});

it('omits a per-record url for a row whose closure resolves null', function (): void {
    // ADR-0024 D2 holds: an undecorated cell stays a scalar.
    $column = TextColumn::make('o')->url(fn (mixed $state): ?string => $state === 'Ada' ? '/people/1' : null);

    expect($column->serializeCell('Grace'))->toBe('Grace');
});

it('omits urlInNewTab at its false default and on a column with no url', function (): void {
    expect(editableColumnWire(TextColumn::make('t')->url('/d')))->not->toHaveKey('urlInNewTab')
        ->and(editableColumnWire(TextColumn::make('t')->url('/d', true))['urlInNewTab'])->toBeTrue()
        ->and(editableColumnWire(TextColumn::make('t')->openUrlInNewTab()))->not->toHaveKey('urlInNewTab');
});

it('rejects a placeholder other than {key} in a cell url', function (): void {
    expect(fn () => TextColumn::make('t')->url('/docs/{slug}'))
        ->toThrow(InvalidArgumentException::class, '{slug}');
});

it('rejects a column that sets both url and action', function (): void {
    $action = fn (): Action => Action::make('Go')->action('/go/{key}');

    expect(fn () => TextColumn::make('t')->url('/d')->action($action()))
        ->toThrow(InvalidArgumentException::class, 'does one or the other')
        // The guard holds in either declaration order.
        ->and(fn () => TextColumn::make('t')->action($action())->url('/d'))
        ->toThrow(InvalidArgumentException::class, 'does one or the other');
});

it('rejects a placeholder other than {key} inside a cell action', function (): void {
    expect(fn () => TextColumn::make('t')->action(Action::make('Go')->action('/go/{slug}')))
        ->toThrow(InvalidArgumentException::class, '{slug}');
});

it('omits an invisible cell action from the wire', function (): void {
    $wire = editableColumnWire(
        TextColumn::make('t')->action(Action::make('Go')->action('/go')->hidden()),
    );

    expect($wire)->not->toHaveKey('action');
});

it('resolves record-link eligibility so no cell can nest inside the row anchor', function (): void {
    // Every disqualifier, one per column: a plain text column is the only
    // thing that may carry the row's <a>.
    expect(TextColumn::make('plain')->isRecordLinkEligible())->toBeTrue()
        ->and(TextColumn::make('linked')->url('/d')->isRecordLinkEligible())->toBeFalse()
        ->and(TextColumn::make('perRecord')->url(fn (): string => '/d')->isRecordLinkEligible())->toBeFalse()
        ->and(TextColumn::make('acting')->action(Action::make('Go')->action('/go'))->isRecordLinkEligible())->toBeFalse()
        ->and(ToggleColumn::make('t')->updateStateUsing('/cell')->isRecordLinkEligible())->toBeFalse()
        ->and(SelectColumn::make('s')->options(['a' => 'A'])->isRecordLinkEligible())->toBeFalse()
        ->and(TextInputColumn::make('n')->isRecordLinkEligible())->toBeFalse()
        // A non-text DISPLAY column stays eligible: an image inside an anchor
        // is valid HTML, and ADR-0017 D5's amendment relies on that fallback.
        ->and(ImageColumn::make('avatar')->isRecordLinkEligible())->toBeTrue();
});

it('runs the copyable disqualifier from the base for every column type', function (): void {
    // The copyable rule moved onto the shared display concern, so the base asks
    // it of EVERY column rather than one type overriding the predicate. These
    // types never declared a guard: they answer false and are untouched, which
    // is the positive control that the move stayed additive.
    expect(TextColumn::make('plain')->isRecordLinkEligible())->toBeTrue()
        ->and(ImageColumn::make('avatar')->isRecordLinkEligible())->toBeTrue()
        ->and(IconColumn::make('done')->isRecordLinkEligible())->toBeTrue()
        // ...and none of them refuses a url(), because the copyable half of the
        // shared guard cannot fire for a type that is not a copy target.
        ->and(TextColumn::make('t')->url('/d')->hasCellUrl())->toBeTrue()
        ->and(ImageColumn::make('a')->url('/d')->hasCellUrl())->toBeTrue()
        ->and(IconColumn::make('i')->url('/d')->hasCellUrl())->toBeTrue();
});
