<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

/**
 * The second pass of the closure sweep: the table family's remaining scalar only setters take a
 * Closure, resolved where the value is read. Each case pairs the Closure with the literal it
 * stands for, so a setter that kept ignoring its Closure fails against the literal's result.
 */
function sweepTable(): Table
{
    return Table::make('projects')
        ->columns([TextColumn::make('name'), TextColumn::make('budget')])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'budget' => 1000],
            ['_key' => '2', 'name' => 'Gemini', 'budget' => 3000],
        ]);
}

/** @return array<string, mixed> */
function sweepProps(Table $table, ?Request $request = null): array
{
    app()->instance('request', $request ?? Request::create('/projects'));

    return $table->toNode()['props'];
}

// ---------------------------------------------------------------------------
// Group
// ---------------------------------------------------------------------------

it('resolves a Closure for a group\'s collapsible() and titlePrefixedWithLabel()', function (): void {
    $table = fn (Group $group): Table => Table::make('people')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Ada', 'role' => 'owner']])
        ->groups([$group])
        ->defaultGroup('role');

    $literal = sweepProps($table(Group::make('role')->collapsible()->titlePrefixedWithLabel(false)));
    $closures = sweepProps($table(Group::make('role')->collapsible(fn (): bool => true)->titlePrefixedWithLabel(fn (): bool => false)));

    expect($closures['group'])->toBe(['key' => 'role', 'collapsible' => true])
        ->and($closures['groups'])->toBe($literal['groups'])
        ->and($closures['groups'][0]['title'])->toBe('owner');

    // The positive control: the Closures that say the opposite give the defaults.
    $off = sweepProps($table(Group::make('role')->collapsible(fn (): bool => false)->titlePrefixedWithLabel(fn (): bool => true)));

    expect($off['group'])->toBe(['key' => 'role'])
        ->and($off['groups'][0]['title'])->toBe('Role: owner');
});

// ---------------------------------------------------------------------------
// Summarizer
// ---------------------------------------------------------------------------

function sweepSummary(Table $table): array
{
    return sweepProps($table)['summaries'];
}

it('resolves a Closure for a summarizer\'s label, prefix and suffix', function (): void {
    $summarized = fn (Sum $sum): Table => Table::make('projects')
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize($sum)])
        ->records([['_key' => '1', 'name' => 'a', 'budget' => 1000], ['_key' => '2', 'name' => 'b', 'budget' => 3000]]);

    $literal = sweepSummary($summarized(Sum::make()->label('Total')->prefix('~')->suffix(' USD')));
    $closure = sweepSummary($summarized(Sum::make()->label(fn (): string => 'Total')->prefix(fn (): string => '~')->suffix(fn (): string => ' USD')));

    expect($closure)->toBe($literal)
        ->and($closure[0]['values']['budget'])->toBe([['label' => 'Total', 'value' => '~4,000 USD']]);

    // A Closure that resolves to nothing leaves the label off, so the cell is a bare scalar again.
    expect(sweepSummary($summarized(Sum::make()->label(fn (): ?string => null)))[0]['values']['budget'])->toBe('4,000');
});

it('resolves a Closure for a summarizer\'s numeric() and money() arguments', function (): void {
    $summarized = fn (Average|Sum $summarizer): mixed => sweepSummary(Table::make('projects')
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize($summarizer)])
        ->records([['_key' => '1', 'name' => 'a', 'budget' => 1000], ['_key' => '2', 'name' => 'b', 'budget' => 3001]]))[0]['values']['budget'];

    expect($summarized(Average::make()->numeric(fn (): int => 1, fn (): string => 'en')))->toBe($summarized(Average::make()->numeric(1, 'en')))
        ->and($summarized(Average::make()->numeric(fn (): int => 1)))->toBe('2,000.5')
        ->and($summarized(Sum::make()->money(fn (): string => 'EUR', fn (): int => 100, 'en', fn (): int => 0)))->toBe($summarized(Sum::make()->money('EUR', 100, 'en', 0)))
        ->and($summarized(Sum::make()->money(fn (): string => 'EUR', fn (): int => 100, 'en', fn (): int => 0)))->toBe('€40');
});

it('formats a Range\'s two bounds through a Closure prefix and suffix', function (): void {
    $table = Table::make('projects')
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Range::make()->prefix(fn (): string => '$')->suffix(fn (): string => '!'))])
        ->records([['_key' => '1', 'name' => 'a', 'budget' => 10], ['_key' => '2', 'name' => 'b', 'budget' => 20]]);

    expect(sweepSummary($table)[0]['values']['budget'])->toBe('$10! - $20!');
});

it('refuses a summarizer Closure that asks for a record, since a summary has none', function (): void {
    expect(fn () => sweepSummary(Table::make('projects')
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Count::make()->prefix(fn (array $record): string => $record['x']))])
        ->records([['_key' => '1', 'name' => 'a', 'budget' => 1]])))
        ->toThrow(InvalidArgumentException::class, 'Unable to resolve closure parameter $record');
});

// ---------------------------------------------------------------------------
// The query builder filter
// ---------------------------------------------------------------------------

function sweepQueryBuilder(QueryBuilder $filter): array
{
    $table = sweepTable()->filters([$filter->constraints([TextConstraint::make('name')])]);

    return sweepProps($table)['filters'][0]['schema'][0]['props'];
}

it('resolves a Closure for the query builder filter\'s limits and picker layout', function (): void {
    $literal = sweepQueryBuilder(QueryBuilder::make('q')->maxRules(7)->maxNestingDepth(2)->constraintPickerColumns(['sm' => 2])->constraintPickerWidth(Width::Large));
    $closure = sweepQueryBuilder(QueryBuilder::make('q')
        ->maxRules(fn (): int => 7)
        ->maxNestingDepth(fn (): int => 2)
        ->constraintPickerColumns(fn (): array => ['sm' => 2])
        ->constraintPickerWidth(fn (): Width => Width::Large));

    expect($closure['maxRules'])->toBe(7)
        ->and($closure['maxNestingDepth'])->toBe(2)
        ->and($closure['constraintPickerColumns'])->toBe($literal['constraintPickerColumns'])
        ->and($closure['constraintPickerWidth'])->toBe('lg')
        ->and($literal['maxRules'])->toBe(7);

    // The positive control: unset, the defaults ride.
    expect(sweepQueryBuilder(QueryBuilder::make('q'))['maxRules'])->toBe(25);
});

it('meets the same refusals when a Closure resolves, and names the setter when it resolves to nonsense', function (): void {
    expect(fn () => sweepQueryBuilder(QueryBuilder::make('q')->maxRules(fn (): int => 0)))
        ->toThrow(InvalidArgumentException::class, 'maxRules(0) allows no rules at all')
        ->and(fn () => sweepQueryBuilder(QueryBuilder::make('q')->maxNestingDepth(fn (): string => 'deep')))
        ->toThrow(InvalidArgumentException::class, 'The maxNestingDepth() closure on a query builder filter must resolve to an integer, got string')
        ->and(fn () => sweepQueryBuilder(QueryBuilder::make('q')->constraintPickerWidth(fn (): string => 'wide')))
        ->toThrow(InvalidArgumentException::class, 'The constraintPickerWidth() closure on a query builder filter must resolve to a Width case or its string, got string')
        ->and(fn () => QueryBuilder::make('q')->maxRules(0))
        ->toThrow(InvalidArgumentException::class, 'maxRules(0) allows no rules at all');
});

class SweptRow extends Model
{
    protected $table = 'swept_rows';

    protected $guarded = [];

    public $timestamps = false;
}

function sweepRows(int $count = 2): void
{
    Schema::dropIfExists('swept_rows');
    Schema::create('swept_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    SweptRow::insert(array_map(static fn (int $n): array => ['name' => ['Ada', 'Grace', 'Alan', 'Edsger', 'Barbara', 'Donald', 'Linus'][$n % 7]], range(0, $count - 1)));
}

function sweepQueryTable(): Table
{
    return Table::make('rows')->query(SweptRow::query())->columns([TextColumn::make('name')]);
}

afterEach(function (): void {
    Schema::dropIfExists('swept_rows');
});

it('parses a request through the resolved rule limits', function (): void {
    sweepRows();

    $table = fn (int $limit): Table => Table::make('rows')
        ->query(SweptRow::query())
        ->columns([TextColumn::make('name')])
        ->filters([QueryBuilder::make('q')->constraints([TextConstraint::make('name')])->maxRules(fn (): int => $limit)]);

    $request = Request::create('/rows', 'GET', ['filter' => ['q' => ['rules' => [
        ['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'a']],
        ['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'r']],
    ]]]]);

    expect(fn () => $table(1)->matchingKeys($request))->toThrow(Exception::class)
        ->and($table(2)->matchingKeys($request))->toBe(['2']);
});

// ---------------------------------------------------------------------------
// Editable columns
// ---------------------------------------------------------------------------

function sweepEditable(TextInputColumn $column): Table
{
    return Table::make('tasks')
        ->columns([$column->updateStateUsing('/cell')])
        ->records([['_key' => '1', 'title' => 'a']]);
}

it('resolves Closure rules, messages and attribute name when an edit is validated', function (): void {
    $table = sweepEditable(TextInputColumn::make('title')
        ->rules(fn (): array => ['required', 'min:3'])
        ->validationMessages(fn (): array => ['min' => ':attribute is too short'])
        ->validationAttribute(fn (): string => 'Task name'));

    expect($table->validateEdit('title', 'long enough', ['_key' => '1']))->toBe('long enough');

    try {
        $table->validateEdit('title', 'ab', ['_key' => '1']);
        $this->fail('The rule should have refused the value.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['title' => ['Task name is too short']]);
    }
});

it('refuses a Closure rule set that is not an array', function (): void {
    $table = sweepEditable(TextInputColumn::make('title')->rules(fn (): string => 'required'));

    expect(fn () => $table->validateEdit('title', 'x', ['_key' => '1']))
        ->toThrow(InvalidArgumentException::class, 'The rules() closure on the column "title" must resolve to an array of rules, got string');
});

it('resolves a Closure for the control name when the column serializes', function (): void {
    $name = static fn (string|Closure $name): ?string => sweepProps(sweepEditable(TextInputColumn::make('title')->name($name)))['columns'][0]['editable']['name'] ?? null;

    expect($name('task_title'))->toBe('task_title')
        ->and($name(fn (): string => 'task_title'))->toBe('task_title')
        ->and(fn () => $name(fn (): string => ''))->toThrow(InvalidArgumentException::class, 'resolved an empty name()')
        ->and(fn () => $name(''))->toThrow(InvalidArgumentException::class, 'was given an empty name()');
});

// ---------------------------------------------------------------------------
// Pagination options and the query string identity
// ---------------------------------------------------------------------------

it('resolves Closure page sizes and a Closure default wherever they are read', function (): void {
    sweepRows(7);

    $literal = sweepProps(sweepQueryTable()->paginationPageOptions([1, 5, 'all'])->defaultPaginationPageOption(5))['pagination'];
    $closure = sweepProps(sweepQueryTable()->paginationPageOptions(fn (): array => [1, 5, 'all'])->defaultPaginationPageOption(fn (): int => 5))['pagination'];

    expect($closure['pageOptions'])->toBe([1, 5, 'all'])
        ->and($closure['perPage'])->toBe(5)
        ->and($closure)->toBe($literal);

    // The request still chooses among what the Closure declared and falls back to its default.
    $table = fn (): Table => sweepQueryTable()->paginationPageOptions(fn (): array => [1, 5])->defaultPaginationPageOption(fn (): int => 5);

    expect(sweepProps($table(), Request::create('/rows', 'GET', ['per_page' => '1']))['pagination']['perPage'])->toBe(1)
        ->and(sweepProps($table(), Request::create('/rows', 'GET', ['per_page' => '7']))['pagination']['perPage'])->toBe(5);
});

it('refuses a default the Closure options do not offer, and a Closure that is not a list of sizes', function (): void {
    sweepRows();

    expect(fn () => sweepProps(sweepQueryTable()->paginationPageOptions(fn (): array => [1, 5])->defaultPaginationPageOption(fn (): int => 9)))
        ->toThrow(InvalidArgumentException::class, 'defaultPaginationPageOption(9), but paginationPageOptions() offers [1, 5]')
        ->and(fn () => sweepProps(sweepQueryTable()->paginationPageOptions(fn (): string => '5')))
        ->toThrow(InvalidArgumentException::class, 'must resolve to an array of page sizes, got string');
});

it('resolves a Closure query string identifier, for the wire and for the state it reads', function (): void {
    sweepRows(7);

    $table = fn (string|Closure|null $identifier): Table => sweepQueryTable()->paginationPageOptions([1, 5])->defaultPaginationPageOption(5)->queryStringIdentifier($identifier);

    $namespaced = sweepProps($table(fn (): string => 'rows'), Request::create('/rows?rows[per_page]=1'));
    $bare = sweepProps($table(fn (): ?string => null), Request::create('/rows?per_page=1'));

    expect($namespaced['queryStringIdentifier'])->toBe('rows')
        ->and($namespaced['pagination']['perPage'])->toBe(1)
        ->and($bare)->not->toHaveKey('queryStringIdentifier')
        ->and($bare['pagination']['perPage'])->toBe(1);

    // Read through the namespace, not the bare key: the Closure's answer decides where state lives.
    expect(sweepProps($table(fn (): string => 'rows'), Request::create('/rows?per_page=1'))['pagination']['perPage'])->toBe(5);

    expect(fn () => sweepProps($table(fn (): string => 'a[b]')))
        ->toThrow(InvalidArgumentException::class, 'The query string identifier "a[b]" is not usable')
        ->and(fn () => $table('a[b]'))
        ->toThrow(InvalidArgumentException::class, 'is not usable');
});

// ---------------------------------------------------------------------------
// ColumnGroup
// ---------------------------------------------------------------------------

it('resolves a Closure for translateLabel()', function (): void {
    app('translator')->setLoaded(['*' => ['*' => ['en' => ['Project details' => 'Détails du projet']]]]);

    $label = fn (bool|Closure $translate): string => ColumnGroup::make('Project details')->translateLabel($translate)->getLabel();

    expect($label(true))->toBe('Détails du projet')
        ->and($label(fn (): bool => true))->toBe('Détails du projet')
        ->and($label(fn (): bool => false))->toBe('Project details')
        ->and($label(false))->toBe('Project details');
});
