<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\CheckboxColumn;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

/** @return array<string, mixed> */
function editableColumnWire(Column $column): array
{
    return $column->toArray();
}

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

it('resolves a closure options list per row and never at column level', function (): void {
    // A Closure source is the per-row declaration the whitelist re-derives from, so the column
    // serialization never runs it and each cell runs it once.
    $calls = 0;
    $column = SelectColumn::make('s')->options(function (mixed $record) use (&$calls): array {
        $calls++;

        return [$record['allowed'] => 'A'];
    });

    $wire = editableColumnWire($column);

    expect($calls)->toBe(0)
        ->and($wire['optionsPerRecord'])->toBeTrue()
        ->and($wire)->not->toHaveKey('options');

    $column->serializeCell('a', ['allowed' => 'a']);
    $column->serializeCell('b', ['allowed' => 'b']);

    expect($calls)->toBe(2);
});

it('rejects a select column that declares no options', function (): void {
    expect(fn () => editableColumnWire(SelectColumn::make('status')))
        ->toThrow(InvalidArgumentException::class, 'declares no options')
        // An empty array is the same statement as no array at all.
        ->and(fn () => editableColumnWire(SelectColumn::make('status')->options([])))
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

/**
 * The one row the fixture table holds. An array-backed table's record is the row array, and
 * validateEdit() requires it, so the tests pass what the serializer would.
 *
 * @return array<string, mixed>
 */
function editableTasksRow(): array
{
    return ['_key' => '1', 'title' => 'a', 'done' => false, 'status' => 'todo', 'estimate' => 1, 'archived' => false];
}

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
        ->records([editableTasksRow()]);
}

it('refuses a column name the table never declared', function (): void {
    expect(fn () => editableTasksFixtureTable()->validateEdit('password', 'x', editableTasksRow()))
        ->toThrow(ValidationException::class);
});

it('refuses a write to a column the author disabled, and still takes one to its enabled twin', function (): void {
    $table = fn (bool $disabled): Table => Table::make('tasks')
        ->columns([TextInputColumn::make('estimate')->updateStateUsing('/cell')->disabled($disabled)])
        ->records([editableTasksRow()]);

    expect(fn () => $table(true)->validateEdit('estimate', '5', editableTasksRow()))->toThrow(ValidationException::class)
        ->and($table(false)->validateEdit('estimate', '5', editableTasksRow()))->toBe('5');
});

it('refuses a declared column the author never made editable', function (): void {
    // title is a plain TextColumn and archived is a ToggleColumn with no
    // endpoint. Neither is writable, and both refuse identically: an editable
    // TYPE is not a grant of write access.
    expect(fn () => editableTasksFixtureTable()->validateEdit('title', 'x', editableTasksRow()))
        ->toThrow(ValidationException::class)
        ->and(fn () => editableTasksFixtureTable()->validateEdit('archived', true, editableTasksRow()))
        ->toThrow(ValidationException::class);
});

it('refuses a select value outside the declared options', function (): void {
    expect(fn () => editableTasksFixtureTable()->validateEdit('status', 'deleted', editableTasksRow()))
        ->toThrow(ValidationException::class);
});

it('accepts a declared select option', function (): void {
    expect(editableTasksFixtureTable()->validateEdit('status', 'doing', editableTasksRow()))->toBe('doing');
});

it('matches a declared option across the JSON string and integer boundary', function (): void {
    $table = Table::make('t')
        ->columns([SelectColumn::make('level')->updateStateUsing('/cell')->options([
            ['value' => 3, 'label' => 'Three'],
        ])])
        ->records([['_key' => '1', 'level' => 3]]);

    // A wire value arrives as the string "3" where the declared option is the
    // integer 3; rejecting that is a false negative, not a security win. What is returned is
    // the declared value, so the write keeps the option's own type.
    expect($table->validateEdit('level', '3', ['_key' => '1', 'level' => 3]))->toBe(3);
});

it('refuses clearing a select whose placeholder is not selectable', function (): void {
    $table = Table::make('t')
        ->columns([
            SelectColumn::make('status')->updateStateUsing('/cell')
                ->options(['todo' => 'To do'])->selectablePlaceholder(false),
        ])
        ->records([['_key' => '1', 'status' => 'todo']]);

    expect(fn () => $table->validateEdit('status', null, ['_key' => '1', 'status' => 'todo']))->toThrow(ValidationException::class);
});

it('runs the column rules and reports them through the standard error bag', function (): void {
    try {
        editableTasksFixtureTable()->validateEdit('estimate', 'not-a-number', editableTasksRow());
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

/**
 * A table whose one editable column carries whichever hooks the test declares.
 * The hooks write into $seen by reference, which is how each test reads what its
 * closure was actually handed rather than asserting that it merely ran.
 *
 * @param  array<string, mixed>  $seen
 */
function hookedTasksTable(?Closure $before, ?Closure $after): Table
{
    return Table::make('tasks')
        ->columns([
            SelectColumn::make('status')
                ->updateStateUsing('/cell')
                ->options(['todo' => 'To do', 'doing' => 'Doing'])
                ->beforeStateUpdated($before)
                ->afterStateUpdated($after),
        ])
        ->records([['_key' => '1', 'status' => 'todo']]);
}

/** @return array<string, mixed> */
function hookedTasksRow(): array
{
    return ['_key' => '1', 'status' => 'todo'];
}

it('fires the before-hook at the tail of validateEdit with the state, the record, and the column', function (): void {
    $seen = [];

    $table = hookedTasksTable(function (mixed $state, mixed $record, Column $column) use (&$seen): void {
        $seen = ['state' => $state, 'record' => $record, 'column' => $column->key];
    }, null);

    expect($table->validateEdit('status', 'doing', hookedTasksRow()))->toBe('doing')
        ->and($seen['state'])->toBe('doing')
        ->and($seen['record'])->toBe(hookedTasksRow())
        ->and($seen['column'])->toBe('status');
});

it('shows the before-hook the record as it stands before the write, which is where the old value lives', function (): void {
    // v5 injects no $old on a column hook and neither does this. It does not need to: the hook
    // runs before the application writes, so the row still holds the previous value.
    $old = null;

    $table = hookedTasksTable(function (mixed $record) use (&$old): void {
        $old = $record['status'];
    }, null);

    $table->validateEdit('status', 'doing', hookedTasksRow());

    expect($old)->toBe('todo');
});

it('lets the before-hook veto the write by throwing, where v5 discards its hook return', function (): void {
    $table = hookedTasksTable(function (mixed $state): void {
        if ($state === 'doing') {
            throw ValidationException::withMessages(['status' => ['Not yet.']]);
        }
    }, null);

    try {
        $table->validateEdit('status', 'doing', hookedTasksRow());
        $this->fail('Expected the hook to refuse the write.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['status' => ['Not yet.']]);
    }
});

it('never reaches the before-hook for an edit the security gate already refused', function (): void {
    // The suppression half. Its positive control is the test above, which fires
    // the same hook on the same table for a value the gate accepts.
    $ran = false;

    $table = hookedTasksTable(function () use (&$ran): void {
        $ran = true;
    }, null);

    expect(fn () => $table->validateEdit('status', 'deleted', hookedTasksRow()))
        ->toThrow(ValidationException::class)
        ->and($ran)->toBeFalse();
});

it('fires the after-hook from completeEdit with the written value and record', function (): void {
    $seen = [];

    $table = hookedTasksTable(null, function (mixed $state, mixed $record, Column $column) use (&$seen): void {
        $seen = ['state' => $state, 'record' => $record, 'column' => $column->key];
    });

    $table->completeEdit('status', 'doing', ['_key' => '1', 'status' => 'doing']);

    expect($seen['state'])->toBe('doing')
        ->and($seen['record'])->toBe(['_key' => '1', 'status' => 'doing'])
        ->and($seen['column'])->toBe('status');
});

it('does not catch a throwing after-hook, because the write has already happened', function (): void {
    $table = hookedTasksTable(null, function (): void {
        throw new RuntimeException('the hook blew up');
    });

    expect(fn () => $table->completeEdit('status', 'doing', hookedTasksRow()))
        ->toThrow(RuntimeException::class, 'the hook blew up');
});

it('refuses a completeEdit naming a column the table never made editable, loudly', function (): void {
    // validateEdit() refuses the same name as TRAFFIC, through the error bag.
    // Here the name has already survived that gate, so a mismatch is the handler
    // passing something it did not validate: a wiring bug, and loud.
    $table = editableTasksFixtureTable();

    expect(fn () => $table->completeEdit('title', 'x', editableTasksRow()))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $table->completeEdit('password', 'x', editableTasksRow()))
        ->toThrow(InvalidArgumentException::class);
});

it('treats an undeclared hook as a no-op on both sides', function (): void {
    $table = editableTasksFixtureTable();

    expect($table->validateEdit('status', 'doing', editableTasksRow()))->toBe('doing');

    // Anything it throws fails the test on its own.
    $table->completeEdit('status', 'doing', editableTasksRow());
});

it('replaces a previously declared hook rather than appending, and clears on null', function (): void {
    // v5's COLUMN hook is a single ?Closure the setter assigns, unlike v5's FIELD
    // hook, which appends to an array. Field::afterStateUpdated() ports the
    // appending one; this ports the replacing one.
    $ran = [];

    $column = SelectColumn::make('status')
        ->updateStateUsing('/cell')
        ->options(['todo' => 'To do', 'doing' => 'Doing'])
        ->beforeStateUpdated(function () use (&$ran): void {
            $ran[] = 'first';
        })
        ->beforeStateUpdated(function () use (&$ran): void {
            $ran[] = 'second';
        });

    $table = Table::make('t')->columns([$column])->records([hookedTasksRow()]);
    $table->validateEdit('status', 'doing', hookedTasksRow());

    expect($ran)->toBe(['second']);

    $column->beforeStateUpdated(null);
    $table->validateEdit('status', 'doing', hookedTasksRow());

    expect($ran)->toBe(['second']);
});

it('refuses a hook on a column with no endpoint, at serialization, in either chaining order', function (): void {
    // The hook could never fire: only the edit path calls one, and only an endpoint opens that
    // path. An inert setter is refused by name, at serialization because the pair is not knowable
    // until both calls have been made.
    expect(fn (): array => ToggleColumn::make('done')->beforeStateUpdated(fn () => null)->toArray())
        ->toThrow(InvalidArgumentException::class)
        ->and(fn (): array => ToggleColumn::make('done')->afterStateUpdated(fn () => null)->toArray())
        ->toThrow(InvalidArgumentException::class);

    // The positive control: the same hook on the same column serializes cleanly
    // once an endpoint exists, whichever order the two were chained in.
    expect(ToggleColumn::make('done')->beforeStateUpdated(fn () => null)->updateStateUsing('/cell')->toArray())
        ->toHaveKey('editable')
        ->and(ToggleColumn::make('done')->updateStateUsing('/cell')->afterStateUpdated(fn () => null)->toArray())
        ->toHaveKey('editable');
});

it('keeps both hooks off the wire entirely', function (): void {
    $wire = editableColumnWire(
        ToggleColumn::make('done')
            ->updateStateUsing('/cell')
            ->beforeStateUpdated(fn () => null)
            ->afterStateUpdated(fn () => null),
    );

    expect($wire['editable'])->toBe(['url' => '/cell'])
        ->and(json_encode($wire))->not->toContain('StateUpdated');
});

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
    // An undecorated cell stays a scalar.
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
        // A non-text display column stays eligible: an image inside an anchor is valid HTML, and
        // the text-first anchor falls back to it.
        ->and(ImageColumn::make('avatar')->isRecordLinkEligible())->toBeTrue();
});

it('runs the copyable disqualifier from the base for every column type', function (): void {
    // The copyable rule lives on the shared display concern, so the base asks it of every column.
    // These types never declared a guard: they answer false and are untouched, the positive
    // control that the rule stays additive.
    expect(TextColumn::make('plain')->isRecordLinkEligible())->toBeTrue()
        ->and(ImageColumn::make('avatar')->isRecordLinkEligible())->toBeTrue()
        ->and(IconColumn::make('done')->isRecordLinkEligible())->toBeTrue()
        // ...and none of them refuses a url(), because the copyable half of the
        // shared guard cannot fire for a type that is not a copy target.
        ->and(TextColumn::make('t')->url('/d')->hasCellUrl())->toBeTrue()
        ->and(ImageColumn::make('a')->url('/d')->hasCellUrl())->toBeTrue()
        ->and(IconColumn::make('i')->url('/d')->hasCellUrl())->toBeTrue();
});

/**
 * Two rows whose allowed sets do not overlap, which is what makes every
 * assertion below non-degenerate: a check that ignored the record would still
 * pass against a table whose rows all offered the same thing.
 */
function transitionTable(): Table
{
    return Table::make('projects')
        ->columns([
            SelectColumn::make('status')
                ->updateStateUsing('/cell')
                ->options(fn (mixed $record): array => match ($record['status']) {
                    'planned' => ['planned' => 'Planned', 'active' => 'Active'],
                    'active' => ['active' => 'Active', 'done' => 'Done'],
                    default => ['done' => 'Done'],
                }),
        ])
        ->records([
            ['_key' => '1', 'status' => 'planned'],
            ['_key' => '2', 'status' => 'active'],
        ]);
}

it('carries a per-row option list on the cell rather than the column', function (): void {
    $wire = transitionTable()->toNode();
    $column = $wire['props']['columns'][0];
    $rows = $wire['props']['rows'];

    expect($column['optionsPerRecord'])->toBeTrue()
        ->and($column)->not->toHaveKey('options')
        ->and($rows[0]['status']['options'])->toBe([
            ['value' => 'planned', 'label' => 'Planned'],
            ['value' => 'active', 'label' => 'Active'],
        ])
        ->and($rows[1]['status']['options'])->toBe([
            ['value' => 'active', 'label' => 'Active'],
            ['value' => 'done', 'label' => 'Done'],
        ]);
});

it('keeps a table-wide array source on the column, unchanged', function (): void {
    // The positive control for the split: a shipped static column moves nowhere.
    $wire = editableColumnWire(SelectColumn::make('s')->options(['a' => 'A']));

    expect($wire['options'])->toBe([['value' => 'a', 'label' => 'A']])
        ->and($wire)->not->toHaveKey('optionsPerRecord')
        ->and(SelectColumn::make('s')->options(['a' => 'A'])->serializeCell('a', ['x' => 1]))
        ->toBe(['value' => 'a']);
});

it('refuses a value that belongs to another row', function (): void {
    // done is a real declared option of this column, offered to the row below; it is refused
    // here because this row does not offer it.
    $table = transitionTable();

    expect(fn () => $table->validateEdit('status', 'done', ['_key' => '1', 'status' => 'planned']))
        ->toThrow(ValidationException::class)
        ->and($table->validateEdit('status', 'active', ['_key' => '1', 'status' => 'planned']))
        ->toBe('active')
        // ...and the same value the first row was refused is accepted for the row
        // that does offer it, which is what makes the refusal per-row rather than
        // a narrower table-wide list.
        ->and($table->validateEdit('status', 'done', ['_key' => '2', 'status' => 'active']))
        ->toBe('done');
});

it('refuses to validate a per-row column with no record', function (): void {
    // A wiring bug, not traffic: an InvalidArgumentException rather than a
    // ValidationException, because silently falling back to a table-wide list is
    // the hole this vertical closes.
    expect(fn () => transitionTable()->validateEdit('status', 'done', null))
        ->toThrow(InvalidArgumentException::class, 'resolves its options per row');
});

it('serves the row own options through the table accessor, filtered by label', function (): void {
    $table = transitionTable();

    expect($table->editOptions('status', ['_key' => '2', 'status' => 'active']))
        ->toBe([
            ['value' => 'active', 'label' => 'Active'],
            ['value' => 'done', 'label' => 'Done'],
        ])
        // Label, case-insensitively, which is what the renderer filters on.
        ->and($table->editOptions('status', ['_key' => '2', 'status' => 'active'], 'DON'))
        ->toBe([['value' => 'done', 'label' => 'Done']])
        ->and($table->editOptions('status', ['_key' => '2', 'status' => 'active'], 'zzz'))
        ->toBe([]);
});

it('refuses to serve options for a column the table does not declare editable', function (): void {
    $table = Table::make('t')
        ->columns([
            TextColumn::make('title'),
            SelectColumn::make('status')->options(['a' => 'A']),
        ])
        ->records([['_key' => '1', 'title' => 'x', 'status' => 'a']]);

    expect(fn () => $table->editOptions('title', ['_key' => '1']))
        ->toThrow(InvalidArgumentException::class, 'no editable select column')
        // Declared, a select, but never made writable: refused identically.
        ->and(fn () => $table->editOptions('status', ['_key' => '1']))
        ->toThrow(InvalidArgumentException::class, 'no editable select column');
});

it('embeds nothing but the current pair under the lazy mode', function (): void {
    $table = Table::make('projects')
        ->columns([
            SelectColumn::make('owner_id')
                ->updateStateUsing('/cell')
                ->options(fn (mixed $record): array => [['value' => $record['owner_id'], 'label' => 'Ada']])
                ->optionsUrl('/projects/{key}/owner-options'),
        ])
        ->records([['_key' => '7', 'owner_id' => 3]]);

    $wire = $table->toNode();
    $column = $wire['props']['columns'][0];

    expect($column['optionsUrl'])->toBe('/projects/{key}/owner-options')
        ->and($column['optionsPerRecord'])->toBeTrue()
        ->and($column)->not->toHaveKey('options')
        // The edit-value guarantee at cell scale: the pair for the value this row holds, and
        // nothing else, so the label renders with no fetch while the list costs a request only
        // when opened.
        ->and($wire['props']['rows'][0]['owner_id'])->toBe([
            'value' => 3,
            'selectedOptions' => [['value' => 3, 'label' => 'Ada']],
        ])
        ->and($wire['props']['rows'][0]['owner_id'])->not->toHaveKey('options');
});

it('resolves the current label through getOptionLabelUsing, and falls back to the source', function (): void {
    $resolverCalls = 0;
    $sourceCalls = 0;

    $resolved = SelectColumn::make('owner_id')
        ->updateStateUsing('/cell')
        ->options(function (mixed $record) use (&$sourceCalls): array {
            $sourceCalls++;

            return [['value' => 3, 'label' => 'From the source']];
        })
        ->optionsUrl('/p/{key}/o')
        ->getOptionLabelUsing(function (mixed $state) use (&$resolverCalls): string {
            $resolverCalls++;

            return "Owner {$state}";
        });

    $fallback = SelectColumn::make('owner_id')
        ->updateStateUsing('/cell')
        ->options(fn (mixed $record): array => [['value' => 3, 'label' => 'From the source']])
        ->optionsUrl('/p/{key}/o');

    expect($resolved->serializeCell(3, ['owner_id' => 3]))
        ->toBe(['value' => 3, 'selectedOptions' => [['value' => 3, 'label' => 'Owner 3']]])
        ->and($resolverCalls)->toBe(1)
        // The resolver exists to avoid resolving the whole source for one label,
        // so the source must not have run at all.
        ->and($sourceCalls)->toBe(0)
        ->and($fallback->serializeCell(3, ['owner_id' => 3]))
        ->toBe(['value' => 3, 'selectedOptions' => [['value' => 3, 'label' => 'From the source']]])
        // An empty value names nothing, and an unresolvable one is omitted
        // honestly rather than guessed at.
        ->and($fallback->serializeCell(null, ['owner_id' => null]))->toBe(['value' => null])
        ->and($fallback->serializeCell(99, ['owner_id' => 99]))->toBe(['value' => 99]);
});

it('refuses a lazy url the server could not answer from a declaration', function (): void {
    $lazy = static fn (SelectColumn $column): Table => Table::make('t')
        ->columns([$column->updateStateUsing('/cell')])
        ->records([['_key' => '1', 'status' => 'a']]);

    expect(fn () => $lazy(SelectColumn::make('status')->optionsUrl('/o/{key}'))->toNode())
        ->toThrow(InvalidArgumentException::class, 'with no options() source')
        // A table-wide array already ships once for the whole table, so a
        // per-row fetch of it costs a request and saves nothing.
        ->and(fn () => $lazy(SelectColumn::make('status')->options(['a' => 'A'])->optionsUrl('/o/{key}'))->toNode())
        ->toThrow(InvalidArgumentException::class, 'table-wide options() array')
        // No {key}: every row would ask for the same options.
        ->and(fn () => $lazy(
            SelectColumn::make('status')->options(fn (mixed $record): array => ['a' => 'A'])->optionsUrl('/options'),
        )->toNode())
        ->toThrow(InvalidArgumentException::class, 'carries no {key} placeholder')
        // Resolved to a non-string.
        ->and(fn () => $lazy(
            SelectColumn::make('status')->options(fn (mixed $record): array => ['a' => 'A'])->optionsUrl(fn (): int => 7),
        )->toNode())
        ->toThrow(InvalidArgumentException::class, 'other than a non-empty string');
});

it('rejects a placeholder other than {key} in an options url, at declaration', function (): void {
    expect(fn () => SelectColumn::make('s')->optionsUrl('/teams/{team}/options'))
        ->toThrow(InvalidArgumentException::class, '{team}');
});

it('emits the per-row option chrome only for a table that has one', function (): void {
    $perRow = transitionTable()->toNode()['props']['translations'];
    $tableWide = Table::make('t')
        ->columns([SelectColumn::make('s')->updateStateUsing('/cell')->options(['a' => 'A'])])
        ->records([['_key' => '1', 's' => 'a']])
        ->toNode()['props']['translations'];

    expect($perRow['editOptionsLoading'])->toBe('Loading…')
        ->and($perRow['editOptionsEmpty'])->toBe('No options')
        // The positive control sits beside it: the same table still emits the
        // editable chrome it always did, so this is a narrower gate rather than a
        // broken one.
        ->and($tableWide['editCell'])->toBe(':label for :record')
        ->and($tableWide)->not->toHaveKey('editOptionsLoading')
        ->and($tableWide)->not->toHaveKey('editOptionsEmpty');
});

it('lets one row offer nothing while its neighbour offers choices', function (): void {
    // A per-row list may legitimately be empty, unlike a table-wide one, which is
    // refused at serialization. The chrome above is what names that state.
    $table = Table::make('t')
        ->columns([
            SelectColumn::make('status')
                ->updateStateUsing('/cell')
                ->options(fn (mixed $record): array => $record['locked'] ? [] : ['a' => 'A']),
        ])
        ->records([
            ['_key' => '1', 'status' => 'a', 'locked' => false],
            ['_key' => '2', 'status' => 'a', 'locked' => true],
        ]);

    $rows = $table->toNode()['props']['rows'];

    expect($rows[0]['status']['options'])->toBe([['value' => 'a', 'label' => 'A']])
        ->and($rows[1]['status']['options'])->toBe([])
        // ...and a row that offers nothing accepts nothing.
        ->and(fn () => $table->validateEdit('status', 'a', ['_key' => '2', 'status' => 'a', 'locked' => true]))
        ->toThrow(ValidationException::class);
});

// The create-option surface on a cell, beyond v5.

it('serializes the create-option modal with its fields on the column', function (): void {
    $wire = editableColumnWire(
        SelectColumn::make('owner_id')
            ->updateStateUsing('/cell')
            ->options(fn (mixed $record): array => ['1' => 'Ada'])
            ->createOptionForm([TextInput::make('name')->label('Name')])
            ->createOptionUrl('/tasks/{key}/owners'),
    );

    expect($wire['createOption'])->toBe([
        'url' => '/tasks/{key}/owners',
        'label' => 'Create',
        'heading' => 'Create',
        // The fields ride the object rather than a slot: a Column is not a
        // Component and has none.
        'fields' => [
            ['type' => 'text-input', 'props' => ['name' => 'name', 'label' => 'Name']],
        ],
    ]);
});

it('takes an overridden create-option heading and keeps the label', function (): void {
    $wire = editableColumnWire(
        SelectColumn::make('owner_id')
            ->updateStateUsing('/cell')
            ->options(['a' => 'A'])
            ->createOptionForm([TextInput::make('name')])
            ->createOptionUrl('/owners')
            ->createOptionModalHeading('New owner'),
    );

    expect($wire['createOption']['heading'])->toBe('New owner')
        ->and($wire['createOption']['label'])->toBe('Create');
});

it('omits the create-option object when the column declares none', function (): void {
    expect(editableColumnWire(SelectColumn::make('s')->options(['a' => 'A'])))
        ->not->toHaveKey('createOption');
});

it('refuses create-option chrome that describes a modal which cannot open', function (): void {
    $column = static fn (): SelectColumn => SelectColumn::make('s')->updateStateUsing('/cell')->options(['a' => 'A']);

    expect(fn () => editableColumnWire($column()->createOptionUrl('/owners')))
        ->toThrow(InvalidArgumentException::class, 'without createOptionForm()')
        ->and(fn () => editableColumnWire($column()->createOptionModalHeading('New')))
        ->toThrow(InvalidArgumentException::class, 'without createOptionForm()')
        // ...and a form with nowhere to submit.
        ->and(fn () => editableColumnWire($column()->createOptionForm([TextInput::make('name')])))
        ->toThrow(InvalidArgumentException::class, 'without createOptionUrl()')
        // An empty form is refused where it is written.
        ->and(fn () => $column()->createOptionForm([]))
        ->toThrow(InvalidArgumentException::class, 'no fields')
        // A create url obeys the same row placeholder rule as every other column
        // url, so a stray token is refused at declaration.
        ->and(fn () => $column()->createOptionUrl('/teams/{team}/owners'))
        ->toThrow(InvalidArgumentException::class, '{team}');
});

/**
 * Two things, together, for one reason: the column alone would add the affordance and leave native
 * form participation missing on both boolean controls, because neither Oriel primitive is a native
 * input.
 */
describe('CheckboxColumn and the editable name (ADR-0094)', function (): void {
    it('is the toggle column in every respect but the type it draws', function (): void {
        $checkbox = CheckboxColumn::make('done')->updateStateUsing('/cell', 'patch');
        $toggle = ToggleColumn::make('done')->updateStateUsing('/cell', 'patch');

        // Same endpoint block, same cell shape, different type. That equality is
        // the capability argument the refusal rested on, kept as an assertion so
        // a later divergence has to be deliberate.
        expect($checkbox->toArray()['editable'])->toBe($toggle->toArray()['editable'])
            ->and($checkbox->serializeCell(1))->toBe($toggle->serializeCell(1))
            ->and($checkbox->toArray()['type'])->toBe('checkbox')
            ->and($toggle->toArray()['type'])->toBe('toggle');
    });

    it('casts its cell to a real boolean, as the toggle does', function (): void {
        expect(CheckboxColumn::make('done')->serializeCell(1))->toBe(['value' => true])
            ->and(CheckboxColumn::make('done')->serializeCell(null))->toBe(['value' => false]);
    });

    it('carries a name on both boolean controls, and omits it on neither by default', function (): void {
        expect(CheckboxColumn::make('done')->updateStateUsing('/cell')->name('done')->toArray()['editable'])
            ->toBe(['url' => '/cell', 'name' => 'done'])
            ->and(ToggleColumn::make('done')->updateStateUsing('/cell')->name('done')->toArray()['editable'])
            ->toBe(['url' => '/cell', 'name' => 'done'])
            ->and(CheckboxColumn::make('done')->updateStateUsing('/cell')->toArray()['editable'])
            ->not->toHaveKey('name');
    });

    it('refuses an empty name, which is the one value that could not participate', function (): void {
        expect(fn () => CheckboxColumn::make('done')->name(''))
            ->toThrow(InvalidArgumentException::class, 'cannot take part in a form submission');
    });

    it('refuses a non boolean or blank post on a toggle and a checkbox, whatever their rules say', function (): void {
        $row = ['_key' => '1', 'done' => false];

        foreach ([ToggleColumn::make('done'), CheckboxColumn::make('done'), ToggleColumn::make('done')->rules([]), CheckboxColumn::make('done')->rules([])] as $column) {
            $table = Table::make('tasks')->columns([$column->updateStateUsing('/cell')])->records([$row]);

            foreach ([null, '', ' ', [], ['x']] as $value) {
                expect(fn () => $table->validateEdit('done', $value, $row))->toThrow(ValidationException::class, 'The Done is missing or not valid.');
            }

            expect($table->validateEdit('done', false, $row))->toBeFalse();
        }

        foreach ([ToggleColumn::make('done'), CheckboxColumn::make('done')] as $column) {
            $table = Table::make('tasks')->columns([$column->updateStateUsing('/cell')])->records([$row]);

            foreach (['maybe', 2, ['x']] as $value) {
                expect(fn () => $table->validateEdit('done', $value, $row))->toThrow(ValidationException::class);
            }

            expect($table->validateEdit('done', true, $row))->toBeTrue();
        }
    });

    it('validates through the same table boundary the toggle does', function (): void {
        $row = ['_key' => '1', 'done' => false];
        $table = Table::make('tasks')
            ->columns([CheckboxColumn::make('done')->updateStateUsing('/cell')])
            ->records([$row]);

        expect($table->validateEdit('done', true, $row))->toBeTrue();

        expect(fn () => $table->validateEdit('done', 'maybe', $row))
            ->toThrow(ValidationException::class);
    });
});

// The searchable cell, as in v5.

it('marks a searchable column and leaves every other one alone', function (): void {
    $table = Table::make('t')
        ->columns([
            SelectColumn::make('searchable')
                ->updateStateUsing('/cell')
                ->searchableOptions()
                ->options(['a' => 'A']),
            SelectColumn::make('plain')
                ->updateStateUsing('/cell')
                ->options(['a' => 'A']),
        ])
        ->records([['_key' => '1', 'searchable' => 'a', 'plain' => 'a']]);

    $columns = $table->toNode()['props']['columns'];

    // The flag is positive-only: an absent key is what "not searchable" means on
    // the wire, and the second column is the positive control that proves the
    // first key is being read rather than merely missing everywhere.
    expect($columns[0]['searchableOptions'])->toBeTrue()
        ->and($columns[1])->not->toHaveKey('searchableOptions');
});

it('carries only a debounce that departs from v5 own default', function (): void {
    $column = fn (?int $debounce): array => Table::make('t')
        ->columns([
            (function () use ($debounce): SelectColumn {
                $column = SelectColumn::make('s')->updateStateUsing('/cell')->searchableOptions()->options(['a' => 'A']);

                return $debounce === null ? $column : $column->optionsSearchDebounce($debounce);
            })(),
        ])
        ->records([['_key' => '1', 's' => 'a']])
        ->toNode()['props']['columns'][0];

    // v5's own default is 1000ms, so writing it down changes nothing and must not
    // reach the wire; a departure from it must.
    expect($column(250)['optionsSearchDebounce'])->toBe(250)
        ->and($column(1000))->not->toHaveKey('optionsSearchDebounce')
        ->and($column(null))->not->toHaveKey('optionsSearchDebounce');
});

it('refuses a debounce with no search box to type into', function (): void {
    expect(fn (): array => Table::make('t')
        ->columns([
            SelectColumn::make('s')
                ->updateStateUsing('/cell')
                ->optionsSearchDebounce(250)
                ->options(['a' => 'A']),
        ])
        ->records([['_key' => '1', 's' => 'a']])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'optionsSearchDebounce() without searchableOptions()');
});

it('emits the no-results word only for a table that can reach that state', function (): void {
    $searchable = Table::make('t')
        ->columns([SelectColumn::make('s')->updateStateUsing('/cell')->searchableOptions()->options(['a' => 'A'])])
        ->records([['_key' => '1', 's' => 'a']])
        ->toNode()['props']['translations'];

    $plain = Table::make('t')
        ->columns([SelectColumn::make('s')->updateStateUsing('/cell')->options(['a' => 'A'])])
        ->records([['_key' => '1', 's' => 'a']])
        ->toNode()['props']['translations'];

    // A listbox cannot be filtered, so it can never reach "nothing matches" and
    // emits no word for it. The positive control is the editable chrome the same
    // table still carries, which is what makes this a gate rather than a hole.
    expect($searchable['editOptionsNoResults'])->toBe('No results found')
        ->and($plain['editCell'])->toBe(':label for :record')
        ->and($plain)->not->toHaveKey('editOptionsNoResults');
});

it('answers a searchable cell own route from the declaration the whitelist uses', function (): void {
    $table = Table::make('t')
        ->columns([
            SelectColumn::make('owner_id')
                ->updateStateUsing('/cell')
                ->searchableOptions()
                ->options(fn (mixed $record): array => [
                    ['value' => 1, 'label' => 'Ada Lovelace'],
                    ['value' => 2, 'label' => 'Grace Hopper'],
                    ['value' => 3, 'label' => 'Katherine Johnson'],
                ])
                ->optionsUrl('/rows/{key}/owner-options'),
        ])
        ->records([['_key' => '1', 'owner_id' => 1]]);

    $record = ['_key' => '1', 'owner_id' => 1];

    // Pins that the route a searchable cell types into narrows the SAME declaration
    // validateEdit() re-runs, rather than a second list that could drift.
    expect($table->editOptions('owner_id', $record, 'gr'))
        ->toBe([['value' => 2, 'label' => 'Grace Hopper']])
        ->and($table->editOptions('owner_id', $record, 'LOVELACE'))
        ->toBe([['value' => 1, 'label' => 'Ada Lovelace']])
        // The positive control: an empty term is still the whole list, so the
        // narrowing above is the term working rather than the source failing.
        ->and($table->editOptions('owner_id', $record, ''))
        ->toHaveCount(3);

    // And the boundary is unmoved by the presentation: a value the search would
    // have shown is still checked against the row's own declaration.
    expect($table->validateEdit('owner_id', 2, $record))->toBe(2);
});
