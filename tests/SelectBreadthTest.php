<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

/**
 * ADR-0031: the select breadth wire contract (multiple, searchable,
 * optionsUrl, searchDebounce, the combobox chrome), the relationship preload
 * and its model context, the edit-value guarantee (selectedOptions), the
 * server-side search behind the resource options route, and the filter-side
 * combobox, on a real in-memory sqlite model per the TableResolutionTest
 * pattern.
 */
class SelectBreadthRegion extends Model
{
    protected $table = 'select_breadth_regions';

    protected $guarded = [];

    public $timestamps = false;
}

class SelectBreadthTeam extends Model
{
    protected $table = 'select_breadth_teams';

    protected $guarded = [];

    public $timestamps = false;

    /** @var array<string, string> */
    protected $casts = ['meta' => 'array'];

    public function region(): BelongsTo
    {
        return $this->belongsTo(SelectBreadthRegion::class, 'region_id');
    }
}

class SelectBreadthUser extends Model
{
    protected $table = 'select_breadth_users';

    protected $guarded = [];

    public $timestamps = false;

    public function team(): BelongsTo
    {
        return $this->belongsTo(SelectBreadthTeam::class, 'team_id');
    }
}

class SelectBreadthUserResource extends Resource
{
    protected static ?string $model = SelectBreadthUser::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->label('Name'),
            Select::make('team_id')->label('Team')->relationship('team', 'name')->searchable(),
        ]);
    }

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(SelectBreadthUser::query())
            ->columns([TextColumn::make('name')])
            ->recordActions([
                Action::make('Edit')
                    ->action('/select-breadth-users/{key}')
                    ->schema([
                        Select::make('team_id')->label('Team')->relationship('team', 'name'),
                        Select::make('mentor_id')
                            ->label('Mentor')
                            ->getSearchResultsUsing(fn (string $search): array => SelectBreadthUser::query()
                                ->where('name', 'like', "%{$search}%")
                                ->pluck('name', 'id')
                                ->all())
                            ->optionsUrl('/already-explicit'),
                    ]),
            ]);
    }
}

beforeEach(function () {
    Schema::create('select_breadth_regions', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('select_breadth_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        // The second search column, deliberately holding a token NO name holds,
        // so a search that only ever reads the first column returns nothing.
        $table->string('code')->nullable();
        $table->json('meta')->nullable();
        $table->foreignId('region_id')->nullable();
    });

    Schema::create('select_breadth_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('team_id')->nullable();
    });

    SelectBreadthRegion::insert([
        ['id' => 1, 'name' => 'Nordics'],
        ['id' => 2, 'name' => 'Iberia'],
    ]);

    SelectBreadthTeam::insert([
        ['id' => 1, 'name' => 'Platform', 'code' => 'PLT', 'meta' => '{"tag":"core"}', 'region_id' => 1],
        ['id' => 2, 'name' => 'Design', 'code' => 'DSN', 'meta' => '{"tag":"craft"}', 'region_id' => 2],
        ['id' => 3, 'name' => 'Support', 'code' => 'SUP', 'meta' => '{"tag":"care"}', 'region_id' => 1],
    ]);

    SelectBreadthUser::insert([
        ['name' => 'Ada', 'team_id' => 1],
        ['name' => 'Grace', 'team_id' => 2],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('select_breadth_users');
    Schema::dropIfExists('select_breadth_teams');
    Schema::dropIfExists('select_breadth_regions');
});

describe('wire emission and minimisation', function () {
    it('keeps a plain select byte-identical: no flags, no chrome bag', function () {
        $props = Select::make('topic')->options(['a' => 'A'])->toNode()['props'];

        expect($props)->not->toHaveKeys(['multiple', 'searchable', 'optionsUrl', 'searchDebounce', 'selectedOptions', 'translations']);
    });

    it('emits multiple with the combobox chrome including the chip remove template', function () {
        $props = Select::make('roles')->options(['a' => 'A'])->multiple()->toNode()['props'];

        expect($props['multiple'])->toBeTrue()
            ->and($props['translations'])->toBe([
                'search_prompt' => 'Start typing to search…',
                'loading' => 'Loading…',
                'no_results' => 'No results found',
                'no_options' => 'No options',
                'remove' => 'Remove :label',
            ]);
    });

    it('omits multiple(false) and emits searchable chrome without the remove template', function () {
        $props = Select::make('topic')->options(['a' => 'A'])->multiple(false)->searchable()->toNode()['props'];

        expect($props)->not->toHaveKey('multiple')
            ->and($props['searchable'])->toBeTrue()
            ->and($props['translations'])->not->toHaveKey('remove');
    });

    it('emits optionsUrl (which alone gates the chrome) and a non-default searchDebounce, omitting the 1000ms default', function () {
        $async = Select::make('owner')->options(['a' => 'A'])->optionsUrl('/opts')->searchDebounce(300)->toNode()['props'];
        $defaulted = Select::make('owner')->options(['a' => 'A'])->searchable()->searchDebounce(1000)->toNode()['props'];

        expect($async['optionsUrl'])->toBe('/opts')
            ->and($async['searchDebounce'])->toBe(300)
            ->and($async)->toHaveKey('translations')
            ->and($defaulted)->not->toHaveKey('searchDebounce');
    });

    it('resolves the author chrome overrides over the localized defaults', function () {
        $props = Select::make('owner')
            ->options(['a' => 'A'])
            ->searchable()
            ->searchPrompt('Type a name')
            ->loadingMessage(fn (): string => 'Fetching…')
            ->noSearchResultsMessage('Nobody matches')
            ->noOptionsMessage('Nobody yet')
            ->toNode()['props'];

        expect($props['translations'])->toBe([
            'search_prompt' => 'Type a name',
            'loading' => 'Fetching…',
            'no_results' => 'Nobody matches',
            'no_options' => 'Nobody yet',
        ]);
    });
});

describe('default shapes', function () {
    it('serializes a list default under multiple and omits an empty list', function () {
        $props = Select::make('roles')->options(['a' => 'A', 'b' => 'B'])->multiple()->default(['a', 'b'])->toNode()['props'];
        $empty = Select::make('roles')->options(['a' => 'A'])->multiple()->default([])->toNode()['props'];

        expect($props['default'])->toBe(['a', 'b'])
            ->and($empty)->not->toHaveKey('default');
    });

    it('rejects a list default without multiple()', function () {
        Select::make('roles')->options(['a' => 'A'])->default(['a'])->toNode();
    })->throws(InvalidArgumentException::class, 'list default but is not multiple()');

    it('rejects a scalar default under multiple()', function () {
        Select::make('roles')->options(['a' => 'A'])->multiple()->default('a')->toNode();
    })->throws(InvalidArgumentException::class, 'requires a list default');

    it('fills a list through Form::fill onto a multiple select', function () {
        $select = Select::make('roles')->options(['a' => 'A', 'b' => 'B'])->multiple();
        Form::make('/x')->schema([$select])->fill(['roles' => ['b']]);

        expect($select->toNode()['props']['default'])->toBe(['b']);
    });
});

describe('the edit-value guarantee (selectedOptions)', function () {
    it('omits selectedOptions when the current value is among the options', function () {
        $props = Select::make('topic')->options(['a' => 'A'])->searchable()->default('a')->toNode()['props'];

        expect($props)->not->toHaveKey('selectedOptions');
    });

    it('resolves a missing single value through getOptionLabelUsing', function () {
        $props = Select::make('owner')
            ->options(['1' => 'Ada'])
            ->searchable()
            ->default(7)
            ->getOptionLabelUsing(fn (int $value): string => "User #{$value}")
            ->toNode()['props'];

        expect($props['selectedOptions'])->toBe([['value' => 7, 'label' => 'User #7']]);
    });

    it('resolves missing multiple values through getOptionLabelsUsing, dropping values the map omits', function () {
        $props = Select::make('teams')
            ->options(['a' => 'A'])
            ->multiple()
            ->default(['a', 'x', 'y'])
            ->getOptionLabelsUsing(fn (array $values): array => ['x' => 'Extra'])
            ->toNode()['props'];

        expect($props['selectedOptions'])->toBe([['value' => 'x', 'label' => 'Extra']]);
    });

    it('omits selectedOptions honestly when no label surface exists', function () {
        $props = Select::make('owner')->options(['a' => 'A'])->optionsUrl('/opts')->default('zz')->toNode()['props'];

        expect($props)->not->toHaveKey('selectedOptions');
    });

    it('resolves a relationship value outside a truncated preload through a targeted whereIn', function () {
        $select = Select::make('team_id')->relationship('team', 'name')->optionsLimit(1)->default(3);
        Form::make('/x')->schema([$select])->model(SelectBreadthUser::class);

        $props = $select->toNode()['props'];

        expect($props['options'])->toBe([['value' => 1, 'label' => 'Platform']])
            ->and($props['selectedOptions'])->toBe([['value' => 3, 'label' => 'Support']]);
    });
});

/**
 * preload() (ADR-0061 D1), BREAKING against ADR-0031's preload-by-construction.
 *
 * The eager half below was never pinned for a SEARCHABLE relationship select,
 * which is how a breaking change to it broke no test: the only two tests that
 * paired relationship() with searchable() called searchResults() directly or
 * asserted the injected url, and neither read the serialized options. Both modes
 * are pinned here so the next change to this gate is loud.
 */
describe('preload()', function () {
    it('does not embed the options of a searchable relationship select, and says so on the wire', function () {
        $select = Select::make('team_id')->relationship('team', 'name')->searchable()->optionsUrl('/teams/options');
        $select->resolveUsingModel(SelectBreadthUser::class);

        $props = $select->toNode()['props'];

        expect($props)->not->toHaveKey('options')
            ->and($props['lazyOptions'])->toBeTrue()
            ->and($props['optionsUrl'])->toBe('/teams/options');
    });

    it('embeds them again under preload(), with no lazy flag', function () {
        $select = Select::make('team_id')->relationship('team', 'name')->searchable()->optionsUrl('/teams/options')->preload();
        $select->resolveUsingModel(SelectBreadthUser::class);

        $props = $select->toNode()['props'];

        expect($props['options'])->toBe([
            ['value' => 1, 'label' => 'Platform'],
            ['value' => 2, 'label' => 'Design'],
            ['value' => 3, 'label' => 'Support'],
        ])->and($props)->not->toHaveKey('lazyOptions');
    });

    it('still embeds when the select is not searchable, which is v5s behaviour and needs no opt-in', function () {
        $select = Select::make('team_id')->relationship('team', 'name');
        $select->resolveUsingModel(SelectBreadthUser::class);

        $props = $select->toNode()['props'];

        expect($props['options'])->toHaveCount(3)
            ->and($props)->not->toHaveKey('lazyOptions');
    });

    it('keeps the edit-value guarantee in the lazy mode, resolving the selected pair with no options list', function () {
        $select = Select::make('team_id')->relationship('team', 'name')->searchable()->optionsUrl('/teams/options')->default(3);
        $select->resolveUsingModel(SelectBreadthUser::class);

        $props = $select->toNode()['props'];

        expect($props)->not->toHaveKey('options')
            ->and($props['selectedOptions'])->toBe([['value' => 3, 'label' => 'Support']]);
    });

    it('refuses a lazy relationship select with no endpoint to be lazy against', function () {
        $select = Select::make('team_id')->relationship('team', 'name')->searchable();
        $select->resolveUsingModel(SelectBreadthUser::class);

        $select->toNode();
    })->throws(InvalidArgumentException::class, 'does not preload');

    it('refuses preload() without relationship(), where v5 costs a round trip per open and changes nothing', function () {
        Select::make('status')->options(['a' => 'A'])->preload()->toNode();
    })->throws(InvalidArgumentException::class, 'nothing to preload');

    it('refuses preload(false) without searchable(), where v5 accepts it and does nothing', function () {
        $select = Select::make('team_id')->relationship('team', 'name')->preload(false);
        $select->resolveUsingModel(SelectBreadthUser::class);

        $select->toNode();
    })->throws(InvalidArgumentException::class, 'would do nothing');
});

describe('relationship() and model context', function () {
    it('preloads the related titleAttribute keyed by primary key with native value types', function () {
        $select = Select::make('team_id')->relationship('team', 'name');
        Form::make('/x')->schema([Section::make('Grouping')->schema([$select])])->model(SelectBreadthUser::class);

        expect($select->toNode()['props']['options'])->toBe([
            ['value' => 1, 'label' => 'Platform'],
            ['value' => 2, 'label' => 'Design'],
            ['value' => 3, 'label' => 'Support'],
        ]);
    });

    it('applies modifyQueryUsing to the preload', function () {
        $select = Select::make('team_id')->relationship('team', 'name', fn (Builder $query) => $query->where('name', 'like', 'P%'));
        Form::make('/x')->schema([$select])->model(SelectBreadthUser::class);

        expect($select->toNode()['props']['options'])->toBe([['value' => 1, 'label' => 'Platform']]);
    });

    it('throws without model context, naming Form::model()', function () {
        Select::make('team_id')->relationship('team', 'name')->toNode();
    })->throws(InvalidArgumentException::class, 'needs model context');

    it('throws on an unknown relationship name', function () {
        $select = Select::make('team_id')->relationship('squad', 'name');
        Form::make('/x')->schema([$select])->model(SelectBreadthUser::class);
        $select->toNode();
    })->throws(InvalidArgumentException::class, 'unknown relationship "squad"');

    it('rejects relationship() combined with options()', function () {
        Select::make('team_id')->options(['a' => 'A'])->relationship('team', 'name');
    })->throws(InvalidArgumentException::class, 'mutually exclusive');

    it('receives the table query model inside an action schema at serialization', function () {
        $node = SelectBreadthUserResource::table(Table::make('users'))->toNode();
        $fields = $node['props']['recordActions'][0]['children'];

        expect($fields[0]['props']['options'])->toBe([
            ['value' => 1, 'label' => 'Platform'],
            ['value' => 2, 'label' => 'Design'],
            ['value' => 3, 'label' => 'Support'],
        ]);
    });

    it('fails loudly for a relationship select in an action schema on a records() table', function () {
        Table::make('static')
            ->columns([TextColumn::make('name')])
            ->records([['_key' => '1', 'name' => 'Ada']])
            ->recordActions([
                Action::make('Edit')->action('/x/{key}')->schema([
                    Select::make('team_id')->relationship('team', 'name'),
                ]),
            ])
            ->toNode();
    })->throws(InvalidArgumentException::class, 'needs model context');
});

describe('the server-side search (ADR-0031 D2)', function () {
    it('serves getSearchResultsUsing with the search injection, normalized to pairs', function () {
        $select = Select::make('mentor')
            ->optionsUrl('/x')
            ->getSearchResultsUsing(fn (string $search): array => $search === 'gr' ? ['2' => 'Grace'] : []);

        // PHP coerces the int-like string key (ADR-0006: explicit pairs are
        // the escape hatch when the exact type matters).
        expect($select->searchResults('gr'))->toBe([['value' => 2, 'label' => 'Grace']])
            ->and($select->searchResults('zz'))->toBe([]);
    });

    it('runs the built-in relationship search with LIKE, limit, and modifyQueryUsing', function () {
        $select = Select::make('team_id')->relationship('team', 'name')->searchable()->optionsLimit(2);
        $select->resolveUsingModel(SelectBreadthUser::class);

        expect($select->searchResults('e'))->toBe([['value' => 2, 'label' => 'Design']])
            ->and($select->searchResults(''))->toHaveCount(2);
    });

    it('throws at serialization when getSearchResultsUsing has no URL to ride', function () {
        Select::make('mentor')->getSearchResultsUsing(fn (string $search): array => [])->toNode();
    })->throws(InvalidArgumentException::class, 'outside a resource context');
});

describe('the declared search columns (ADR-0061 V2)', function () {
    $searchable = function (array|bool $condition = true): Select {
        $select = Select::make('team_id')->relationship('team', 'name')->searchable($condition);
        $select->resolveUsingModel(SelectBreadthUser::class);

        return $select;
    };

    it('ORs the search across every declared column', function () use ($searchable) {
        // "dsn" is the Design team's CODE and no team's NAME, so a search that
        // only ever reads the first declared column comes back empty. This is
        // the ADR-0061 V2 mutation staging, asserted here at the SQL layer.
        expect($searchable(['name', 'code'])->searchResults('dsn'))
            ->toBe([['value' => 2, 'label' => 'Design']]);
    });

    it('still matches on the first column, so the OR is a union and not a swap', function () use ($searchable) {
        expect($searchable(['name', 'code'])->searchResults('platf'))
            ->toBe([['value' => 1, 'label' => 'Platform']]);
    });

    it('falls back to the relationship title attribute when no columns are declared', function () use ($searchable) {
        // The positive control for the fallback: identical results either way.
        expect($searchable()->searchResults('desi'))->toBe([['value' => 2, 'label' => 'Design']])
            ->and($searchable(['name'])->searchResults('desi'))->toBe([['value' => 2, 'label' => 'Design']]);
    });

    it('keeps the OR group nested, so it cannot leak past a sibling constraint', function () {
        // modifyQueryUsing narrows to region 1; "dsn" matches only the Design
        // team, which is region 2. An un-nested OR would resurrect it.
        $select = Select::make('team_id')
            ->relationship('team', 'name', fn (Builder $query): Builder => $query->where('region_id', 1))
            ->searchable(['name', 'code']);
        $select->resolveUsingModel(SelectBreadthUser::class);

        expect($select->searchResults('dsn'))->toBe([])
            ->and($select->searchResults('plt'))->toBe([['value' => 1, 'label' => 'Platform']]);
    });

    /**
     * REWRITTEN in ADR-0063, and the test it replaces is worth recording because
     * it asserted the defect as the feature. Its name read "so a search for %
     * matches nothing rather than everything" and it expected `[]` — but nothing
     * is the wrong answer too, and the reason it looked right is that no seeded
     * team held a metacharacter, so `[]` was ALSO what a correct implementation
     * returned. The assertion could not tell the two apart in either direction:
     * rule 11's shape, one level out.
     */
    it('matches a LIKE metacharacter literally, rather than as a wildcard or not at all', function () use ($searchable) {
        // Seeded here rather than in the shared fixture, so every other
        // assertion in this file keeps the option list it was written against.
        SelectBreadthTeam::insert([
            ['id' => 4, 'name' => 'Growth 50% off', 'code' => 'GR%', 'meta' => '{"tag":"pct"}', 'region_id' => 1],
            ['id' => 5, 'name' => 'Growth 50 percent off', 'code' => 'GRD', 'meta' => '{"tag":"decoy"}', 'region_id' => 1],
            ['id' => 6, 'name' => 'Ops_2000', 'code' => 'OP_', 'meta' => '{"tag":"score"}', 'region_id' => 1],
        ]);

        // Only the literal-% rows come back: not every row (unescaped) and not
        // none (escaped into a clause with no ESCAPE, which is what SQLite did).
        expect($searchable(['name', 'code'])->searchResults('%'))
            ->toBe([['value' => 4, 'label' => 'Growth 50% off']]);

        expect($searchable(['name', 'code'])->searchResults('_'))
            ->toBe([['value' => 6, 'label' => 'Ops_2000']]);

        // The decoy is what makes the mixed term non-degenerate: unescaped, the
        // inner `%` spans "percent" and returns both.
        expect($searchable(['name', 'code'])->searchResults('50% off'))
            ->toBe([['value' => 4, 'label' => 'Growth 50% off']]);

        // The positive control: every narrowing above is satisfied by a search
        // that returns nothing at all, so one assertion has to prove it still
        // finds ordinary text.
        expect($searchable(['name', 'code'])->searchResults('Growth'))
            ->toBe([
                ['value' => 4, 'label' => 'Growth 50% off'],
                ['value' => 5, 'label' => 'Growth 50 percent off'],
            ]);
    });

    it('traverses a dot through the relation, per the one Oriel dialect (D4)', function () use ($searchable) {
        // "iberia" lives on the REGION of the team, two models from the field.
        expect($searchable(['name', 'region.name'])->searchResults('iberi'))
            ->toBe([['value' => 2, 'label' => 'Design']]);
    });

    it('compiles a dot whose head is a JSON-cast attribute to the arrow form', function () use ($searchable) {
        expect($searchable(['meta.tag'])->searchResults('craft'))
            ->toBe([['value' => 2, 'label' => 'Design']]);
    });

    it('refuses a dot that names neither a relation nor a JSON-cast attribute', function () use ($searchable) {
        $searchable(['name', 'nope.name'])->searchResults('x');
    })->throws(InvalidArgumentException::class, 'neither a relation nor a JSON-cast attribute');

    it('never puts the columns on the wire: they are SQL and the client cannot use them', function () use ($searchable) {
        $props = $searchable(['name', 'code'])->preload()->toNode()['props'];

        expect($props['searchable'])->toBeTrue()
            ->and($props)->not->toHaveKeys(['searchColumns', 'searchable_columns']);
    });

    it('refuses searchable([]), which v5 accepts and silently matches everything', function () {
        Select::make('team_id')->searchable([]);
    })->throws(InvalidArgumentException::class, 'no columns to search');

    it('refuses declared columns with no relationship() for them to search', function () {
        Select::make('topic')->options(['a' => 'A'])->searchable(['name'])->toNode();
    })->throws(InvalidArgumentException::class, 'no relationship()');

    it('refuses declared columns beside getSearchResultsUsing, whose closure owns the whole search', function () {
        Select::make('team_id')
            ->relationship('team', 'name')
            ->searchable(['name'])
            ->getSearchResultsUsing(fn (string $search): array => [])
            ->optionsUrl('/x')
            ->toNode();
    })->throws(InvalidArgumentException::class, 'would never run');

    it('lets a later bool searchable() clear the columns, as v5 does', function () {
        $select = Select::make('team_id')->relationship('team', 'name')->searchable(['code'])->searchable();
        $select->resolveUsingModel(SelectBreadthUser::class);

        expect($select->searchColumns())->toBe(['name'])
            ->and($select->searchResults('dsn'))->toBe([]);
    });
});

describe('the resource async plumbing', function () {
    it('injects the options route URL into async selects on the resource form and table', function () {
        SelectBreadthUserResource::routes();

        $form = SelectBreadthUserResource::form(Form::make('/x'));
        SelectBreadthUserResource::prepareForm($form);

        $team = $form->findAsyncSelect('team_id');

        expect($team)->not->toBeNull()
            ->and($team->toNode()['props']['optionsUrl'])->toBe('/select-breadth-users/options/team_id');

        // The explicit optionsUrl on the table's mentor select is untouched.
        $node = SelectBreadthUserResource::getTable()->toNode();
        $mentor = $node['props']['recordActions'][0]['children'][1];

        expect($mentor['props']['optionsUrl'])->toBe('/already-explicit');
    });

    it('serves pairs through the options route and 404s the rest', function () {
        SelectBreadthUserResource::routes();

        $this->get('/select-breadth-users/options/team_id?search=des')
            ->assertOk()
            ->assertExactJson([['value' => 2, 'label' => 'Design']]);

        // The mentor select lives on the table's action schema.
        $this->get('/select-breadth-users/options/mentor_id?search=gra')
            ->assertOk()
            ->assertExactJson([['value' => 2, 'label' => 'Grace']]);

        // Unknown fields and non-async fields 404.
        $this->get('/select-breadth-users/options/nope')->assertNotFound();
        $this->get('/select-breadth-users/options/name')->assertNotFound();
    });
});

describe('filter-side searchable (ADR-0031 D7)', function () {
    it('emits searchable and optionsUrl on the wire object', function () {
        $wire = SelectFilter::make('team')->searchable()->optionsUrl(fn (): string => '/teams/options')->toArray();

        expect($wire['searchable'])->toBeTrue()
            ->and($wire['optionsUrl'])->toBe('/teams/options');
    });

    it('keeps the membership whitelist for a declared-options searchable filter', function () {
        $filter = SelectFilter::make('role')->options(['admin' => 'Admin'])->searchable();

        expect($filter->parseState(['value' => 'admin']))->toBe('admin')
            ->and($filter->parseState(['value' => 'bogus']))->toBeNull();
    });

    it('applies async filter values as bound parameters without the membership check', function () {
        $single = SelectFilter::make('team')->optionsUrl('/teams/options');
        $multi = SelectFilter::make('team')->optionsUrl('/teams/options')->multiple();

        expect($single->parseState(['value' => '42']))->toBe('42')
            ->and($multi->parseState(['values' => ['1', '1', '', '7']]))->toBe(['1', '7'])
            ->and($multi->parseState(['values' => []]))->toBeNull()
            ->and($multi->parseState([]))->toBeNull()
            ->and($single->supportsInMemory())->toBeFalse()
            ->and(SelectFilter::make('team')->optionsUrl('/x')->default('9')->defaultValue())->toBe('9');
    });

    it('gates the filter combobox chrome in the table translations bag', function () {
        $searchable = Table::make('a')
            ->columns([TextColumn::make('name')])
            ->records([['_key' => '1', 'name' => 'Ada']])
            ->filters([SelectFilter::make('role')->options(['a' => 'A'])->searchable()])
            ->toNode()['props']['translations'];

        $plain = Table::make('b')
            ->columns([TextColumn::make('name')])
            ->records([['_key' => '1', 'name' => 'Ada']])
            ->filters([SelectFilter::make('role')->options(['a' => 'A'])])
            ->toNode()['props']['translations'];

        expect($searchable)->toHaveKeys(['filterSearchPrompt', 'filterLoading', 'filterNoResults', 'filterNoOptions'])
            ->and($plain)->not->toHaveKeys(['filterSearchPrompt', 'filterLoading', 'filterNoResults', 'filterNoOptions']);
    });
});
