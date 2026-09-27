<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\FiltersTrigger;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\FiltersResetPosition;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\Indicator;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

/**
 * The filters-breadth doctrine on a real in-memory sqlite model, the TableResolutionTest pattern:
 * each type's application, the per-type value vocabulary, the registration guards, defaults with
 * the explicit-clear dialect, and the render == resolution property.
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

// multiple()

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

// Ternary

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

// The base filter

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
    // Values travel as a real bracketed array, so a comma is an ordinary character in an option
    // value, on a multiple select exactly as on a single one below.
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

// Relationship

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

// The filter's preload(), which is v5's own lever and v5's own default.

describe('the filter preload port (ADR-0061 V5)', function () {
    it('keeps a non-searchable relationship filter eager, because it renders its whole list', function () {
        $node = breadthTable([SelectFilter::make('team')->relationship('team', 'name')])->toNode();

        expect($node['props']['filters'][0]['options'])->toHaveCount(2)
            ->and($node['props']['filters'][0])->not->toHaveKey('lazyOptions');
    });

    it('makes a SEARCHABLE relationship filter lazy by default, v5s own default', function () {
        $wire = breadthTable([
            SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/teams'),
        ])->toNode()['props']['filters'][0];

        // No options ride the node.
        expect($wire['options'])->toBe([])
            ->and($wire['lazyOptions'])->toBeTrue()
            ->and($wire['searchable'])->toBeTrue()
            ->and($wire['optionsUrl'])->toBe('/teams');
    });

    it('embeds the options again on an explicit preload(), the positive control', function () {
        $wire = breadthTable([
            SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/teams')->preload(),
        ])->toNode()['props']['filters'][0];

        expect($wire['options'])->toHaveCount(2)
            ->and($wire)->not->toHaveKey('lazyOptions');
    });

    it('refuses a lazy filter with no endpoint to be lazy against', function () {
        breadthTable([SelectFilter::make('team')->relationship('team', 'name')->searchable()])->toNode();
    })->throws(InvalidArgumentException::class, 'it has none');

    it('refuses preload() without relationship()', function () {
        breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])->preload()])->toNode();
    })->throws(InvalidArgumentException::class, 'nothing to preload');

    it('refuses preload(false) without searchable()', function () {
        breadthTable([SelectFilter::make('team')->relationship('team', 'name')->preload(false)])->toNode();
    })->throws(InvalidArgumentException::class, 'would do nothing');

    it('still applies a lazy filter value, through the async whitelist opt-out', function () {
        $table = fn () => breadthTable([
            SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/teams'),
        ]);

        // The value applies even though no options rode the node: a lazy filter's declared list is
        // incomplete by design, as an optionsUrl filter's is.
        expect(breadthNames($table(), 'filter[team][value]=1'))->toBe(['Ada', 'Adele'])
            // And an unknown key still matches nothing, through whereHas.
            ->and(breadthNames($table(), 'filter[team][value]=999'))->toBe([]);
    });

    it('serves the filters own server-side search from the same declaration', function () {
        $filter = SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/teams');

        expect($filter->searchResults(new BreadthUser, 'desi'))->toBe([['value' => '2', 'label' => 'Design']])
            ->and($filter->searchResults(new BreadthUser, ''))->toHaveCount(2)
            // The scope travels with the search, not only with the preload.
            ->and(SelectFilter::make('team')
                ->relationship('team', 'name', fn (Builder $query) => $query->where('name', 'Platform'))
                ->searchable()
                ->optionsUrl('/teams')
                ->searchResults(new BreadthUser, 'desi'))->toBe([]);
    });

    it('caps one search page at optionsLimit and deliberately leaves the preload whole', function () {
        $wire = breadthTable([
            SelectFilter::make('team')->relationship('team', 'name')->optionsLimit(1),
        ])->toNode()['props']['filters'][0];

        // The preload is UNCAPPED, where v5 caps a searchable eager list: this
        // list doubles as the membership whitelist, and a truncated whitelist
        // would refuse values the filter really offers.
        expect($wire['options'])->toHaveCount(2)
            ->and(SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/x')->optionsLimit(1)
                ->searchResults(new BreadthUser, ''))->toHaveCount(1);
    });

    it('keeps the membership whitelist on a PRELOADED filter, even once a route rides beside it', function () {
        // Every searchable relationship filter gets an options route, so the whitelist gate must
        // not be "has no url", or a preloaded filter would silently accept any key.
        $eager = fn () => breadthTable([
            SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/teams')->preload(),
        ]);

        expect(breadthNames($eager(), 'filter[team][value]=999'))->toHaveCount(4)
            // The positive control: a real key still narrows.
            ->and(breadthNames($eager(), 'filter[team][value]=1'))->toBe(['Ada', 'Adele']);
    });

    it('sends the applied values own pair, so a lazy filter can still be named', function () {
        // With no options on the wire, the active-filter chip must still read the label ("Team:
        // Platform"), not the raw key ("Team: 1"). The field's selectedOptions guarantee, on a
        // filter.
        app()->instance('request', Request::create('/users?filter[team][value]=1'));

        $wire = breadthTable([
            SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/teams'),
        ])->toNode()['props']['filters'][0];

        expect($wire['options'])->toBe([])
            ->and($wire['selectedOptions'])->toBe([['value' => '1', 'label' => 'Platform']]);
    });

    it('omits selectedOptions on an eager filter, whose own options already name everything', function () {
        app()->instance('request', Request::create('/users?filter[team][value]=1'));

        $wire = breadthTable([
            SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/teams')->preload(),
        ])->toNode()['props']['filters'][0];

        expect($wire['options'])->toHaveCount(2)
            ->and($wire)->not->toHaveKey('selectedOptions');
    });

    it('resolves every member of a multiple lazy filter', function () {
        app()->instance('request', Request::create('/users?filter[team][values][]=1&filter[team][values][]=2'));

        $wire = breadthTable([
            SelectFilter::make('team')->relationship('team', 'name')->multiple()->searchable()->optionsUrl('/teams'),
        ])->toNode()['props']['filters'][0];

        expect($wire['selectedOptions'])->toBe([
            ['value' => '1', 'label' => 'Platform'],
            ['value' => '2', 'label' => 'Design'],
        ]);
    });

    it('never serializes optionsLimit, which is a server-side cap', function () {
        $wire = breadthTable([SelectFilter::make('team')->relationship('team', 'name')->optionsLimit(1)])->toNode()['props']['filters'][0];

        expect($wire)->not->toHaveKey('optionsLimit');
    });
});

// default() and the explicit-clear dialect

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

// The deferFilters wire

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

// The in-memory path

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

// Render == resolution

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

/**
 * The filter chrome: the trigger's label and icon, the Apply word, the clear-all word, and the
 * indicator suppression.
 *
 * Every assertion below is paired with the byte-identity control, because the whole claim of a
 * chrome bundle is that a table which asked for nothing is unchanged.
 */
describe('the filters chrome (ADR-0094)', function (): void {
    function filterChromeTable(): Table
    {
        return breadthTable([SelectFilter::make('role')->options(['dev' => 'Dev'])]);
    }

    it('leaves a table that customised nothing byte identical', function () {
        app()->instance('request', Request::create('/users'));

        $props = filterChromeTable()->toNode()['props'];

        expect($props)->not->toHaveKey('filtersTriggerIcon')
            ->and($props)->not->toHaveKey('hiddenFilterIndicators')
            ->and($props)->not->toHaveKey('filtersResetPosition')
            ->and($props['translations']['filters'])->toBe('Filters')
            ->and($props['translations']['clearFilters'])->toBe('Clear filters');
    });

    it('replaces the trigger label in place and carries only a moved icon', function () {
        app()->instance('request', Request::create('/users'));

        $props = filterChromeTable()
            ->filtersTriggerAction(fn (FiltersTrigger $trigger): FiltersTrigger => $trigger->label('Narrow this down')->icon('funnel'))
            ->toNode()['props'];

        expect($props['translations']['filters'])->toBe('Narrow this down')
            ->and($props['filtersTriggerIcon'])->toBe('funnel');
    });

    it('omits the icon when the closure left it where it was', function () {
        app()->instance('request', Request::create('/users'));

        $props = filterChromeTable()
            ->filtersTriggerAction(fn (FiltersTrigger $trigger): FiltersTrigger => $trigger->label('Narrow this down'))
            ->toNode()['props'];

        expect($props['translations']['filters'])->toBe('Narrow this down')
            ->and($props)->not->toHaveKey('filtersTriggerIcon');
    });

    it('refuses a trigger closure that returns anything but the trigger', function () {
        app()->instance('request', Request::create('/users'));

        expect(fn () => filterChromeTable()->filtersTriggerAction(fn (): string => 'Narrow this down')->toNode())
            ->toThrow(InvalidArgumentException::class, 'returns the trigger it was given');
    });

    it('replaces the three label-only words, each handed its own resolved default', function () {
        app()->instance('request', Request::create('/users'));

        $seen = [];

        $props = filterChromeTable()
            ->filtersApplyAction(function (string $default) use (&$seen): string {
                $seen['apply'] = $default;

                return 'Save filters to table';
            })
            ->filtersResetAction(function (string $default) use (&$seen): string {
                $seen['reset'] = $default;

                return 'Clear the form';
            })
            ->filtersRemoveAllAction(function (string $default) use (&$seen): string {
                $seen['removeAll'] = $default;

                return 'Start over';
            })
            ->toNode()['props'];

        expect($seen)->toBe(['apply' => 'Apply', 'reset' => 'Reset filters', 'removeAll' => 'Clear filters'])
            ->and($props['translations']['filtersApply'])->toBe('Save filters to table')
            ->and($props['translations']['filtersReset'])->toBe('Clear the form')
            ->and($props['translations']['clearFilters'])->toBe('Start over');
    });

    it('leaves the reset word localized until a closure replaces it', function () {
        app()->instance('request', Request::create('/users'));

        expect(filterChromeTable()->toNode()['props']['translations']['filtersReset'])->toBe('Reset filters')
            ->and(filterChromeTable()->filtersResetAction(null)->toNode()['props']['translations']['filtersReset'])->toBe('Reset filters')
            ->and(filterChromeTable()->filtersLayout(FiltersLayout::Modal)->filtersResetAction(fn (string $default): string => 'Clear the form')->toNode()['props']['translations']['filtersReset'])->toBe('Clear the form');
    });

    it('refuses a label closure that returns something that is not a word', function () {
        app()->instance('request', Request::create('/users'));

        expect(fn () => filterChromeTable()->filtersApplyAction(fn (): array => ['Save'])->toNode())
            ->toThrow(InvalidArgumentException::class, 'returns the replacement label as a string');

        expect(fn () => filterChromeTable()->filtersResetAction(fn (): ?string => null)->toNode())
            ->toThrow(InvalidArgumentException::class, 'A filtersResetAction() closure returns the replacement label as a string');

        expect(fn () => filterChromeTable()->filtersRemoveAllAction(fn (): string => '')->toNode())
            ->toThrow(InvalidArgumentException::class, 'returns the replacement label as a string');
    });

    it('carries the indicator suppression positively, and only when asked', function () {
        app()->instance('request', Request::create('/users'));

        expect(filterChromeTable()->hiddenFilterIndicators()->toNode()['props']['hiddenFilterIndicators'])->toBeTrue()
            ->and(filterChromeTable()->hiddenFilterIndicators(false)->toNode()['props'])->not->toHaveKey('hiddenFilterIndicators')
            ->and(filterChromeTable()->hiddenFilterIndicators(fn (): bool => true)->toNode()['props']['hiddenFilterIndicators'])->toBeTrue();
    });

    // Header is v5's default and so rides nowhere; only Footer does.
    it('carries the reset position only when it moved to the footer', function () {
        app()->instance('request', Request::create('/users'));

        expect(filterChromeTable()->filtersResetActionPosition(FiltersResetPosition::Footer)->toNode()['props']['filtersResetPosition'])->toBe('footer')
            ->and(filterChromeTable()->filtersResetActionPosition(fn (): FiltersResetPosition => FiltersResetPosition::Footer)->toNode()['props']['filtersResetPosition'])->toBe('footer')
            ->and(filterChromeTable()->filtersResetActionPosition(FiltersResetPosition::Header)->toNode()['props'])->not->toHaveKey('filtersResetPosition');
    });

    it('refuses a reset position on the modal layout, where the modal footer holds it', function () {
        app()->instance('request', Request::create('/users'));

        expect(fn () => filterChromeTable()->filtersLayout(FiltersLayout::Modal)->filtersResetActionPosition(FiltersResetPosition::Header)->toNode())
            ->toThrow(InvalidArgumentException::class, 'has no effect on FiltersLayout::Modal')
            // POSITIVE CONTROLS: the modal alone is fine, and so is the setter on the dropdown.
            ->and(filterChromeTable()->filtersLayout(FiltersLayout::Modal)->toNode()['props']['filtersLayout'])->toBe('modal')
            ->and(filterChromeTable()->filtersLayout(FiltersLayout::Dropdown)->filtersResetActionPosition(FiltersResetPosition::Footer)->toNode()['props']['filtersResetPosition'])->toBe('footer');
    });

    // A table with no filters draws no trigger, no Apply and no chip row, so it
    // has nothing to customise and must not acquire a key by asking.
    it('emits none of it on a table that declared no filters', function () {
        app()->instance('request', Request::create('/users'));

        $props = Table::make('users')
            ->query(BreadthUser::query())
            ->columns([TextColumn::make('name')])
            ->hiddenFilterIndicators()
            ->filtersResetActionPosition(FiltersResetPosition::Footer)
            ->toNode()['props'];

        expect($props)->not->toHaveKey('hiddenFilterIndicators')
            ->and($props)->not->toHaveKey('filtersTriggerIcon')
            ->and($props)->not->toHaveKey('filtersResetPosition');
    });
});

/*
 * The server writes every chip, from the applied value, in v5's shape. Each assertion that a chip
 * appears sits beside the request where it does not, because "no indicators key" is also what a
 * broken emitter produces.
 */
describe('server-authored indicators (ADR-0097)', function (): void {
    function indicatorsOf(Table $table, string $query, string $name): ?array
    {
        app()->instance('request', Request::create('/users?'.$query));

        foreach ($table->toNode()['props']['filters'] as $filter) {
            if ($filter['name'] === $name) {
                return $filter['indicators'] ?? null;
            }
        }

        return null;
    }

    it('names a single select value through its option label, and only while applied', function () {
        $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])]);

        expect(indicatorsOf($table, 'filter[role][value]=admin', 'role'))->toBe([['label' => 'Role: Admin']])
            ->and(indicatorsOf($table, '', 'role'))->toBeNull();
    });

    it('joins a multiple select into ONE chip, in the options own order', function () {
        $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member', 'editor' => 'Editor'])->multiple()]);

        expect(indicatorsOf($table, 'filter[role][values][]=editor&filter[role][values][]=admin', 'role'))->toBe([['label' => 'Role: Admin & Editor']])
            ->and(indicatorsOf($table, 'filter[role][values][]=editor&filter[role][values][]=member&filter[role][values][]=admin', 'role'))->toBe([['label' => 'Role: Admin, Member & Editor']]);
    });

    it('names a lazy relationship value through its related title', function () {
        $table = breadthTable([SelectFilter::make('team')->relationship('team', 'name')->searchable()->optionsUrl('/team-options')]);

        expect(indicatorsOf($table, 'filter[team][value]=2', 'team'))->toBe([['label' => 'Team: Design']]);
    });

    it('draws no chip for a value nothing on the server can name, as v5 does', function () {
        $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])->searchable()->optionsUrl('/role-options')]);

        expect(indicatorsOf($table, 'filter[role][value]=unlisted', 'role'))->toBeNull()
            // POSITIVE CONTROL: a declared value on the same filter is named.
            ->and(indicatorsOf($table, 'filter[role][value]=admin', 'role'))->toBe([['label' => 'Role: Admin']]);
    });

    it('prefixes a ternary with its label, and keeps the zero verdict', function () {
        $table = breadthTable([TernaryFilter::make('verified')->attribute('email_verified_at')->nullable()]);

        expect(indicatorsOf($table, 'filter[verified][value]=1', 'verified'))->toBe([['label' => 'Verified: Yes']])
            ->and(indicatorsOf($table, 'filter[verified][value]=0', 'verified'))->toBe([['label' => 'Verified: No']]);
    });

    it('labels a base filter with its label alone, or its indicator()', function () {
        $filter = fn () => Filter::make('active')->label('Active only')->query(fn (Builder $query): Builder => $query->where('active', true));

        expect(indicatorsOf(breadthTable([$filter()]), 'filter[active][isActive]=1', 'active'))->toBe([['label' => 'Active only']])
            ->and(indicatorsOf(breadthTable([$filter()->indicator('Active')]), 'filter[active][isActive]=1', 'active'))->toBe([['label' => 'Active']]);
    });

    it('uses a whole Indicator handed to indicator() as the chip, colour and all', function () {
        $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])->indicator(Indicator::make('Admins only')->color('danger')->removable(false))]);

        expect(indicatorsOf($table, 'filter[role][value]=admin', 'role'))->toBe([['label' => 'Admins only', 'color' => 'danger', 'removable' => false]]);
    });

    it('gives a schema filter no chip until its author writes one, as v5 does', function () {
        $filter = fn () => Filter::make('registered')
            ->schema([DatePicker::make('from'), DatePicker::make('until')])
            ->query(fn (Builder $query): Builder => $query);

        expect(indicatorsOf(breadthTable([$filter()]), 'filter[registered][from]=2026-01-01', 'registered'))->toBeNull()
            // A string key names the field its chip removes.
            ->and(indicatorsOf(breadthTable([$filter()->indicateUsing(fn (array $data): array => array_filter([
                'from' => isset($data['from']) ? 'From '.$data['from'] : null,
                'until' => isset($data['until']) ? 'Until '.$data['until'] : null,
            ]))]), 'filter[registered][from]=2026-01-01&filter[registered][until]=2026-02-01', 'registered'))
            ->toBe([['label' => 'From 2026-01-01', 'removeField' => 'from'], ['label' => 'Until 2026-02-01', 'removeField' => 'until']]);
    });

    it('hands indicateUsing() the applied state under v5 names, and the filter itself', function () {
        $seen = [];

        $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])->indicateUsing(function (array $data, array $state, SelectFilter $filter) use (&$seen): string {
            $seen = [$data, $state, $filter->name()];

            return 'Custom';
        })]);

        expect(indicatorsOf($table, 'filter[role][value]=admin', 'role'))->toBe([['label' => 'Custom']])
            ->and($seen)->toBe([['value' => 'admin'], ['value' => 'admin'], 'role']);
    });

    it('refuses a removeField() naming no field of the filter', function () {
        $filter = fn (string $field) => Filter::make('registered')
            ->schema([DatePicker::make('from')])
            ->query(fn (Builder $query): Builder => $query)
            ->indicateUsing(fn (): Indicator => Indicator::make('From')->removeField($field));

        expect(fn () => indicatorsOf(breadthTable([$filter('form')]), 'filter[registered][from]=2026-01-01', 'registered'))
            ->toThrow(InvalidArgumentException::class, 'removes the field "form", which the filter does not have')
            // POSITIVE CONTROL: the real field is accepted.
            ->and(indicatorsOf(breadthTable([$filter('from')]), 'filter[registered][from]=2026-01-01', 'registered'))
            ->toBe([['label' => 'From', 'removeField' => 'from']]);
    });

    // A compound field's schema names include its children ('terms.0.word'), which the filter's
    // state never keys by, so a chip naming one would remove nothing when clicked.
    it('refuses a removeField() naming a compound field\'s child, and accepts the field itself', function () {
        $filter = fn (string $field) => Filter::make('tags')
            ->schema([Repeater::make('terms')->schema([TextInput::make('word')])])
            ->query(fn (Builder $query): Builder => $query)
            ->indicateUsing(fn (): Indicator => Indicator::make('Tags')->removeField($field));

        expect(fn () => indicatorsOf(breadthTable([$filter('terms.0.word')]), 'filter[tags][terms][0][word]=api', 'tags'))
            ->toThrow(InvalidArgumentException::class, 'removes the field "terms.0.word"')
            ->and(indicatorsOf(breadthTable([$filter('terms')]), 'filter[tags][terms][0][word]=api', 'tags'))
            ->toBe([['label' => 'Tags', 'removeField' => 'terms']]);
    });

    // A schema filter APPLIES while absent (its closure can impose a default
    // range), so v5 asks it for chips then too; a filter that does nothing
    // while absent is not asked, because a chip there would describe nothing.
    it('asks a filter that applies while absent for its chips, and no other absent filter', function () {
        $table = breadthTable([
            Filter::make('registered')
                ->schema([DatePicker::make('from')])
                ->query(fn (Builder $query): Builder => $query)
                ->indicateUsing(fn (array $data): string => isset($data['from']) ? 'From '.$data['from'] : 'Last 30 days'),
            SelectFilter::make('role')->options(['admin' => 'Admin'])->indicateUsing(fn (): string => 'Never absent'),
        ]);

        expect(indicatorsOf($table, '', 'registered'))->toBe([['label' => 'Last 30 days']])
            ->and(indicatorsOf($table, '', 'role'))->toBeNull()
            // POSITIVE CONTROL: applied, the select is asked too.
            ->and(indicatorsOf($table, 'filter[role][value]=admin', 'role'))->toBe([['label' => 'Never absent']]);
    });

    it('still emits the indicators under hiddenFilterIndicators(), which hides only the row', function () {
        $table = breadthTable([SelectFilter::make('role')->options(['admin' => 'Admin'])])->hiddenFilterIndicators();

        expect(indicatorsOf($table, 'filter[role][value]=admin', 'role'))->toBe([['label' => 'Role: Admin']]);
    });
});
