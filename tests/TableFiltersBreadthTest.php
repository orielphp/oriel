<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

/**
 * The ADR-0030 filters-breadth doctrine on a real in-memory sqlite model, the
 * TableResolutionTest pattern: each type's application, the per-type value
 * vocabulary (D2), the registration guards, defaults with the explicit-clear
 * dialect, and the render == resolution property.
 */
class BreadthTeam extends Model
{
    protected $table = 'breadth_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class BreadthUser extends Model
{
    protected $table = 'breadth_users';

    protected $guarded = [];

    public $timestamps = false;

    public function team(): BelongsTo
    {
        return $this->belongsTo(BreadthTeam::class, 'team_id');
    }
}

beforeEach(function () {
    Schema::create('breadth_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('breadth_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('role');
        $table->boolean('active')->default(false);
        $table->timestamp('email_verified_at')->nullable();
        $table->foreignId('team_id')->nullable();
    });

    BreadthTeam::insert([
        ['id' => 1, 'name' => 'Platform'],
        ['id' => 2, 'name' => 'Design'],
    ]);

    BreadthUser::insert([
        ['name' => 'Ada', 'role' => 'admin', 'active' => true, 'email_verified_at' => '2026-01-01 00:00:00', 'team_id' => 1],
        ['name' => 'Grace', 'role' => 'member', 'active' => true, 'email_verified_at' => null, 'team_id' => 2],
        ['name' => 'Katherine', 'role' => 'member', 'active' => false, 'email_verified_at' => '2026-01-02 00:00:00', 'team_id' => null],
        ['name' => 'Adele', 'role' => 'editor', 'active' => false, 'email_verified_at' => null, 'team_id' => 1],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('breadth_users');
    Schema::dropIfExists('breadth_teams');
});

function breadthTable(array $filters): Table
{
    return Table::make('users')
        ->query(BreadthUser::query())
        ->columns([TextColumn::make('name'), TextColumn::make('role')])
        ->filters($filters);
}

function breadthNames(Table $table, string $query): array
{
    $request = Request::create('/users?'.$query);
    $builder = $table->filteredQuery($request);

    return $builder->orderBy('id')->pluck('name')->all();
}

// D4: multiple()

it('applies a multiple select as whereIn over the comma convention', function () {
    $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member', 'editor' => 'Editor'])->multiple()]);

    expect(breadthNames($table, 'filter[role][values][]=admin&filter[role][values][]=editor'))->toBe(['Ada', 'Adele']);
});

it('drops unknown members and applies the valid remainder', function () {
    $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple()]);

    expect(breadthNames($table, 'filter[role][values][]=admin&filter[role][values][]=superuser'))->toBe(['Ada']);
});

it('reads an all-unknown multiple value as absent', function () {
    $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])->multiple()]);

    expect(breadthNames($table, 'filter[role][values][]=superuser&filter[role][values][]=hacker'))->toHaveCount(4);
});

it('serializes the multiple wire shape with the applied value list', function () {
    $request = Request::create('/users?filter[role][values][]=admin&filter[role][values][]=member');
    app()->instance('request', $request);

    $node = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple()])->toNode();

    expect($node['props']['filters'][0])
        ->toHaveKey('multiple', true)
        ->toHaveKey('value', ['values' => ['admin', 'member']]);
});

// D3: ternary

it('applies a ternary on a boolean column through both verdicts', function () {
    $table = fn () => breadthTable([TernaryFilter::make('active')]);

    expect(breadthNames($table(), 'filter[active][value]=1'))->toBe(['Ada', 'Grace'])
        ->and(breadthNames($table(), 'filter[active][value]=0'))->toBe(['Katherine', 'Adele'])
        ->and(breadthNames($table(), ''))->toHaveCount(4);
});

it('applies a nullable ternary as whereNotNull and whereNull', function () {
    $table = fn () => breadthTable([TernaryFilter::make('verified')->attribute('email_verified_at')->nullable()]);

    expect(breadthNames($table(), 'filter[verified][value]=1'))->toBe(['Ada', 'Katherine'])
        ->and(breadthNames($table(), 'filter[verified][value]=0'))->toBe(['Grace', 'Adele']);
});

it('ignores an out-of-vocabulary ternary token', function () {
    $table = breadthTable([TernaryFilter::make('active')]);

    expect(breadthNames($table, 'filter[active][value]=yes'))->toHaveCount(4);
});

it('never swallows the falsy ternary zero', function () {
    // empty('0') is true in PHP; the resolution must not consult truthiness.
    $request = Request::create('/users?filter[active][value]=0');
    app()->instance('request', $request);

    $node = breadthTable([TernaryFilter::make('active')])->toNode();

    expect($node['props']['filters'][0]['value'])->toBe(['value' => '0'])
        ->and(array_column($node['props']['rows'], 'name'))->toBe(['Katherine', 'Adele']);
});

it('routes custom queries through the three branches with the v5 injections', function () {
    $seen = [];

    $table = function () use (&$seen) {
        return breadthTable([
            TernaryFilter::make('verified')->queries(
                true: function (Builder $query, array $data) use (&$seen) {
                    $seen[] = ['true', $data];

                    return $query->whereNotNull('email_verified_at');
                },
                false: function (Builder $query, array $data) use (&$seen) {
                    $seen[] = ['false', $data];

                    return $query->whereNull('email_verified_at');
                },
                blank: function (Builder $query, array $data) use (&$seen) {
                    $seen[] = ['blank', $data];

                    return $query;
                },
            ),
        ]);
    };

    expect(breadthNames($table(), 'filter[verified][value]=1'))->toBe(['Ada', 'Katherine'])
        ->and(breadthNames($table(), 'filter[verified][value]=0'))->toBe(['Grace', 'Adele'])
        ->and(breadthNames($table(), ''))->toHaveCount(4)
        ->and($seen)->toBe([
            ['true', ['value' => true]],
            ['false', ['value' => false]],
            ['blank', ['value' => null]],
        ]);
});

// D1: the base filter

it('applies a base filter query closure only on the literal activation token', function () {
    $filter = fn () => Filter::make('verified_only')
        ->query(fn (Builder $query) => $query->whereNotNull('email_verified_at'));

    expect(breadthNames(breadthTable([$filter()]), 'filter[verified_only][isActive]=1'))->toBe(['Ada', 'Katherine'])
        ->and(breadthNames(breadthTable([$filter()]), 'filter[verified_only][isActive]=true'))->toHaveCount(4)
        ->and(breadthNames(breadthTable([$filter()]), 'filter[verified_only][isActive]=0'))->toHaveCount(4);
});

it('injects query, data, and state into the base filter closure', function () {
    $seen = null;

    $table = breadthTable([
        Filter::make('recent')->query(function (Builder $query, array $data, array $state) use (&$seen) {
            $seen = [$data, $state];

            return $query;
        }),
    ]);

    breadthNames($table, 'filter[recent][isActive]=1');

    expect($seen)->toBe([['isActive' => true], ['isActive' => true]]);
});

// Registration guards

it('rejects a base filter without a query closure', function () {
    breadthTable([Filter::make('recent')]);
})->throws(InvalidArgumentException::class, 'requires a query() closure');

it('allows a comma option value on a multiple select now that the URL rides a real bracketed array', function () {
    // ADR-0051 D4a retired the comma-joined `values` convention in favour of a
    // real bracketed array, so the guard that rejected a comma inside an
    // option value (reserved punctuation under the old convention) is gone
    // with it: a comma is an ordinary character in an option value now, on a
    // multiple select exactly as it already was on a single one below.
    expect(breadthTable([SelectFilter::make('tags')->options(['a,b' => 'A and B'])->multiple()]))->toBeInstanceOf(Table::class);
});

it('allows a comma option value on a single select', function () {
    expect(breadthTable([SelectFilter::make('tags')->options(['a,b' => 'A and B'])]))->toBeInstanceOf(Table::class);
});

it('rejects relationship combined with options', function () {
    breadthTable([SelectFilter::make('team')->relationship('team', 'name')->options(['1' => 'Platform'])]);
})->throws(InvalidArgumentException::class, 'either relationship() or options()');

it('rejects an empty relationship name', function () {
    SelectFilter::make('team')->relationship('', 'name');
})->throws(InvalidArgumentException::class, 'non-empty relationship name');

// D4: relationship

it('resolves relationship options at serialization and applies as whereHas', function () {
    $request = Request::create('/users?filter[team][value]=1');
    app()->instance('request', $request);

    $node = breadthTable([SelectFilter::make('team')->relationship('team', 'name')])->toNode();

    expect($node['props']['filters'][0]['options'])->toBe([
        ['value' => '1', 'label' => 'Platform'],
        ['value' => '2', 'label' => 'Design'],
    ])
        ->and(array_column($node['props']['rows'], 'name'))->toBe(['Ada', 'Adele']);
});

it('applies a multiple relationship filter as whereHas whereIn', function () {
    $table = breadthTable([SelectFilter::make('team')->relationship('team', 'name')->multiple()]);

    expect(breadthNames($table, 'filter[team][values][]=1&filter[team][values][]=2'))->toBe(['Ada', 'Grace', 'Adele']);
});

it('threads modifyQueryUsing into the options and the application', function () {
    $table = fn () => breadthTable([
        SelectFilter::make('team')->relationship('team', 'name', fn (Builder $query) => $query->where('name', 'Platform')),
    ]);

    $request = Request::create('/users');
    app()->instance('request', $request);

    $node = $table()->toNode();

    expect($node['props']['filters'][0]['options'])->toBe([['value' => '1', 'label' => 'Platform']])
        ->and(breadthNames($table(), 'filter[team][value]=2'))->toHaveCount(4);
});

it('rejects a relationship filter on a records table at resolution', function () {
    Table::make('static')
        ->columns([TextColumn::make('name')])
        ->filters([SelectFilter::make('team')->relationship('team', 'name')])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->toNode();
})->throws(InvalidArgumentException::class, 'requires a query() data source');

it('rejects an unknown relationship name at resolution', function () {
    breadthNames(breadthTable([SelectFilter::make('squad')->relationship('squad', 'name')]), '');
})->throws(InvalidArgumentException::class, 'unknown relationship');

// D4: default() and the explicit-clear dialect

it('applies a select default when the parameter is absent', function () {
    $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->default('member')]);

    expect(breadthNames($table, ''))->toBe(['Grace', 'Katherine']);
});

it('lets a present-but-empty parameter clear the default', function () {
    $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->default('member')]);

    expect(breadthNames($table, 'filter[role]='))->toHaveCount(4);
});

it('marks a defaulted filter on the wire and serializes its applied default', function () {
    $request = Request::create('/users');
    app()->instance('request', $request);

    $node = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])->default('admin')])->toNode();

    expect($node['props']['filters'][0])
        ->toHaveKey('hasDefault', true)
        ->toHaveKey('value', ['value' => 'admin']);
});

it('drops a default that fails the option whitelist', function () {
    $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])->default('superuser')]);

    expect(breadthNames($table, ''))->toHaveCount(4);
});

it('applies boolean defaults on the base filter and the ternary', function () {
    $base = breadthTable([
        Filter::make('verified_only')->query(fn (Builder $query) => $query->whereNotNull('email_verified_at'))->default(),
    ]);
    $ternary = breadthTable([TernaryFilter::make('active')->default(false)]);

    expect(breadthNames($base, ''))->toBe(['Ada', 'Katherine'])
        ->and(breadthNames($ternary, ''))->toBe(['Katherine', 'Adele']);
});

it('applies a multiple default list', function () {
    $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin', 'editor' => 'Editor'])->multiple()->default(['admin', 'editor'])]);

    expect(breadthNames($table, ''))->toBe(['Ada', 'Adele']);
});

// D5: deferFilters wire

it('omits liveFilters by default and emits it under deferFilters(false)', function () {
    $request = Request::create('/users');
    app()->instance('request', $request);

    $deferred = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])])->toNode();
    $live = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])])->deferFilters(false)->toNode();

    expect($deferred['props'])->not->toHaveKey('liveFilters')
        ->and($live['props']['liveFilters'])->toBeTrue()
        ->and($deferred['props']['translations'])->toHaveKey('filtersApply', 'Apply')
        ->and($live['props']['translations'])->not->toHaveKey('filtersApply');
});

// D7: the in-memory path

it('matches multiple and ternary filters in memory on the array path', function () {
    $table = Table::make('static')
        ->columns([TextColumn::make('name')])
        ->filters([
            SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple(),
            TernaryFilter::make('verified')->attribute('email_verified_at')->nullable(),
        ])
        ->records([
            ['_key' => '1', 'name' => 'Ada', 'role' => 'admin', 'email_verified_at' => '2026-01-01'],
            ['_key' => '2', 'name' => 'Grace', 'role' => 'member', 'email_verified_at' => null],
            ['_key' => '3', 'name' => 'Adele', 'role' => 'editor', 'email_verified_at' => '2026-01-02'],
        ]);

    expect($table->matchingKeys(Request::create('/static?filter[role][values][]=admin&filter[role][values][]=member')))->toBe(['1', '2'])
        ->and($table->matchingKeys(Request::create('/static?filter[role][values][]=admin&filter[role][values][]=member&filter[verified][value]=1')))->toBe(['1'])
        ->and($table->matchingKeys(Request::create('/static?filter[verified][value]=0')))->toBe(['2']);
});

it('throws loudly when an array table resolves a closure-backed filter in memory', function () {
    Table::make('static')
        ->columns([TextColumn::make('name')])
        ->filters([Filter::make('recent')->query(fn (Builder $query) => $query)])
        ->records([['_key' => '1', 'name' => 'Ada']])
        ->matchingKeys(Request::create('/static'));
})->throws(InvalidArgumentException::class, 'cannot resolve in memory');

// ADR-0022: render == resolution

it('keeps the serialized active set and the resolved set in agreement', function () {
    $request = Request::create('/users?filter[role][values][]=admin&filter[role][values][]=superuser&filter[active][value]=1&filter[bogus]=x');
    app()->instance('request', $request);

    $table = fn () => breadthTable([
        SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple(),
        TernaryFilter::make('active'),
    ]);

    $node = $table()->toNode();
    $rendered = array_column($node['props']['rows'], '_key');

    expect($table()->matchingKeys($request))->toBe($rendered)
        ->and($node['props']['filters'][0]['value'])->toBe(['values' => ['admin']])
        ->and($node['props']['filters'][1]['value'])->toBe(['value' => '1']);
});
