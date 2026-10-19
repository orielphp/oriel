<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

/**
 * `SelectFilter::query()` is the author's own application in place of the equality, the whereIn
 * and the relationship's whereHas, and the filter setters that used to take only a scalar take a
 * Closure resolved when the filter serializes or applies.
 */
class FilteredTicket extends Model
{
    protected $table = 'filtered_tickets';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('filtered_tickets', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->string('priority');
        $table->string('state');
        $table->timestamp('closed_at')->nullable();
    });

    FilteredTicket::insert([
        ['title' => 'Crash on save', 'priority' => 'high', 'state' => 'open', 'closed_at' => null],
        ['title' => 'Typo', 'priority' => 'low', 'state' => 'open', 'closed_at' => null],
        ['title' => 'Slow page', 'priority' => 'medium', 'state' => 'closed', 'closed_at' => '2026-01-01 00:00:00'],
        ['title' => 'Old bug', 'priority' => 'high', 'state' => 'closed', 'closed_at' => '2026-01-02 00:00:00'],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('filtered_tickets');
});

/** @param  list<Filter|SelectFilter|TernaryFilter>  $filters */
function ticketTable(array $filters): Table
{
    return Table::make('tickets')
        ->query(FilteredTicket::query())
        ->columns([TextColumn::make('title')])
        ->filters($filters);
}

/** @return list<string> */
function ticketTitles(Table $table, string $query): array
{
    $keys = $table->matchingKeys(Request::create('/tickets?'.$query));

    return FilteredTicket::query()->whereKey($keys)->orderBy('id')->pluck('title')->all();
}

/** @return array<string, mixed> */
function ticketFilterWire(Table $table): array
{
    app()->instance('request', Request::create('/tickets'));

    return $table->toNode()['props']['filters'][0];
}

// ---------------------------------------------------------------------------
// SelectFilter::query()
// ---------------------------------------------------------------------------

it('applies the author\'s query in place of the equality, handing it v5\'s data shape', function (): void {
    $seen = [];

    $table = ticketTable([
        SelectFilter::make('priority')->options(['high' => 'High', 'low' => 'Low'])->query(function (Builder $query, array $data, array $state) use (&$seen): Builder {
            $seen = [$data, $state];

            return $query->where('priority', 'like', $data['value'].'%')->orWhere('title', 'Typo');
        }),
    ]);

    expect(ticketTitles($table, 'filter[priority][value]=high'))->toBe(['Crash on save', 'Typo', 'Old bug'])
        ->and($seen)->toBe([['value' => 'high'], ['value' => 'high']]);
});

it('hands a multiple() filter its list under values', function (): void {
    $seen = null;

    $table = ticketTable([
        SelectFilter::make('priority')->options(['high' => 'High', 'low' => 'Low'])->multiple()->query(function (Builder $query, array $data) use (&$seen): void {
            $seen = $data;
            $query->whereIn('priority', $data['values']);
        }),
    ]);

    expect(ticketTitles($table, 'filter[priority][values][]=high&filter[priority][values][]=low'))->toBe(['Crash on save', 'Typo', 'Old bug'])
        ->and($seen)->toBe(['values' => ['high', 'low']]);
});

it('runs only while the filter has a value, and that value has passed the option whitelist', function (): void {
    $ran = 0;
    $table = function () use (&$ran): Table {
        return ticketTable([
            SelectFilter::make('priority')->options(['high' => 'High'])->query(function (Builder $query) use (&$ran): Builder {
                $ran++;

                return $query->where('title', 'Typo');
            }),
        ]);
    };

    expect(ticketTitles($table(), ''))->toHaveCount(4)
        ->and($ran)->toBe(0)
        ->and(ticketTitles($table(), 'filter[priority][value]=superuser'))->toHaveCount(4)
        ->and($ran)->toBe(0)
        ->and(ticketTitles($table(), 'filter[priority][value]=high'))->toBe(['Typo'])
        ->and($ran)->toBe(1);
});

it('refuses a query that returns something other than a builder, naming the filter', function (): void {
    $table = ticketTable([SelectFilter::make('priority')->options(['high' => 'High'])->query(fn (): string => 'nope')]);

    expect(fn () => ticketTitles($table, 'filter[priority][value]=high'))
        ->toThrow(InvalidArgumentException::class, 'query() filter "priority" closure must return an Eloquent builder or nothing');
});

it('cannot resolve in memory, so a records() table refuses it where its twin without a query is served', function (): void {
    $records = fn (SelectFilter $filter): Table => Table::make('tickets')
        ->records([['_key' => '1', 'title' => 'a', 'priority' => 'high']])
        ->columns([TextColumn::make('title')])
        ->filters([$filter]);

    expect(fn () => $records(SelectFilter::make('priority')->options(['high' => 'High'])->query(fn (Builder $query) => $query))
        ->matchingKeys(Request::create('/tickets?filter[priority][value]=high')))
        ->toThrow(InvalidArgumentException::class, 'cannot resolve in memory');

    expect($records(SelectFilter::make('priority')->options(['high' => 'High']))
        ->matchingKeys(Request::create('/tickets?filter[priority][value]=high')))
        ->toBe(['1']);
});

it('is refused on a records() closure source, which never builds the builder it would shape', function (): void {
    $table = Table::make('tickets')
        ->records(fn (): array => [])
        ->columns([TextColumn::make('title')])
        ->filters([SelectFilter::make('priority')->options(['high' => 'High'])->query(fn (Builder $query) => $query)]);

    app()->instance('request', Request::create('/tickets'));

    expect(fn () => $table->toNode())
        ->toThrow(LogicException::class, 'its filter "priority" passes query()');
});

// ---------------------------------------------------------------------------
// The closure sweep over filter setters
// ---------------------------------------------------------------------------

it('resolves a Closure for multiple() and searchable() when the filter serializes and applies', function (): void {
    $options = ['high' => 'High', 'low' => 'Low'];
    $filter = fn (bool $on): SelectFilter => SelectFilter::make('priority')->options($options)->multiple(fn (): bool => $on)->searchable(fn (): bool => $on);

    expect(ticketFilterWire(ticketTable([$filter(true)])))->toMatchArray(['multiple' => true, 'searchable' => true])
        ->and(ticketFilterWire(ticketTable([$filter(false)])))->not->toHaveKeys(['multiple', 'searchable']);

    // Applied as the resolved flag says: a list under values, or one value.
    expect(ticketTitles(ticketTable([$filter(true)]), 'filter[priority][values][]=high&filter[priority][values][]=low'))->toBe(['Crash on save', 'Typo', 'Old bug'])
        ->and(ticketTitles(ticketTable([$filter(false)]), 'filter[priority][value]=high'))->toBe(['Crash on save', 'Old bug'])
        ->and(ticketTitles(ticketTable([$filter(false)]), 'filter[priority][values][]=high'))->toHaveCount(4);
});

it('resolves a Closure for a select filter\'s attribute', function (): void {
    $table = ticketTable([SelectFilter::make('flag')->attribute(fn (): string => 'state')->options(['closed' => 'Closed'])]);

    expect(ticketTitles($table, 'filter[flag][value]=closed'))->toBe(['Slow page', 'Old bug']);
});

it('resolves a Closure for a base filter\'s toggle() and a filter\'s label', function (): void {
    $wire = ticketFilterWire(ticketTable([Filter::make('recent')->toggle(fn (): bool => true)->label(fn (): string => 'Recent tickets')->query(fn (Builder $query) => $query)]));

    expect($wire)->toMatchArray(['label' => 'Recent tickets', 'toggle' => true]);

    $plain = ticketFilterWire(ticketTable([Filter::make('recent')->toggle(fn (): bool => false)->label(fn (): ?string => null)->query(fn (Builder $query) => $query)]));

    expect($plain)->not->toHaveKey('toggle')
        ->and($plain['label'])->toBe('Recent');
});

it('resolves a ternary filter\'s nullable(), attribute, labels and placeholder when they are Closures', function (): void {
    $filter = TernaryFilter::make('done')
        ->attribute(fn (): string => 'closed_at')
        ->nullable(fn (): bool => true)
        ->trueLabel(fn (): string => 'Closed')
        ->falseLabel(fn (): string => 'Open')
        ->placeholder(fn (): string => 'Any state');

    $wire = ticketFilterWire(ticketTable([$filter]));

    expect($wire)->toMatchArray(['trueLabel' => 'Closed', 'falseLabel' => 'Open', 'placeholder' => 'Any state'])
        ->and(ticketTitles(ticketTable([$filter]), 'filter[done][value]=1'))->toBe(['Slow page', 'Old bug'])
        ->and(ticketTitles(ticketTable([$filter]), 'filter[done][value]=0'))->toBe(['Crash on save', 'Typo']);

    // The positive control: a Closure that resolves to nothing keeps the translated defaults.
    $blank = ticketFilterWire(ticketTable([TernaryFilter::make('done')->trueLabel(fn (): ?string => null)->placeholder(fn (): string => '')]));

    expect($blank['trueLabel'])->toBe('Yes')
        ->and($blank['placeholder'])->toBe('Any');
});
