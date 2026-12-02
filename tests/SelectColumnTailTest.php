<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Tests\Fixtures\FixtureProject;
use Oriel\Oriel\Tests\Fixtures\FixtureTask;

/** @param  list<array<string, mixed>>  $records */
function tailTable(SelectColumn $column, array $records = [['_key' => '1', 'status' => 'todo']]): Table
{
    return Table::make('tasks')->columns([TextColumn::make('title'), $column])->records($records);
}

/** @return array<string, mixed> */
function tailColumnWire(Table $table, string $key = 'status'): array
{
    $props = $table->toNode()['props'];

    foreach ($props['columns'] as $column) {
        if ($column['key'] === $key) {
            return $column;
        }
    }

    throw new RuntimeException("No column {$key}.");
}

/** @return array<string, mixed> */
function tailRows(Table $table): array
{
    return $table->toNode()['props']['rows'];
}

function statusColumn(): SelectColumn
{
    return SelectColumn::make('status')
        ->options(['todo' => 'To do', 'doing' => 'Doing', 'done' => 'Done'])
        ->updateStateUsing('/tasks/{key}/cell', 'patch');
}

/** A relation whose own definition carries an orWhere. */
class SelectTailTask extends FixtureTask
{
    /** @return BelongsTo<FixtureProject, $this> */
    public function openProject(): BelongsTo
    {
        return $this->belongsTo(FixtureProject::class, 'project_id')->where('archived', false)->orWhere('name', 'Bravo');
    }
}

/** @param  Builder<FixtureTask>|null  $query */
function relationshipTable(SelectColumn $column, ?Builder $query = null): Table
{
    return Table::make('tasks')
        ->query($query ?? FixtureTask::query())
        ->columns([TextColumn::make('title'), $column]);
}

function projectColumn(): SelectColumn
{
    return SelectColumn::make('project_id')->updateStateUsing('/tasks/{key}/cell', 'patch');
}

it('marks a disabled option on the pair, and leaves the others bare', function (): void {
    $wire = tailColumnWire(tailTable(statusColumn()->disableOptionWhen(true, merge: false)->disableOptionWhen(false)));

    expect($wire['options'])->toBe([
        ['value' => 'todo', 'label' => 'To do'],
        ['value' => 'doing', 'label' => 'Doing'],
        ['value' => 'done', 'label' => 'Done'],
    ]);

    $disabledAll = tailColumnWire(tailTable(statusColumn()->disableOptionWhen(true)));

    expect(array_column($disabledAll['options'], 'disabled'))->toBe([true, true, true]);
});

it('hands the disable closure the label, the value and the row, per row', function (): void {
    $seen = [];

    $table = tailTable(
        statusColumn()->disableOptionWhen(function (string $value, string $label, array $record) use (&$seen): bool {
            $seen[] = [$value, $label, $record['_key']];

            return $value === 'done' && $record['locked'];
        }),
        [
            ['_key' => '1', 'status' => 'todo', 'locked' => true],
            ['_key' => '2', 'status' => 'done', 'locked' => false],
        ],
    );

    $wire = tailColumnWire($table);
    $rows = tailRows($table);

    // A closure can read the row, so the list rides the cell, as v5's hasDynamicOptions() says.
    expect($wire)->toHaveKey('optionsPerRecord', true)->not->toHaveKey('options')
        ->and($rows[0]['status']['options'][2])->toBe(['value' => 'done', 'label' => 'Done', 'disabled' => true])
        ->and($rows[1]['status']['options'][2])->toBe(['value' => 'done', 'label' => 'Done'])
        ->and($seen)->toContain(['done', 'Done', '1'])->toContain(['todo', 'To do', '2']);
});

it('merges disable conditions when asked, and replaces them otherwise', function (): void {
    $merged = statusColumn()
        ->disableOptionWhen(fn (string $value): bool => $value === 'todo')
        ->disableOptionWhen(fn (string $value): bool => $value === 'done', merge: true);

    $replaced = statusColumn()
        ->disableOptionWhen(fn (string $value): bool => $value === 'todo')
        ->disableOptionWhen(fn (string $value): bool => $value === 'done');

    $record = ['_key' => '1', 'status' => 'doing'];

    expect(array_column(tailRows(tailTable($merged, [$record]))[0]['status']['options'], 'disabled', 'value'))->toBe(['todo' => true, 'done' => true])
        ->and(array_column(tailRows(tailTable($replaced, [$record]))[0]['status']['options'], 'disabled', 'value'))->toBe(['done' => true]);
});

it('refuses a disabled option on write, and accepts an enabled one beside it', function (): void {
    $table = tailTable(statusColumn()->disableOptionWhen(fn (string $value): bool => $value === 'done'));
    $record = ['_key' => '1', 'status' => 'todo'];

    expect(fn () => $table->validateEdit('status', 'done', $record))->toThrow(ValidationException::class)
        ->and($table->validateEdit('status', 'doing', $record))->toBe('doing');
});

it('lists only the enabled values in optionValues()', function (): void {
    $column = statusColumn()->disableOptionWhen(fn (string $value): bool => $value === 'done');

    $record = ['_key' => '1', 'status' => 'todo'];

    expect($column->optionValues($record))->not->toContain('done')->and($column->optionValues($record))->toContain('todo');
});

it('keeps a held value that is now disabled on display, and refuses only writing it', function (): void {
    $table = tailTable(
        statusColumn()->disableOptionWhen(fn (string $value): bool => $value === 'done'),
        [['_key' => '1', 'status' => 'done']],
    );

    $cell = tailRows($table)[0]['status'];

    expect($cell['value'])->toBe('done')
        ->and($cell['options'])->toContain(['value' => 'done', 'label' => 'Done', 'disabled' => true])
        ->and(fn () => $table->validateEdit('status', 'done', ['_key' => '1', 'status' => 'done']))->toThrow(ValidationException::class)
        ->and($table->validateEdit('status', 'todo', ['_key' => '1', 'status' => 'done']))->toBe('todo');
});

it('serves disabled flags through the lazy options route the whitelist reads', function (): void {
    $table = tailTable(
        SelectColumn::make('status')
            ->options(fn (array $record): array => ['todo' => 'To do', 'done' => 'Done'])
            ->disableOptionWhen(fn (string $value): bool => $value === 'done')
            ->optionsUrl('/tasks/{key}/status-options')
            ->updateStateUsing('/tasks/{key}/cell', 'patch'),
    );

    expect($table->editOptions('status', ['_key' => '1', 'status' => 'todo']))->toBe([
        ['value' => 'todo', 'label' => 'To do'],
        ['value' => 'done', 'label' => 'Done', 'disabled' => true],
    ]);
});

it('resolves a per-row source once across every row when remembered, and once per row otherwise', function (): void {
    $records = [
        ['_key' => '1', 'status' => 'todo'],
        ['_key' => '2', 'status' => 'doing'],
        ['_key' => '3', 'status' => 'done'],
    ];

    $calls = 0;
    $source = function () use (&$calls): array {
        $calls++;

        return ['todo' => 'To do', 'doing' => 'Doing', 'done' => 'Done'];
    };

    tailTable(SelectColumn::make('status')->options($source)->updateStateUsing('/c'), $records)->toNode();

    expect($calls)->toBe(3);

    $calls = 0;
    tailTable(SelectColumn::make('status')->options($source)->rememberOptions()->updateStateUsing('/c'), $records)->toNode();

    expect($calls)->toBe(1);
});

it('displays the remembered list, and still validates a per-row source against the row written', function (): void {
    $table = tailTable(
        SelectColumn::make('status')
            ->options(fn (array $record): array => [$record['status'] => ucfirst($record['status'])])
            ->rememberOptions()
            ->updateStateUsing('/c'),
        [['_key' => '1', 'status' => 'todo'], ['_key' => '2', 'status' => 'doing']],
    );

    $rows = tailRows($table);

    // The memo is a display cost only: row two shows row one's list, but on the same instance it
    // can neither write row one's option nor be refused its own.
    expect($rows[1]['status']['options'])->toBe([['value' => 'todo', 'label' => 'Todo']])
        ->and(fn () => $table->validateEdit('status', 'todo', ['_key' => '2', 'status' => 'doing']))->toThrow(ValidationException::class)
        ->and($table->validateEdit('status', 'doing', ['_key' => '2', 'status' => 'doing']))->toBe('doing');
});

it('accepts only a string or an int naming a declared option, and returns the declared value', function (): void {
    $table = tailTable(SelectColumn::make('status')->options([1 => 'One', 2 => 'Two'])->updateStateUsing('/c'));
    $record = ['_key' => '1', 'status' => 1];

    expect($table->validateEdit('status', '1', $record))->toBe(1)
        ->and($table->validateEdit('status', 2, $record))->toBe(2);

    foreach ([true, 1.0, '1.0', ' 1', '01'] as $forged) {
        expect(fn () => $table->validateEdit('status', $forged, $record))->toThrow(ValidationException::class);
    }
});

it('refuses an option whose label is not a scalar, such as v5\'s grouped encoding', function (): void {
    expect(fn () => tailColumnWire(tailTable(SelectColumn::make('status')->options(['Group' => ['a' => 'A']])->updateStateUsing('/c'))))
        ->toThrow(InvalidArgumentException::class, 'label');
});

it('wires a native control only when asked, and lets searchableOptions win as v5 does', function (): void {
    expect(tailColumnWire(tailTable(statusColumn())))->not->toHaveKey('native')
        ->and(tailColumnWire(tailTable(statusColumn()->native())))->toHaveKey('native', true)
        ->and(tailColumnWire(tailTable(statusColumn()->native()->searchableOptions())))->not->toHaveKey('native')
        ->and(tailColumnWire(tailTable(statusColumn()->native(fn (): bool => false))))->not->toHaveKey('native');
});

it('refuses a native control with a lazy list, a dropdown side or an opted-out wrap', function (): void {
    $lazy = SelectColumn::make('status')
        ->options(fn (array $record): array => ['todo' => 'To do'])
        ->optionsUrl('/tasks/{key}/status-options')
        ->native()
        ->updateStateUsing('/c');

    expect(fn () => tailColumnWire(tailTable($lazy)))->toThrow(InvalidArgumentException::class, 'native()')
        ->and(fn () => tailColumnWire(tailTable(statusColumn()->native()->position('top'))))->toThrow(InvalidArgumentException::class, 'position()')
        ->and(fn () => tailColumnWire(tailTable(statusColumn()->native()->wrapOptionLabels(false))))->toThrow(InvalidArgumentException::class, 'wrapOptionLabels(false)')
        ->and(fn () => tailColumnWire(tailTable(statusColumn()->native()->optionsLimit(2))))->toThrow(InvalidArgumentException::class, 'optionsLimit()');
});

it('wires the dropdown side only when set, and refuses a side v5 does not have', function (): void {
    expect(tailColumnWire(tailTable(statusColumn())))->not->toHaveKey('position')
        ->and(tailColumnWire(tailTable(statusColumn()->position('top'))))->toHaveKey('position', 'top')
        ->and(tailColumnWire(tailTable(statusColumn()->position(fn (): string => 'bottom'))))->toHaveKey('position', 'bottom')
        ->and(tailColumnWire(tailTable(statusColumn()->position('top')->position(null))))->not->toHaveKey('position')
        ->and(fn () => statusColumn()->position('left'))->toThrow(InvalidArgumentException::class, '"left"')
        ->and(fn () => tailColumnWire(tailTable(statusColumn()->position(fn (): string => 'start'))))->toThrow(InvalidArgumentException::class, '"start"');
});

it('wires wrapOptionLabels only when opted out, v5 defaulting to wrapping', function (): void {
    expect(tailColumnWire(tailTable(statusColumn())))->not->toHaveKey('wrapOptionLabels')
        ->and(tailColumnWire(tailTable(statusColumn()->wrapOptionLabels())))->not->toHaveKey('wrapOptionLabels')
        ->and(tailColumnWire(tailTable(statusColumn()->wrapOptionLabels(false))))->toHaveKey('wrapOptionLabels', false);
});

it('wires optionsLimit only when declared, and refuses a limit below one', function (): void {
    expect(tailColumnWire(tailTable(statusColumn())))->not->toHaveKey('optionsLimit')
        ->and(tailColumnWire(tailTable(statusColumn()->optionsLimit(2))))->toHaveKey('optionsLimit', 2)
        ->and(fn () => statusColumn()->optionsLimit(0))->toThrow(InvalidArgumentException::class, 'optionsLimit()')
        ->and(fn () => tailColumnWire(tailTable(statusColumn()->optionsLimit(fn (): int => -1))))->toThrow(InvalidArgumentException::class, 'optionsLimit()');
});

it('caps the options route at a declared limit, leaving the whitelist whole', function (): void {
    $table = tailTable(
        SelectColumn::make('status')
            ->options(fn (array $record): array => ['a' => 'Alpha', 'b' => 'Bravo', 'c' => 'Charlie'])
            ->optionsUrl('/tasks/{key}/status-options')
            ->optionsLimit(2)
            ->updateStateUsing('/c'),
    );
    $record = ['_key' => '1', 'status' => 'a'];

    expect($table->editOptions('status', $record))->toHaveCount(2)
        ->and($table->validateEdit('status', 'c', $record))->toBe('c');
});

it('wires each message string only when declared, as a plain string', function (): void {
    $lazy = SelectColumn::make('owner_id')
        ->options(fn (array $record): array => [1 => 'Ada'])
        ->optionsUrl('/tasks/{key}/owner-options')
        ->searchableOptions()
        ->updateStateUsing('/c');

    $bare = tailColumnWire(tailTable($lazy), 'owner_id');

    expect($bare)->not->toHaveKeys(['optionsLoadingMessage', 'noOptionsMessage', 'noOptionsSearchResultsMessage', 'optionsSearchingMessage']);

    $wire = tailColumnWire(tailTable(
        $lazy->optionsLoadingMessage('Fetching people…')
            ->noOptionsMessage('Nobody to pick')
            ->noOptionsSearchResultsMessage(fn (): string => 'Nobody matches')
            ->optionsSearchingMessage('Looking…'),
    ), 'owner_id');

    expect($wire)->toMatchArray([
        'optionsLoadingMessage' => 'Fetching people…',
        'noOptionsMessage' => 'Nobody to pick',
        'noOptionsSearchResultsMessage' => 'Nobody matches',
        'optionsSearchingMessage' => 'Looking…',
    ]);
});

it('refuses a message for a state the cell can never reach', function (): void {
    expect(fn () => tailColumnWire(tailTable(statusColumn()->optionsLoadingMessage('x'))))->toThrow(InvalidArgumentException::class, 'optionsLoadingMessage()')
        ->and(fn () => tailColumnWire(tailTable(statusColumn()->noOptionsMessage('x'))))->toThrow(InvalidArgumentException::class, 'noOptionsMessage()')
        ->and(fn () => tailColumnWire(tailTable(statusColumn()->noOptionsSearchResultsMessage('x'))))->toThrow(InvalidArgumentException::class, 'noOptionsSearchResultsMessage()')
        ->and(fn () => tailColumnWire(tailTable(statusColumn()->searchableOptions()->optionsSearchingMessage('x'))))->toThrow(InvalidArgumentException::class, 'optionsSearchingMessage()')
        // Positive control: the same searchable column carries the no-results string.
        ->and(tailColumnWire(tailTable(statusColumn()->searchableOptions()->noOptionsSearchResultsMessage('x'))))->toHaveKey('noOptionsSearchResultsMessage', 'x');
});

it('refuses a message closure that resolves to anything but a string', function (): void {
    expect(fn () => tailColumnWire(tailTable(statusColumn()->searchableOptions()->noOptionsSearchResultsMessage(fn (): int => 3))))
        ->toThrow(InvalidArgumentException::class, 'noOptionsSearchResultsMessage()');
});

describe('optionsRelationship', function (): void {
    beforeEach(function (): void {
        Schema::create('fixture_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('archived')->default(false);
        });

        Schema::create('fixture_tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->foreignId('project_id')->nullable();
        });

        FixtureProject::insert([
            ['name' => 'Charlie', 'archived' => false],
            ['name' => 'alpha', 'archived' => false],
            ['name' => 'Bravo', 'archived' => true],
        ]);

        FixtureTask::insert([
            ['title' => 'One', 'project_id' => 1],
            ['title' => 'Two', 'project_id' => 3],
        ]);
    });

    afterEach(function (): void {
        Schema::dropIfExists('fixture_tasks');
        Schema::dropIfExists('fixture_projects');
    });

    it('embeds the related records, ordered by the title attribute, keyed by the owner key', function (): void {
        $wire = tailColumnWire(relationshipTable(projectColumn()->optionsRelationship('project', 'name')), 'project_id');

        expect($wire['options'])->toBe([
            ['value' => 3, 'label' => 'Bravo'],
            ['value' => 1, 'label' => 'Charlie'],
            ['value' => 2, 'label' => 'alpha'],
        ])->and($wire)->not->toHaveKey('optionsPerRecord');
    });

    it('applies modifyQueryUsing to the offered and the accepted set alike', function (): void {
        $table = relationshipTable(projectColumn()->optionsRelationship(
            'project',
            'name',
            fn (Builder $query) => $query->where('archived', false),
        ));

        $task = FixtureTask::query()->findOrFail(1);

        expect(array_column(tailColumnWire($table, 'project_id')['options'], 'value'))->toBe([1, 2])
            ->and($table->validateEdit('project_id', 2, $task))->toBe(2)
            // The stored key, not the string the client posted.
            ->and($table->validateEdit('project_id', '2', $task))->toBe(2)
            // A real project, outside the scope: a forged foreign key is refused.
            ->and(fn () => $table->validateEdit('project_id', 3, $task))->toThrow(ValidationException::class)
            ->and(fn () => $table->validateEdit('project_id', 99, $task))->toThrow(ValidationException::class);
    });

    it('cannot be widened by an orWhere in the scope', function (): void {
        $table = relationshipTable(projectColumn()->optionsRelationship(
            'project',
            'name',
            fn (Builder $query) => $query->where('archived', false)->orWhere('name', 'Charlie'),
        ));

        expect(fn () => $table->validateEdit('project_id', 3, FixtureTask::query()->findOrFail(1)))->toThrow(ValidationException::class);
    });

    it('labels through getOptionLabelFromRecordUsing with the related record', function (): void {
        $table = relationshipTable(projectColumn()
            ->optionsRelationship('project')
            ->getOptionLabelFromRecordUsing(fn (FixtureProject $record): string => strtoupper($record->name)));

        expect(array_column(tailColumnWire($table, 'project_id')['options'], 'label'))->toContain('CHARLIE', 'ALPHA', 'BRAVO');
    });

    it('refuses a relationship with neither a title attribute nor a label closure', function (): void {
        expect(fn () => tailColumnWire(relationshipTable(projectColumn()->optionsRelationship('project')), 'project_id'))
            ->toThrow(InvalidArgumentException::class, 'getOptionLabelFromRecordUsing()');
    });

    it('refuses options() beside optionsRelationship()', function (): void {
        expect(fn () => tailColumnWire(relationshipTable(projectColumn()->options([1 => 'x'])->optionsRelationship('project', 'name')), 'project_id'))
            ->toThrow(InvalidArgumentException::class, 'mutually exclusive');
    });

    it('refuses a relation that is not a BelongsTo on the column\'s own foreign key', function (): void {
        $wrongKey = SelectColumn::make('owner_id')->updateStateUsing('/c')->optionsRelationship('project', 'name');

        expect(fn () => tailColumnWire(relationshipTable($wrongKey), 'owner_id'))->toThrow(InvalidArgumentException::class, 'project_id')
            ->and(fn () => tailColumnWire(relationshipTable(projectColumn()->optionsRelationship('nope', 'name')), 'project_id'))->toThrow(InvalidArgumentException::class, '"nope"');
    });

    it('refuses a relationship on a table with no model', function (): void {
        $table = Table::make('tasks')->columns([projectColumn()->optionsRelationship('project', 'name')])->records([['_key' => '1', 'project_id' => 1]]);

        expect(fn () => $table->toNode())->toThrow(InvalidArgumentException::class, 'query()');
    });

    it('serves a searchable relationship that does not preload through the options route, searched and capped', function (): void {
        $table = relationshipTable(projectColumn()
            ->optionsRelationship('project', 'name')
            ->searchableOptions()
            ->optionsUrl('/tasks/project-options')
            ->optionsLimit(1));

        $wire = tailColumnWire($table, 'project_id');
        $rows = tailRows($table);

        expect($wire)->toHaveKey('optionsUrl', '/tasks/project-options')->not->toHaveKey('options')->not->toHaveKey('optionsPerRecord')
            // The held value's label rides the cell, since the cell has no list to look it up in.
            ->and($rows[0]['project_id'])->toBe(['value' => 1, 'selectedOptions' => [['value' => 1, 'label' => 'Charlie']]])
            ->and($table->editOptions('project_id', null, 'r'))->toBe([['value' => 3, 'label' => 'Bravo']])
            ->and($table->editOptions('project_id', null))->toHaveCount(1)
            // The cap is on what is offered, never on what is accepted.
            ->and($table->validateEdit('project_id', 2, FixtureTask::query()->findOrFail(1)))->toBe(2);
    });

    it('labels every row\'s held value with one read of the options relationship, scoped as the options are', function (): void {
        FixtureTask::insert([['title' => 'Three', 'project_id' => 2], ['title' => 'Four', 'project_id' => 1], ['title' => 'Five', 'project_id' => 2]]);
        $table = relationshipTable(projectColumn()
            ->optionsRelationship('project', 'name', fn (Builder $query) => $query->where('archived', false))
            ->searchableOptions()
            ->optionsUrl('/tasks/project-options'), FixtureTask::query()->where('project_id', '!=', 3));
        $reads = 0;
        DB::listen(function ($query) use (&$reads): void {
            $reads += str_contains($query->sql, 'fixture_projects') ? 1 : 0;
        });

        $labels = array_map(static fn (array $row): mixed => $row['project_id']['selectedOptions'][0]['label'] ?? null, tailRows($table));

        expect($labels)->toBe(['Charlie', 'alpha', 'Charlie', 'alpha'])
            ->and($reads)->toBe(1);
    });

    it('searches the columns the array overload names, and refuses it with no relationship search', function (): void {
        $table = relationshipTable(projectColumn()
            ->optionsRelationship('project')
            ->getOptionLabelFromRecordUsing(fn (FixtureProject $record): string => "#{$record->id} {$record->name}")
            ->searchableOptions(['name'])
            ->optionsUrl('/o'));

        expect($table->editOptions('project_id', null, 'brav'))->toBe([['value' => 3, 'label' => '#3 Bravo']])
            ->and(fn () => tailColumnWire(tailTable(statusColumn()->searchableOptions(['name']))))->toThrow(InvalidArgumentException::class, 'searchableOptions([...])')
            ->and(fn () => statusColumn()->searchableOptions([]))->toThrow(InvalidArgumentException::class, 'searchableOptions([])')
            ->and(fn () => tailColumnWire(relationshipTable(projectColumn()->optionsRelationship('project', 'name')->searchableOptions(['name'])->preloadOptions()), 'project_id'))->toThrow(InvalidArgumentException::class, 'search columns');
    });

    it('escapes a search term so a wildcard matches itself', function (): void {
        $table = relationshipTable(projectColumn()->optionsRelationship('project', 'name')->searchableOptions()->optionsUrl('/o'));

        expect($table->editOptions('project_id', null, '%'))->toBe([]);
    });

    it('caps a searchable preload at the default 50 and leaves a plain list whole', function (): void {
        FixtureProject::insert(array_map(static fn (int $i): array => ['name' => "P{$i}", 'archived' => false], range(1, 60)));

        $preloaded = tailColumnWire(relationshipTable(projectColumn()->optionsRelationship('project', 'name')->searchableOptions()->preloadOptions()), 'project_id');
        $plain = tailColumnWire(relationshipTable(projectColumn()->optionsRelationship('project', 'name')), 'project_id');

        expect($preloaded['options'])->toHaveCount(50)
            ->and($plain['options'])->toHaveCount(63);
    });

    it('refuses the relationship modes that can never be served', function (): void {
        expect(fn () => tailColumnWire(relationshipTable(projectColumn()->optionsRelationship('project', 'name')->searchableOptions()), 'project_id'))
            ->toThrow(InvalidArgumentException::class, 'optionsUrl()')
            ->and(fn () => tailColumnWire(relationshipTable(projectColumn()->optionsRelationship('project', 'name')->searchableOptions()->preloadOptions()->optionsUrl('/o')), 'project_id'))
            ->toThrow(InvalidArgumentException::class, 'preloadOptions()')
            ->and(fn () => tailColumnWire(relationshipTable(statusColumn()->preloadOptions()), 'status'))
            ->toThrow(InvalidArgumentException::class, 'preloadOptions()')
            ->and(fn () => tailColumnWire(relationshipTable(statusColumn()->forceOptionsSearchCaseInsensitive()), 'status'))
            ->toThrow(InvalidArgumentException::class, 'forceOptionsSearchCaseInsensitive()');
    });

    it('folds case in the relationship search when forced', function (): void {
        $table = relationshipTable(projectColumn()->optionsRelationship('project', 'name')->searchableOptions()->optionsUrl('/o')->forceOptionsSearchCaseInsensitive());

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        expect(array_column($table->editOptions('project_id', null, 'ALPHA'), 'label'))->toBe(['alpha'])
            ->and(implode("\n", $queries))->toContain('lower(');
    });

    it('subtracts a disabled related record from the accepted set', function (): void {
        $table = relationshipTable(projectColumn()
            ->optionsRelationship('project', 'name')
            ->disableOptionWhen(fn (string $label): bool => $label === 'alpha'));

        $task = FixtureTask::query()->findOrFail(1);

        // A Closure condition may read the row, so the related list rides each cell.
        expect(tailColumnWire($table, 'project_id'))->toHaveKey('optionsPerRecord', true)
            ->and(tailRows($table)[0]['project_id']['options'])->toContain(['value' => 2, 'label' => 'alpha', 'disabled' => true])
            ->and(fn () => $table->validateEdit('project_id', 2, $task))->toThrow(ValidationException::class)
            ->and($table->validateEdit('project_id', 3, $task))->toBe(3);
    });

    it('checks a disabled related record by its stored key, whatever string spells it', function (): void {
        $table = relationshipTable(projectColumn()
            ->optionsRelationship('project', 'name')
            ->disableOptionWhen(fn (int $value): bool => $value === 2));

        $task = FixtureTask::query()->findOrFail(1);

        foreach (['2', 2, '02', '+2', '2 '] as $spelling) {
            expect(fn () => $table->validateEdit('project_id', $spelling, $task))->toThrow(ValidationException::class);
        }

        // The positive control, and the write is the stored key, not the string that was posted.
        expect($table->validateEdit('project_id', '3', $task))->toBe(3);
    });

    it('refuses a spelling of an enabled key that only a driver loose comparison would match', function (): void {
        $table = relationshipTable(projectColumn()->optionsRelationship('project', 'name'));
        $task = FixtureTask::query()->findOrFail(1);

        // SQLite compares text to an INTEGER column by type affinity, so each of these finds the
        // row with id 2 on its own, and only the check that the record found IS the key asked for
        // refuses them. The grouped scope is SQL structure and plays no part in it.
        foreach (['02', '+2', ' 2', '2 ', '2.0'] as $spelling) {
            expect(fn () => $table->validateEdit('project_id', $spelling, $task))->toThrow(ValidationException::class);
        }

        // The positive control: the exact key, as a string or an integer, writes the stored key.
        expect($table->validateEdit('project_id', '2', $task))->toBe(2)
            ->and($table->validateEdit('project_id', 2, $task))->toBe(2);
    });

    it('cannot be widened by an orWhere in the relation method itself', function (): void {
        $table = relationshipTable(SelectColumn::make('project_id')->updateStateUsing('/c')->optionsRelationship('openProject', 'name'), SelectTailTask::query());
        $task = SelectTailTask::query()->findOrFail(1);

        FixtureProject::insert([['name' => 'Delta', 'archived' => true]]);

        // The relation's own set is the unarchived projects or Bravo, and only that set.
        expect(array_column(tailColumnWire($table, 'project_id')['options'], 'value'))->toBe([3, 1, 2])
            ->and($table->validateEdit('project_id', 3, $task))->toBe(3)
            ->and(fn () => $table->validateEdit('project_id', 4, $task))->toThrow(ValidationException::class)
            ->and(fn () => $table->validateEdit('project_id', 999, $task))->toThrow(ValidationException::class);
    });

    it('names a held value a per-row capped list leaves out', function (): void {
        $table = relationshipTable(projectColumn()
            ->optionsRelationship('project', 'name')
            ->searchableOptions()
            ->preloadOptions()
            ->optionsLimit(1)
            ->disableOptionWhen(fn (string $label): bool => $label === 'nobody'));

        expect(tailRows($table)[0]['project_id']['selectedOptions'])->toBe([['value' => 1, 'label' => 'Charlie']]);
    });

    it('asks for the row when a per-row disable condition meets the options route without one', function (): void {
        $table = relationshipTable(projectColumn()
            ->optionsRelationship('project', 'name')
            ->searchableOptions()
            ->optionsUrl('/o/{key}')
            ->disableOptionWhen(fn (string $label, FixtureTask $record): bool => false));

        expect(fn () => $table->editOptions('project_id', null))->toThrow(InvalidArgumentException::class, "needs the row's record");
    });

    it('names a held value the capped list leaves out', function (): void {
        $table = relationshipTable(projectColumn()->optionsRelationship('project', 'name')->searchableOptions()->preloadOptions()->optionsLimit(1));

        $rows = tailRows($table);

        // Bravo (3) is the one embedded; row one holds Charlie (1), row two holds Bravo.
        expect($rows[0]['project_id'])->toBe(['value' => 1, 'selectedOptions' => [['value' => 1, 'label' => 'Charlie']]])
            ->and($rows[1]['project_id'])->toBe(['value' => 3]);
    });
});

it('refuses an edit to a hidden column as it refuses a read-only one', function (): void {
    $table = tailTable(statusColumn()->hidden());

    expect(fn () => $table->validateEdit('status', 'doing', ['_key' => '1', 'status' => 'todo']))->toThrow(ValidationException::class)
        ->and(tailTable(statusColumn())->validateEdit('status', 'doing', ['_key' => '1', 'status' => 'todo']))->toBe('doing');
});
