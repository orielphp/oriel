<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\BaseFilter;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;
use Oriel\Oriel\Schema\Filters\TrashedFilter;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

/**
 * Filters as components, v5's BaseFilter: visible()/hidden() take a filter out of the table's
 * declared set, columnSpan() sizes it in the filters form, and configureUsing() sets a house
 * default.
 */
class FcMember extends Model
{
    protected $table = 'fc_members';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('fc_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('role');
    });

    FcMember::insert([
        ['name' => 'Ada', 'role' => 'admin'],
        ['name' => 'Grace', 'role' => 'member'],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('fc_members');
    BaseFilter::flushConfiguration();
});

function fcTable(BaseFilter ...$filters): Table
{
    return Table::make('members')
        ->query(FcMember::query())
        ->columns([TextColumn::make('name')])
        ->filters($filters);
}

function fcRoleFilter(): SelectFilter
{
    return SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member']);
}

describe('visible() and hidden()', function (): void {
    it('drops a hidden filter from the wire, from its whitelist and from the query', function (): void {
        $request = Request::create('/members?filter[role][value]=admin');
        app()->instance('request', $request);

        $hidden = fcTable(fcRoleFilter()->hidden(), TernaryFilter::make('verified'));

        expect(array_column($hidden->toNode()['props']['filters'], 'name'))->toBe(['verified'])
            ->and($hidden->filteredQuery($request)?->pluck('name')->all())->toBe(['Ada', 'Grace']);

        // POSITIVE CONTROL: visible, the same parameter applies.
        $visible = fcTable(fcRoleFilter(), TernaryFilter::make('verified'));

        expect(array_column($visible->toNode()['props']['filters'], 'name'))->toBe(['role', 'verified'])
            ->and($visible->filteredQuery($request)?->pluck('name')->all())->toBe(['Ada']);
    });

    it('omits the filters prop once every filter is hidden', function (): void {
        app()->instance('request', Request::create('/members'));

        expect(fcTable(fcRoleFilter()->visible(false))->toNode()['props'])->not->toHaveKey('filters')
            ->and(fcTable(fcRoleFilter()->visible())->toNode()['props'])->toHaveKey('filters');
    });

    it('lets hidden() win over visible(), as v5 does, and resolves a closure against the request', function (): void {
        app()->instance('request', Request::create('/members?admin=1'));

        expect(fcRoleFilter()->hidden()->visible()->isHidden())->toBeTrue()
            ->and(fcRoleFilter()->hidden(false)->visible(false)->isHidden())->toBeTrue()
            ->and(fcRoleFilter()->visible(fn (Request $request): bool => $request->boolean('admin'))->isVisible())->toBeTrue()
            ->and(fcRoleFilter()->hidden(fn (SelectFilter $filter): bool => $filter->name() === 'role')->isHidden())->toBeTrue()
            ->and(fcRoleFilter()->isVisible())->toBeTrue();
    });
});

describe('columnSpan()', function (): void {
    it('carries a span other than one, in the shared grid vocabulary', function (): void {
        expect(fcRoleFilter()->columnSpan(2)->toArray()['columnSpan'])->toBe(2)
            ->and(TernaryFilter::make('verified')->columnSpan(['md' => 2, 'xl' => 3])->toArray()['columnSpan'])->toBe(['md' => 2, 'xl' => 3])
            ->and(Filter::make('recent')->columnSpanFull()->toArray()['columnSpan'])->toBe(['default' => 'full'])
            ->and(fcRoleFilter()->columnSpan(fn (): int => 3)->toArray()['columnSpan'])->toBe(3);
    });

    it('omits the default span, which a query builder takes as the full row', function (): void {
        expect(fcRoleFilter()->toArray())->not->toHaveKey('columnSpan')
            ->and(fcRoleFilter()->columnSpan(1)->toArray())->not->toHaveKey('columnSpan')
            ->and(fcRoleFilter()->columnSpan(fn (): null => null)->toArray())->not->toHaveKey('columnSpan');

        $queryBuilder = fn (): QueryBuilder => QueryBuilder::make()->constraints([TextConstraint::make('name')]);

        expect($queryBuilder()->toArray())->not->toHaveKey('columnSpan')
            ->and($queryBuilder()->columnSpanFull()->toArray())->not->toHaveKey('columnSpan')
            ->and($queryBuilder()->columnSpan(1)->toArray()['columnSpan'])->toBe(1);
    });

    it('refuses a span outside the vocabulary, at the call or from a closure', function (): void {
        expect(fn () => fcRoleFilter()->columnSpan(13))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn () => fcRoleFilter()->columnSpan(fn (): bool => true)->toArray())
            ->toThrow(InvalidArgumentException::class, 'The columnSpan() closure on the filter "role" must resolve to an integer, a string, a breakpoint array, or null, got bool.');

        // POSITIVE CONTROL: the top of the vocabulary is accepted.
        expect(fcRoleFilter()->columnSpan(12)->toArray()['columnSpan'])->toBe(12);
    });
});

describe('configureUsing()', function (): void {
    it('applies a type default inside make(), which a chained setter still overrides', function (): void {
        SelectFilter::configureUsing(fn (SelectFilter $filter): SelectFilter => $filter->searchable());

        expect(fcRoleFilter()->toArray()['searchable'])->toBeTrue()
            ->and(fcRoleFilter()->searchable(false)->toArray())->not->toHaveKey('searchable')
            // A sibling type is untouched.
            ->and(TernaryFilter::make('verified')->toArray())->not->toHaveKey('searchable');
    });

    it('lets a configured default win over TrashedFilter\'s own, as v5 runs setUp() before configure()', function (): void {
        // POSITIVE CONTROL: unconfigured, the trashed defaults stand.
        expect(TrashedFilter::make()->toArray()['placeholder'])->toBe('Without deleted records');

        TernaryFilter::configureUsing(fn (TernaryFilter $filter): TernaryFilter => $filter->placeholder('Any state'));

        expect(TrashedFilter::make()->toArray()['placeholder'])->toBe('Any state')
            ->and(TrashedFilter::make()->toArray()['label'])->toBe('Deleted records')
            ->and(TrashedFilter::make()->placeholder('Live only')->toArray()['placeholder'])->toBe('Live only');
    });

    it('reaches every filter type from the base, the query builder included', function (): void {
        BaseFilter::configureUsing(fn (BaseFilter $filter): BaseFilter => $filter->columnSpan(2));

        expect(fcRoleFilter()->toArray()['columnSpan'])->toBe(2)
            ->and(Filter::make('recent')->query(fn (Builder $query): Builder => $query)->toArray()['columnSpan'])->toBe(2)
            ->and(QueryBuilder::make()->constraints([TextConstraint::make('name')])->toArray()['columnSpan'])->toBe(2);

        BaseFilter::flushConfiguration();

        // POSITIVE CONTROL: flushed, the default is back.
        expect(fcRoleFilter()->toArray())->not->toHaveKey('columnSpan');
    });
});
