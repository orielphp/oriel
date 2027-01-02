<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder as OrielBuilder;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

class SchemaFilterPost extends Model
{
    protected $table = 'schema_filter_posts';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('schema_filter_posts', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->date('published_on');
    });

    SchemaFilterPost::insert([
        ['title' => 'Alpha', 'published_on' => '2026-01-10'],
        ['title' => 'Beta', 'published_on' => '2026-03-20'],
        ['title' => 'Gamma', 'published_on' => '2026-06-30'],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('schema_filter_posts');
});

function schemaFilterTable(array $filters): Table
{
    return Table::make('posts')
        ->query(SchemaFilterPost::query())
        ->columns([TextColumn::make('title')])
        ->filters($filters);
}

function publishedRange(): Filter
{
    return Filter::make('published')
        ->schema([
            Grid::make()->schema([
                DatePicker::make('from')->label('From'),
                DatePicker::make('to')->label('To'),
            ]),
        ])
        ->query(publishedRangeQuery(...));
}

function publishedRangeQuery(Builder $query, array $data): Builder
{
    if (($data['from'] ?? null) !== null) {
        $query = $query->whereDate('published_on', '>=', $data['from']);
    }

    if (($data['to'] ?? null) !== null) {
        $query = $query->whereDate('published_on', '<=', $data['to']);
    }

    return $query;
}

function schemaFilterTitles(Table $table, string $query): array
{
    $request = Request::create('/posts?'.$query);

    return $table->filteredQuery($request)->orderBy('id')->pluck('title')->all();
}

it('serializes a filter schema as ordinary schema nodes', function () {
    $node = schemaFilterTable([publishedRange()])->toNode();

    $filter = $node['props']['filters'][0];

    expect($filter['type'])->toBe('base')
        ->and($filter['schema'][0]['type'])->toBe('grid')
        ->and($filter['schema'][0]['children'][0]['type'])->toBe('date-picker')
        ->and($filter['schema'][0]['children'][0]['props']['name'])->toBe('from');
});

it('finds a field name nested inside a layout component', function () {
    expect(publishedRange()->schemaFieldNames())->toBe(['from', 'to']);
});

it('refuses a schema on a filter whose application reads its own state', function () {
    expect(fn () => SelectFilter::make('role')->schema([TextInput::make('q')]))
        ->toThrow(InvalidArgumentException::class, 'cannot carry a schema')
        ->and(fn () => TernaryFilter::make('active')->schema([TextInput::make('q')]))
        ->toThrow(InvalidArgumentException::class, 'cannot carry a schema');
});

it('refuses a filter-level default beside a schema in either declaration order', function () {
    expect(fn () => Filter::make('published')->schema([TextInput::make('q')])->default('x'))
        ->toThrow(InvalidArgumentException::class, 'carries a schema')
        ->and(fn () => Filter::make('published')->default('x')->schema([TextInput::make('q')]))
        ->toThrow(InvalidArgumentException::class, 'declares default()');
});

it('refuses a schema entry that is not a schema component', function () {
    expect(fn () => Filter::make('published')->schema(['not-a-component']))
        ->toThrow(InvalidArgumentException::class, 'is not one');
});

it('applies a multi-field filter from the field-keyed query string', function () {
    $table = schemaFilterTable([publishedRange()]);

    expect(schemaFilterTitles($table, 'filter[published][from]=2026-02-01'))->toBe(['Beta', 'Gamma'])
        ->and(schemaFilterTitles($table, 'filter[published][from]=2026-02-01&filter[published][to]=2026-04-01'))->toBe(['Beta'])
        ->and(schemaFilterTitles($table, 'filter[published][to]=2026-02-01'))->toBe(['Alpha']);
});

it('hands the query closure the surviving field state as both data and state', function () {
    $seen = [];

    $filter = Filter::make('published')
        ->schema([TextInput::make('from'), TextInput::make('to')])
        ->query(function (Builder $query, array $data, array $state) use (&$seen): Builder {
            $seen[] = [$data, $state];

            return $query;
        });

    schemaFilterTitles(schemaFilterTable([$filter]), 'filter[published][from]=2026-02-01');

    expect($seen)->toHaveCount(1)
        ->and($seen[0][0])->toBe(['from' => '2026-02-01'])
        ->and($seen[0][1])->toBe(['from' => '2026-02-01']);
});

it('runs a schema filter with no state at all, so the closure owns the blank case', function () {
    $calls = 0;

    $filter = Filter::make('published')
        ->schema([TextInput::make('from')])
        ->query(function (Builder $query) use (&$calls): Builder {
            $calls++;

            return $query;
        });

    expect(schemaFilterTitles(schemaFilterTable([$filter]), ''))->toBe(['Alpha', 'Beta', 'Gamma'])
        ->and($calls)->toBe(1);
});

it('drops an undeclared field and a blank one from the state', function () {
    $seen = null;

    $filter = Filter::make('published')
        ->schema([TextInput::make('from'), TextInput::make('to')])
        ->query(function (Builder $query, array $data) use (&$seen): Builder {
            $seen = $data;

            return $query;
        });

    schemaFilterTitles(schemaFilterTable([$filter]), 'filter[published][from]=2026-02-01&filter[published][to]=&filter[published][evil]=1');

    expect($seen)->toBe(['from' => '2026-02-01']);
});

it('keeps a list-valued field as a list of strings', function () {
    $seen = null;

    $filter = Filter::make('tags')
        ->schema([TextInput::make('any')])
        ->query(function (Builder $query, array $data) use (&$seen): Builder {
            $seen = $data;

            return $query;
        });

    schemaFilterTitles(schemaFilterTable([$filter]), 'filter[tags][any][]=one&filter[tags][any][]=&filter[tags][any][]=two');

    expect($seen)->toBe(['any' => ['one', 'two']]);
});

it('carries the applied schema state back on the wire as its own field map', function () {
    $request = Request::create('/posts?filter[published][from]=2026-02-01');
    app()->instance('request', $request);

    $node = schemaFilterTable([publishedRange()])->toNode();

    expect($node['props']['filters'][0]['value'])->toBe(['from' => '2026-02-01'])
        ->and(array_column($node['props']['rows'], 'title'))->toBe(['Beta', 'Gamma']);
});

it('carries no value key when nothing in the schema state survived', function () {
    $request = Request::create('/posts?filter[published][from]=');
    app()->instance('request', $request);

    $node = schemaFilterTable([publishedRange()])->toNode();

    expect($node['props']['filters'][0])->not->toHaveKey('value');
});

it('reads each built-in type under its Filament field name', function () {
    $base = schemaFilterTable([Filter::make('recent')->query(fn (Builder $query): Builder => $query->where('id', '<', 3))]);
    $ternary = schemaFilterTable([TernaryFilter::make('published_on')->nullable()]);
    $select = schemaFilterTable([SelectFilter::make('title')->options(['Alpha' => 'Alpha', 'Beta' => 'Beta'])]);

    expect(schemaFilterTitles($base, 'filter[recent][isActive]=1'))->toBe(['Alpha', 'Beta'])
        ->and(schemaFilterTitles($ternary, 'filter[published_on][value]=1'))->toBe(['Alpha', 'Beta', 'Gamma'])
        ->and(schemaFilterTitles($select, 'filter[title][value]=Beta'))->toBe(['Beta']);
});

it('reads a multiple select from a bracketed values array, not a comma', function () {
    $table = schemaFilterTable([SelectFilter::make('title')->options(['Alpha' => 'Alpha', 'Beta' => 'Beta', 'Gamma' => 'Gamma'])->multiple()]);

    expect(schemaFilterTitles($table, 'filter[title][values][]=Alpha&filter[title][values][]=Gamma'))->toBe(['Alpha', 'Gamma'])
        ->and(schemaFilterTitles($table, 'filter[title]=Alpha,Gamma'))->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('accepts a comma inside an option value now that the convention is retired', function () {
    $table = schemaFilterTable([SelectFilter::make('title')->options(['Alpha' => 'Alpha', 'Beta' => 'Beta'])->multiple()]);

    // No construction guard rejects a comma in an option value, since no convention reserves it.
    expect(fn () => schemaFilterTable([SelectFilter::make('title')->options(['a,b' => 'A and B'])->multiple()]))
        ->not->toThrow(InvalidArgumentException::class)
        ->and(schemaFilterTitles($table, 'filter[title][values][]=Beta'))->toBe(['Beta']);
});

it('still reads the filter-level explicit clear, which no field owns', function () {
    $table = schemaFilterTable([
        SelectFilter::make('title')->options(['Alpha' => 'Alpha', 'Beta' => 'Beta'])->default('Alpha'),
    ]);

    expect(schemaFilterTitles($table, ''))->toBe(['Alpha'])
        ->and(schemaFilterTitles($table, 'filter[title]='))->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('drops a pre-ADR-0051 scalar parameter rather than guessing at its field', function () {
    $table = schemaFilterTable([
        SelectFilter::make('title')->options(['Alpha' => 'Alpha', 'Beta' => 'Beta'])->default('Alpha'),
    ]);

    // A scalar is not an array, so the whitelist drops it and the filter falls back to its
    // default. It does not apply "Beta".
    expect(schemaFilterTitles($table, 'filter[title]=Beta'))->toBe(['Alpha']);
});

/**
 * A compound field in a filter schema. `parseSchemaState()` whitelists by the names the schema
 * serialized and accepts only scalars or lists of scalars, which cannot describe a repeater's
 * rows.
 *
 * Each compound field implements `ParsesFilterState` instead, so the whitelist is not widened: a
 * component owning a shape the whitelist cannot describe parses its own slice and refuses what it
 * does not accept.
 */
describe('a compound field in a filter schema', function (): void {
    it('constructs without complaint, which is the reason this is filed', function (): void {
        // The positive control for the drops below: a compound field is a legal filter schema, and
        // nothing refuses it at construction.
        $filter = Filter::make('tags')
            ->schema([Repeater::make('terms')->schema([TextInput::make('word')])])
            ->query(fn (Builder $query): Builder => $query);

        expect($filter->schemaFieldNames())->toBe(['terms', 'terms.0.word']);
    });

    it('keeps every row when the compound value arrives in its own shape', function (): void {
        $filter = Filter::make('tags')
            ->schema([Repeater::make('terms')->schema([TextInput::make('word')])])
            ->query(fn (Builder $query): Builder => $query);

        $parse = new ReflectionMethod($filter, 'parseSchemaState');

        // What the field's own wire contract submits (an array of row objects) resolves to itself,
        // normalised.
        expect($parse->invoke($filter, ['terms' => [['word' => 'alpha'], ['word' => 'beta']]]))
            ->toBe(['terms' => [['word' => 'alpha'], ['word' => 'beta']]]);
    });

    it('stops the dotted child names claiming a slice beside the owner', function (): void {
        $filter = Filter::make('tags')
            ->schema([Repeater::make('terms')->schema([TextInput::make('word')])])
            ->query(fn (Builder $query): Builder => $query);

        $parse = new ReflectionMethod($filter, 'parseSchemaState');

        // The dotted names are the field's CHILDREN, which the owner already
        // parsed; keeping them would put the same reader input in the state
        // twice under two spellings, and only one of them is the wire contract.
        expect($parse->invoke($filter, ['terms' => [['word' => 'alpha']], 'terms.0.word' => 'alpha']))
            ->toBe(['terms' => [['word' => 'alpha']]]);
    });

    it('refuses a compound value that is not the field\'s own shape', function (): void {
        $filter = Filter::make('tags')
            ->schema([Repeater::make('terms')->schema([TextInput::make('word')])])
            ->query(fn (Builder $query): Builder => $query);

        $parse = new ReflectionMethod($filter, 'parseSchemaState');

        // A list of scalars is what the scalar whitelist accepts, and here it must be refused
        // rather than silently reshaped: a repeater's rows are objects.
        expect($parse->invoke($filter, ['terms' => ['alpha', 'beta']]))->toBeNull();
    });

    // KeyValue is the member a guard keyed on Repeater and Builder would miss: it owns no subtree
    // state, so nothing about it looks compound.
    it('keeps a key-value map keyed, where the scalar whitelist flattened it', function (): void {
        $filter = Filter::make('meta')
            ->schema([KeyValue::make('pairs')])
            ->query(fn (Builder $query): Builder => $query);

        $parse = new ReflectionMethod($filter, 'parseSchemaState');

        expect($parse->invoke($filter, ['pairs' => ['env' => 'prod', 'tier' => 'gold']]))
            ->toBe(['pairs' => ['env' => 'prod', 'tier' => 'gold']]);
    });

    it('keeps a builder\'s typed blocks, which the whitelist resolved to nothing', function (): void {
        $filter = Filter::make('content')
            ->schema([OrielBuilder::make('blocks')->blocks([Block::make('heading')->schema([TextInput::make('text')])])])
            ->query(fn (Builder $query): Builder => $query);

        $parse = new ReflectionMethod($filter, 'parseSchemaState');

        expect($parse->invoke($filter, ['blocks' => [['type' => 'heading', 'data' => ['text' => 'alpha']]]]))
            ->toBe(['blocks' => [['type' => 'heading', 'data' => ['text' => 'alpha']]]]);
    });

    it('still carries a scalar filter field, so the whitelist itself is not broken', function (): void {
        // The positive control that keeps the three above from passing on a
        // whitelist that dropped everything.
        $filter = Filter::make('published')
            ->schema([TextInput::make('from')])
            ->query(fn (Builder $query): Builder => $query);

        $parse = new ReflectionMethod($filter, 'parseSchemaState');

        expect($parse->invoke($filter, ['from' => '2026-06-01']))->toBe(['from' => '2026-06-01']);
    });
});

describe('a field default in a filter schema', function (): void {
    $table = fn (): Table => schemaFilterTable([
        Filter::make('published')
            ->schema([
                Grid::make()->schema([
                    DatePicker::make('from')->default('2026-02-01'),
                    DatePicker::make('to')->default(fn (): string => '2026-04-01'),
                ]),
            ])
            ->query(publishedRangeQuery(...)),
    ]);

    // Through the middleware every Laravel application runs, which turns `filter[published]=` into
    // a present key holding null.
    $drawn = function (string $query) use ($table): array {
        $request = Request::create('/posts?'.$query);
        (new ConvertEmptyStringsToNull)->handle($request, fn () => null);
        app()->instance('request', $request);

        $props = $table()->toNode()['props'];

        return [array_column($props['rows'], 'title'), $props['filters'][0]['value'] ?? null];
    };

    it('filters by the defaults and shows them in the form while nobody touched it', function () use ($table, $drawn): void {
        expect($drawn(''))->toBe([['Beta'], ['from' => '2026-02-01', 'to' => '2026-04-01']])
            ->and($table()->toNode()['props']['filters'][0]['hasDefault'])->toBeTrue()
            ->and(schemaFilterTable([publishedRange()])->toNode()['props']['filters'][0])->not->toHaveKey('hasDefault');
    });

    it('applies nothing once the reader cleared the form', function () use ($drawn): void {
        expect($drawn('filter[published]='))->toBe([['Alpha', 'Beta', 'Gamma'], null])
            ->and($drawn('filter[published][from]=&filter[published][to]='))->toBe([['Alpha', 'Beta', 'Gamma'], null]);
    });

    it('reads a form the reader touched whole, a field left out being blank', function () use ($drawn): void {
        expect($drawn('filter[published][to]=2026-04-01'))->toBe([['Alpha', 'Beta'], ['to' => '2026-04-01']])
            ->and($drawn('filter[published][from]=2026-02-01&filter[published][to]='))->toBe([['Beta', 'Gamma'], ['from' => '2026-02-01']]);
    });
});

it('clears a defaulted select after Laravel has turned the empty value into null', function (): void {
    $request = Request::create('/posts?filter[title]=');
    (new ConvertEmptyStringsToNull)->handle($request, fn () => null);

    $table = schemaFilterTable([SelectFilter::make('title')->options(['Alpha' => 'Alpha'])->default('Alpha')]);

    expect($request->query())->toBe(['filter' => ['title' => null]])
        ->and($table->filteredQuery($request)->count())->toBe(3)
        ->and($table->filteredQuery(Request::create('/posts'))->count())->toBe(1);
});
