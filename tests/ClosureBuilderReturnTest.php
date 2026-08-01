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

/**
 * A query-shaping closure may return the Builder, or return nothing and mutate
 * it in place. Both are idiomatic, and Filament v5 supports both through a
 * plain `?? $query` null coalesce.
 *
 * What v5 does NOT do is tolerate a non-null return of the wrong type: it
 * assigns whatever came back and fails later, confusingly. Oriel's
 * `$result instanceof Builder ? $result : $query` was more permissive still,
 * silently DISCARDING the wrong-typed return and running the unfiltered query.
 * A filter that quietly does not filter is the worst of the three outcomes.
 */
beforeEach(function () {
    Schema::create('closure_builder_models', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
});

afterEach(function () {
    Schema::dropIfExists('closure_builder_models');
});

it('accepts a query closure that returns the builder', function () {
    $filter = Filter::make('active')->query(fn (Builder $query): Builder => $query->where('active', true));

    expect($filter)->toBeInstanceOf(Filter::class);
});

it('accepts a query closure that returns nothing and mutates in place', function () {
    // The void style: the Builder is mutable, so the mutation lands even though
    // the closure returns null. This is the case the fallback exists for, and
    // it must keep working.
    $table = Table::make('t')
        ->query(ClosureBuilderModel::query())
        ->columns([TextColumn::make('name')])
        ->filters([Filter::make('active')->query(function (Builder $query): void {
            $query->where('name', 'kept');
        })]);

    $sql = $table->filteredQuery(Request::create('/t?filter[active][isActive]=1'))->toSql();

    // The mutation landed even though the closure returned null, which is the
    // whole reason the fallback exists.
    expect($sql)->toContain('"name" = ?');
});

it('refuses a query closure that returns the wrong type instead of silently ignoring it', function () {
    $table = Table::make('t')
        ->query(ClosureBuilderModel::query())
        ->columns([TextColumn::make('name')])
        ->filters([Filter::make('active')->query(fn (): string => 'oops')]);

    expect(fn () => $table->filteredQuery(Request::create('/t?filter[active][isActive]=1')))
        ->toThrow(InvalidArgumentException::class, 'must return an Eloquent builder or nothing');
});

class ClosureBuilderModel extends Model
{
    protected $table = 'closure_builder_models';

    protected $guarded = [];
}
