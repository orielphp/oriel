<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\Summarizers\Average;
use Oriel\Oriel\Schema\Columns\Summarizers\Count;
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * A real model on in-memory sqlite, so the combined aggregate select executes against a genuine
 * grammar rather than a mock.
 */
class SummaryProject extends Model
{
    protected $table = 'summary_projects';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('summary_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status');
        $table->integer('budget')->nullable();
    });

    SummaryProject::insert([
        ['name' => 'Apollo', 'status' => 'active', 'budget' => 12000],
        ['name' => 'Borealis', 'status' => 'done', 'budget' => 8400],
        ['name' => 'Cassini', 'status' => 'active', 'budget' => 3600],
        ['name' => 'Dawn', 'status' => 'done', 'budget' => null],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('summary_projects');
});

function summaryQueryTable(): Table
{
    return Table::make('projects')
        ->query(SummaryProject::query())
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Sum::make()),
        ])
        ->filters([
            SelectFilter::make('status')->options(['active' => 'Active', 'done' => 'Done']),
        ]);
}

function summariesOf(Table $table, Request $request = new Request): array
{
    app()->instance('request', $request);

    return $table->toNode()['props']['summaries'] ?? [];
}

it('narrows every summary by the same search and filters the rows are narrowed by', function () {
    $unfiltered = summariesOf(summaryQueryTable());
    $filtered = summariesOf(summaryQueryTable(), new Request(['filter' => ['status' => ['value' => 'active']]]));

    // Sum over every row is 24,000; over the two active rows it is 15,600.
    expect($unfiltered[0]['values']['budget'])->toBe('24,000')
        ->and($filtered[0]['values']['budget'])->toBe('15,600')
        ->and($filtered[0]['values']['budget'])->not->toBe($unfiltered[0]['values']['budget']);
});

it('narrows a summary by the search term, not only by a filter', function () {
    $table = Table::make('projects')
        ->query(SummaryProject::query())
        ->columns([
            TextColumn::make('name')->searchable(),
            TextColumn::make('budget')->summarize(Sum::make()),
        ]);

    // Only Apollo matches, so the footer must report Apollo's budget alone.
    expect(summariesOf($table, new Request(['search' => 'Apollo']))[0]['values']['budget'])->toBe('12,000')
        ->and(summariesOf($table)[0]['values']['budget'])->toBe('24,000');
});

it('derives a summary from filteredQuery, so a filter reaches it with no second applier', function () {
    $table = summaryQueryTable();
    $request = new Request(['filter' => ['status' => ['value' => 'done']]]);

    // The rows and the summary must agree, because they come from one builder.
    app()->instance('request', $request);
    $node = $table->toNode()['props'];

    $rowBudgets = array_map(static fn (array $row): mixed => $row['budget'], $node['rows']);

    expect($rowBudgets)->toBe([8400, null])
        ->and($node['summaries'][0]['values']['budget'])->toBe('8,400');
});

it('sums, averages, counts, and ranges a column in one combined select', function () {
    $table = Table::make('projects')
        ->query(SummaryProject::query())
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize([
                Sum::make()->label('Sum'),
                Average::make()->label('Avg'),
                Count::make()->label('Count'),
                Range::make()->label('Range'),
            ]),
        ]);

    $values = summariesOf($table)[0]['values']['budget'];

    expect($values)->toBe([
        ['label' => 'Sum', 'value' => '24,000'],
        ['label' => 'Avg', 'value' => '8,000'],
        // count() ignores the null budget, so three of four rows count.
        ['label' => 'Count', 'value' => '3'],
        ['label' => 'Range', 'value' => '3600 - 12000'],
    ]);
});

it('runs exactly one aggregate query per summary row however many summarizers there are', function () {
    $table = Table::make('projects')
        ->query(SummaryProject::query())
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize([Sum::make(), Average::make(), Count::make(), Range::make()]),
        ]);

    app()->instance('request', new Request);

    $aggregateQueries = 0;

    DB::listen(function ($query) use (&$aggregateQueries): void {
        if (str_contains(strtolower($query->sql), 'oriel_summary')) {
            $aggregateQueries++;
        }
    });

    $table->toNode();

    // One page, so no page row: a single aggregate query for the total.
    expect($aggregateQueries)->toBe(1);
});

it('emits a page row and a total row once the filtered set spans more than one page', function () {
    $table = summaryQueryTable()->defaultPaginationPageOption(2)->paginationPageOptions([2, 10]);

    $summaries = summariesOf($table, new Request(['perPage' => 2]));

    expect($summaries)->toHaveCount(2)
        ->and($summaries[0]['heading'])->toBe('This page')
        ->and($summaries[1]['heading'])->toBe('Total')
        // Page one holds Apollo and Borealis; the total covers all four rows.
        ->and($summaries[0]['values']['budget'])->toBe('20,400')
        ->and($summaries[1]['values']['budget'])->toBe('24,000');
});

it('windows the page row to the page actually being viewed', function () {
    $table = summaryQueryTable()->defaultPaginationPageOption(2)->paginationPageOptions([2, 10]);

    $summaries = summariesOf($table, new Request(['perPage' => 2, 'page' => 2]));

    // Page two holds Cassini (3,600) and Dawn (null).
    expect($summaries[0]['values']['budget'])->toBe('3,600')
        ->and($summaries[1]['values']['budget'])->toBe('24,000');
});

it('suppresses either summary row on request', function () {
    $table = summaryQueryTable()->defaultPaginationPageOption(2)->paginationPageOptions([2, 10])->summaries(pageCondition: false);

    $summaries = summariesOf($table, new Request(['perPage' => 2]));

    expect($summaries)->toHaveCount(1)
        ->and($summaries[0]['heading'])->toBe('Total');

    $noTotal = summariesOf(
        summaryQueryTable()->defaultPaginationPageOption(2)->paginationPageOptions([2, 10])->summaries(allTableCondition: false),
        new Request(['perPage' => 2]),
    );

    expect($noTotal)->toHaveCount(1)
        ->and($noTotal[0]['heading'])->toBe('This page');
});

it('summarizes a records() table over the declared rows', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize([Sum::make(), Count::make()->label('Count')]),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'budget' => 12000],
            ['_key' => '2', 'name' => 'Borealis', 'budget' => 8400],
            ['_key' => '3', 'name' => 'Dawn', 'budget' => null],
        ]);

    $summaries = summariesOf($table);

    expect($summaries)->toHaveCount(1)
        ->and($summaries[0]['heading'])->toBe('Total')
        ->and($summaries[0]['values']['budget'])->toBe([
            ['value' => '20,400'],
            ['label' => 'Count', 'value' => '2'],
        ]);
});

it('agrees between the two data sources on the same rows', function () {
    $records = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Average::make()),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'budget' => 12000],
            ['_key' => '2', 'name' => 'Borealis', 'budget' => 8400],
            ['_key' => '3', 'name' => 'Cassini', 'budget' => 3600],
            ['_key' => '4', 'name' => 'Dawn', 'budget' => null],
        ]);

    $query = Table::make('projects')
        ->query(SummaryProject::query())
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Average::make()),
        ]);

    // avg() and the in-memory mean both skip the null rather than treating it
    // as zero, so both report 8,000 over three present values.
    expect(summariesOf($records)[0]['values']['budget'])
        ->toBe(summariesOf($query)[0]['values']['budget'])
        ->toBe('8,000');
});

it('averages an empty set to nothing rather than to zero', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Average::make()),
        ])
        ->records([['_key' => '1', 'name' => 'Dawn', 'budget' => null]]);

    // A null average omits the key entirely, so the cell renders empty and the row carries no
    // other column.
    expect(summariesOf($table))->toBe([]);
});

it('runs a custom summarizer against the builder in query mode', function () {
    $table = Table::make('projects')
        ->query(SummaryProject::query())
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(
                Summarizer::make()->label('Highest')->using(fn (Builder $query): mixed => $query->max('budget')),
            ),
        ]);

    expect(summariesOf($table)[0]['values']['budget'])->toBe([['label' => 'Highest', 'value' => '12000']]);
});

it('runs a custom summarizer against the collection in records mode', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(
                Summarizer::make()
                    ->label('Highest')
                    ->using(fn (Collection $records): mixed => $records->max('budget')),
            ),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'budget' => 12000],
            ['_key' => '2', 'name' => 'Borealis', 'budget' => 8400],
        ]);

    expect(summariesOf($table)[0]['values']['budget'])->toBe([['label' => 'Highest', 'value' => '12000']]);
});

it('keeps a custom summarizer out of the combined select', function () {
    $custom = Summarizer::make()->using(fn (Builder $query): mixed => $query->max('budget'));

    expect($custom->aggregates())->toBe([])
        ->and(Sum::make()->aggregates())->toBe(['sum(%s)'])
        ->and(Range::make()->aggregates())->toBe(['min(%s)', 'max(%s)']);
});

it('formats a summary through the summarizer, not through the column', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            // The column formats its cells as a plain integer; the summarizer
            // formats the footer as currency. The two are independent.
            TextColumn::make('budget')->summarize(Sum::make()->money('USD')),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'budget' => 12000],
            ['_key' => '2', 'name' => 'Borealis', 'budget' => 8400],
        ]);

    expect(summariesOf($table)[0]['values']['budget'])->toBe('$20,400.00');
});

it('divides a minor-unit column before formatting it as money', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Sum::make()->money('USD', divideBy: 100)),
        ])
        ->records([['_key' => '1', 'name' => 'Apollo', 'budget' => 120050]]);

    expect(summariesOf($table)[0]['values']['budget'])->toBe('$1,200.50');
});

it('wraps a summary in a prefix and a suffix', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Sum::make()->prefix('~')->suffix(' total')),
        ])
        ->records([['_key' => '1', 'name' => 'Apollo', 'budget' => 12000]]);

    expect(summariesOf($table)[0]['values']['budget'])->toBe('~12,000 total');
});

it('collapses a range whose bounds are equal to the single value', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Range::make()),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Apollo', 'budget' => 12000],
            ['_key' => '2', 'name' => 'Borealis', 'budget' => 12000],
        ]);

    expect(summariesOf($table)[0]['values']['budget'])->toBe('12000');
});

it('emits no summaries key at all when no column declares a summarizer', function () {
    $node = Table::make('projects')
        ->columns([TextColumn::make('name')])
        ->records([['_key' => '1', 'name' => 'Apollo']])
        ->toNode();

    expect($node['props'])->not->toHaveKey('summaries')
        ->and($node['props']['translations'])->not->toHaveKey('summary');
});

it('emits the summary chrome string only for a summarized table', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('budget')->summarize(Sum::make()),
        ])
        ->records([['_key' => '1', 'name' => 'Apollo', 'budget' => 1]]);

    expect($table->toNode()['props']['translations']['summary'])->toBe('Summary');
});

it('omits an unsummarized column from the values map rather than emitting an empty cell', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('status'),
            TextColumn::make('budget')->summarize(Sum::make()),
        ])
        ->records([['_key' => '1', 'name' => 'Apollo', 'status' => 'active', 'budget' => 12000]]);

    $values = summariesOf($table)[0]['values'];

    expect($values)->toBe(['budget' => '12,000'])
        ->and($values)->not->toHaveKey('status');
});

it('emits a bare scalar for one unlabelled summarizer and a list otherwise', function () {
    $scalar = Table::make('projects')
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())])
        ->records([['_key' => '1', 'name' => 'Apollo', 'budget' => 12000]]);

    $labelled = Table::make('projects')
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make()->label('Sum'))])
        ->records([['_key' => '1', 'name' => 'Apollo', 'budget' => 12000]]);

    expect(summariesOf($scalar)[0]['values']['budget'])->toBe('12,000')
        ->and(summariesOf($labelled)[0]['values']['budget'])->toBe([['label' => 'Sum', 'value' => '12,000']]);
});

it('builds a table whose first column carries a summarizer, leaving the renderer to share the heading cell', function () {
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('budget')->summarize(Sum::make()),
            TextColumn::make('name'),
        ])
        ->records([['_key' => '1', 'name' => 'Apollo', 'budget' => 12000]]);

    // The value is keyed by its column like any other, with no heading geometry beside it.
    expect(summariesOf($table)[0]['values'])->toBe(['budget' => '12,000'])
        ->and(array_keys(summariesOf($table)[0]))->toBe(['heading', 'values']);
});

it('leaves the first column free to render the heading, with a colspan the renderer resolves', function () {
    // The wire carries no heading geometry: the values map is keyed by column, and which cells the
    // heading spans is the renderer's call against the current visible order, which the server
    // cannot see.
    $table = Table::make('projects')
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('status'),
            TextColumn::make('budget')->summarize(Sum::make()),
        ])
        ->records([['_key' => '1', 'name' => 'Apollo', 'status' => 'active', 'budget' => 12000]]);

    $row = summariesOf($table)[0];

    expect(array_keys($row))->toBe(['heading', 'values'])
        ->and($row)->not->toHaveKey('colspan');
});

it('refuses to summarize a column key that is not a plain identifier', function () {
    $table = Table::make('projects')
        ->query(SummaryProject::query())
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('owner.budget')->summarize(Sum::make()),
        ]);

    // The one place Oriel composes SQL rather than binding it refuses anything
    // that is not an identifier instead of escaping it quietly.
    expect(fn () => summariesOf($table))
        ->toThrow(InvalidArgumentException::class, 'must be a plain identifier');
});

it('draws no sum over records() rows that are all blank, as a query over blanks selects NULL', function () {
    $rows = [['_key' => '1', 'name' => 'Apollo', 'budget' => null], ['_key' => '2', 'name' => 'Gemini', 'budget' => null]];
    $table = Table::make('blank')
        ->records($rows)
        ->columns([TextColumn::make('name'), TextColumn::make('budget')->summarize(Sum::make())]);

    expect(summariesOf($table)[0]['values'] ?? [])->not->toHaveKey('budget');
});
