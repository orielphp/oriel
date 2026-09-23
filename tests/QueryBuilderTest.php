<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\QueryBuilder\BooleanConstraint;
use Oriel\Oriel\Schema\QueryBuilder\Constraint;
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;
use Oriel\Oriel\Schema\QueryBuilder\NumberConstraint;
use Oriel\Oriel\Schema\QueryBuilder\RelationshipConstraint;
use Oriel\Oriel\Schema\QueryBuilder\RuleTree;
use Oriel\Oriel\Schema\QueryBuilder\SelectConstraint;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

/**
 * ADR-0054, the query builder's first slice. The boundary (D2) is the subject
 * of most of this file: a client's rule tree is a claim, and every refusal here
 * ships beside the positive control that proves the refusal is the boundary
 * rather than broken plumbing.
 */
class QbProject extends Model
{
    protected $table = 'qb_projects';

    protected $guarded = [];

    public $timestamps = false;

    /**
     * @return HasMany<QbTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(QbTask::class, 'project_id');
    }

    /**
     * The unsupported side of the aggregate check: an aggregate sub-select is
     * only correlated for has-one/has-many and belongs-to-many.
     *
     * @return BelongsTo<QbProject, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'id');
    }
}

class QbTask extends Model
{
    protected $table = 'qb_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    Schema::create('qb_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('status');
        $table->integer('budget')->nullable();
        $table->boolean('is_featured')->default(false);
        $table->date('due_date')->nullable();
    });

    QbProject::insert([
        ['name' => 'Apollo api', 'status' => 'planned', 'budget' => 1000, 'is_featured' => false, 'due_date' => '2026-01-10'],
        ['name' => 'Borealis', 'status' => 'active', 'budget' => 8000, 'is_featured' => true, 'due_date' => '2026-06-30'],
        ['name' => 'Cygnus api', 'status' => 'active', 'budget' => 5000, 'is_featured' => false, 'due_date' => null],
    ]);

    // ADR-0054 slice 2. THREE / ONE / ZERO related rows, so has, doesn't-have
    // and every count comparison return DIFFERENT sets. Staging where they
    // agreed would pass just as happily on a compiler that had lost the
    // difference between them, which is the same trap the OR staging avoids.
    Schema::create('qb_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
        $table->integer('estimate')->nullable();
    });

    QbTask::insert([
        ['project_id' => 1, 'title' => 'Design', 'estimate' => 10],
        ['project_id' => 1, 'title' => 'Build', 'estimate' => 20],
        ['project_id' => 1, 'title' => 'Ship', 'estimate' => 30],
        ['project_id' => 2, 'title' => 'Spike', 'estimate' => 5],
    ]);
});

afterEach(function () {
    Schema::dropIfExists('qb_tasks');
    Schema::dropIfExists('qb_projects');
});

/**
 * @return array<string, Constraint>
 */
function qbConstraints(): array
{
    return [
        'name' => TextConstraint::make('name'),
        'budget' => NumberConstraint::make('budget')->integer()->nullable(),
        'is_featured' => BooleanConstraint::make('is_featured'),
        'due_date' => DateConstraint::make('due_date')->nullable(),
        'status' => SelectConstraint::make('status')->options([
            'planned' => 'Planned',
            'active' => 'Active',
        ]),
    ];
}

function qbTree(mixed $raw, int $maxRules = RuleTree::DEFAULT_MAX_RULES, int $maxDepth = RuleTree::DEFAULT_MAX_NESTING_DEPTH): RuleTree
{
    return RuleTree::fromState($raw, qbConstraints(), $maxRules, $maxDepth);
}

function qbSql(mixed $raw): string
{
    return qbTree($raw)->apply(QbProject::query())->toSql();
}

/**
 * @return list<string>
 */
function qbNames(mixed $raw): array
{
    return qbTree($raw)->apply(QbProject::query())->orderBy('name')->pluck('name')->all();
}

function qbFilterTable(array $filters): Table
{
    return Table::make('projects')
        ->query(QbProject::query())
        ->columns([TextColumn::make('name')])
        ->filters($filters);
}

// --------------------------------------------------------------------------
// D2 — the boundary. Every refusal, each beside its positive control.
// --------------------------------------------------------------------------

describe('the compilation boundary refuses a tree whole', function (): void {
    it('refuses a constraint the author never declared, and applies the corrected tree', function (): void {
        $crafted = [['type' => 'password_hash', 'operator' => 'contains', 'settings' => ['text' => 'a']]];

        expect(fn (): string => qbSql($crafted))
            ->toThrow(InvalidRuleTree::class, 'names the constraint "password_hash", which this query builder does not offer');

        // The positive control: the same tree with that one rule corrected DOES
        // apply, and narrows. Without it, the refusal above would pass just as
        // happily on a boundary that refuses everything.
        expect(qbNames([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'api']]]))
            ->toBe(['Apollo api', 'Cygnus api']);
    });

    it('refuses an operator the constraint does not offer, and applies the corrected tree', function (): void {
        expect(fn (): string => qbSql([['type' => 'name', 'operator' => 'isMin', 'settings' => ['number' => 1]]]))
            ->toThrow(InvalidRuleTree::class, 'names the operator "isMin", which the constraint "name" does not offer');

        expect(qbNames([['type' => 'budget', 'operator' => 'isMin', 'settings' => ['number' => '5000']]]))
            ->toBe(['Borealis', 'Cygnus api']);
    });

    it('refuses isFilled on a constraint that is not nullable, and offers it on one that is', function (): void {
        expect(fn (): string => qbSql([['type' => 'name', 'operator' => 'isFilled']]))
            ->toThrow(InvalidRuleTree::class, 'does not offer');

        expect(qbNames([['type' => 'due_date', 'operator' => 'isFilled']]))
            ->toBe(['Apollo api', 'Borealis']);
    });

    it('refuses a settings key the operator does not declare', function (): void {
        expect(fn (): string => qbSql([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'api', 'column' => 'password']]]))
            ->toThrow(InvalidRuleTree::class, 'must carry exactly the settings text');
    });

    it('refuses an incomplete rule rather than dropping it (D4b)', function (): void {
        // The client never submits this: an incomplete rule is local UI state.
        // One that arrives anyway is refused, because dropping it would return
        // rows the request asked to exclude.
        expect(fn (): string => qbSql([['type' => 'name', 'operator' => 'contains']]))
            ->toThrow(InvalidRuleTree::class, 'must carry exactly the settings text');

        expect(fn (): string => qbSql([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => '']]]))
            ->toThrow(InvalidRuleTree::class, 'must be a non-empty string');
    });

    it('refuses an unknown key on a rule', function (): void {
        expect(fn (): string => qbSql([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'a'], 'raw' => '1']]))
            ->toThrow(InvalidRuleTree::class, 'carries the unknown key "raw"');
    });

    it('refuses a value that does not match its setting kind', function (): void {
        expect(fn (): string => qbSql([['type' => 'budget', 'operator' => 'isMin', 'settings' => ['number' => 'DROP']]]))
            ->toThrow(InvalidRuleTree::class, 'must be a whole number');

        expect(fn (): string => qbSql([['type' => 'budget', 'operator' => 'isMin', 'settings' => ['number' => '10.5']]]))
            ->toThrow(InvalidRuleTree::class, 'must be a whole number');

        expect(fn (): string => qbSql([['type' => 'due_date', 'operator' => 'isDate', 'settings' => ['date' => '30/06/2026']]]))
            ->toThrow(InvalidRuleTree::class, 'must be a Y-m-d date');

        expect(qbNames([['type' => 'due_date', 'operator' => 'isDate', 'settings' => ['date' => '2026-06-30']]]))
            ->toBe(['Borealis']);
    });

    it('refuses a select value outside the declared options, where v5 binds it unchecked', function (): void {
        expect(fn (): string => qbSql([['type' => 'status', 'operator' => 'is', 'settings' => ['value' => 'archived']]]))
            ->toThrow(InvalidRuleTree::class, 'declared options');

        expect(qbNames([['type' => 'status', 'operator' => 'is', 'settings' => ['value' => 'active']]]))
            ->toBe(['Borealis', 'Cygnus api']);
    });

    it('refuses a malformed shape at every level', function (): void {
        expect(fn (): string => qbSql('rules'))->toThrow(InvalidRuleTree::class, 'a list of rules');
        expect(fn (): string => qbSql([2 => ['type' => 'name']]))->toThrow(InvalidRuleTree::class, 'a list of rules');
        expect(fn (): string => qbSql(['nope']))->toThrow(InvalidRuleTree::class, 'is not a rule object');
        expect(fn (): string => qbSql([['operator' => 'contains']]))->toThrow(InvalidRuleTree::class, 'carries no constraint type');
        expect(fn (): string => qbSql([['type' => 'or']]))->toThrow(InvalidRuleTree::class, 'groups must be a list');
        expect(fn (): string => qbSql([['type' => 'or', 'groups' => [['rules' => []]]]]))->toThrow(InvalidRuleTree::class, 'joins at least two');
        expect(fn (): string => qbSql([['type' => 'or', 'groups' => [['x' => []], ['rules' => []]]]]))->toThrow(InvalidRuleTree::class, 'exactly a "rules" list');
    });

    it('bounds depth and rule count BY DEFAULT, where v5 leaves both null', function (): void {
        $nest = static function (int $depth) use (&$nest): array {
            $leaf = [['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'api']]];

            return $depth === 0
                ? $leaf
                : [['type' => 'or', 'groups' => [['rules' => $nest($depth - 1)], ['rules' => $leaf]]]];
        };

        // Depth 3 is the default bound and passes; depth 4 does not.
        expect(qbTree($nest(2))->ruleCount())->toBe(3);
        expect(fn (): RuleTree => qbTree($nest(3)))->toThrow(InvalidRuleTree::class, 'nests deeper than the 3 levels');

        $many = array_fill(0, 26, ['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'a']]);
        expect(fn (): RuleTree => qbTree($many))->toThrow(InvalidRuleTree::class, 'more than the 25 rules');
        expect(qbTree(array_slice($many, 0, 25))->ruleCount())->toBe(25);
    });

    /**
     * REWRITTEN in ADR-0063. The expectation was `[]`, which was the SQLite
     * symptom of the escape defect rather than the intended answer: this
     * constraint escaped with `addcslashes` and emitted no `ESCAPE` clause, so
     * the term matched nothing. No seeded project held a metacharacter, so `[]`
     * was also what a correct compiler returned and the assertion could not tell
     * the two apart. v5's own behaviour, which the old comment described
     * correctly, is the third state: it passes `%` through and matches every row.
     */
    it('matches a LIKE wildcard a submitted value carries literally, where v5 passes it through', function (): void {
        QbProject::insert([
            ['name' => 'Delta 50% off', 'status' => 'active', 'budget' => 10, 'is_featured' => false, 'due_date' => null],
            ['name' => 'Delta 50 percent off', 'status' => 'active', 'budget' => 10, 'is_featured' => false, 'due_date' => null],
            ['name' => 'Echo_1', 'status' => 'active', 'budget' => 10, 'is_featured' => false, 'due_date' => null],
        ]);

        expect(qbNames([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => '%']]]))
            ->toBe(['Delta 50% off']);

        expect(qbNames([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => '_']]]))
            ->toBe(['Echo_1']);

        // The decoy separates a literal `%` from the wildcard expansion.
        expect(qbNames([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => '50% off']]]))
            ->toBe(['Delta 50% off']);

        // startsWith and endsWith wrap the term on one side only, so each
        // composes the escape with a different pattern and needs its own pin.
        expect(qbNames([['type' => 'name', 'operator' => 'startsWith', 'settings' => ['text' => 'Delta 50%']]]))
            ->toBe(['Delta 50% off']);

        expect(qbNames([['type' => 'name', 'operator' => 'endsWith', 'settings' => ['text' => '_1']]]))
            ->toBe(['Echo_1']);

        // equals compiles to a wildcard-free LIKE, so an escaped metacharacter
        // has to survive with nothing around it.
        expect(qbNames([['type' => 'name', 'operator' => 'equals', 'settings' => ['text' => 'Echo_1']]]))
            ->toBe(['Echo_1']);

        // The positive control.
        expect(qbNames([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'api']]]))
            ->toBe(['Apollo api', 'Cygnus api']);
    });
});

// --------------------------------------------------------------------------
// D5 pin 1 — the compiled SQL, asserted whole.
// --------------------------------------------------------------------------

describe('compilation', function (): void {
    it('compiles a nested OR group to the SQL its precedence requires', function (): void {
        $tree = [
            ['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'api']],
            ['type' => 'or', 'groups' => [
                ['rules' => [['type' => 'budget', 'operator' => 'isMin', 'settings' => ['number' => '5000']]]],
                ['rules' => [['type' => 'status', 'operator' => 'is', 'settings' => ['value' => 'planned']]]],
            ]],
        ];

        // Both levels of parentheses are load bearing: the outer one keeps the
        // OR out of the surrounding AND-list, the inner ones keep each group's
        // own conjunction bound. The ESCAPE clause on the LIKE is ADR-0063's and
        // sits inside the same group the fluent comparison did, which is the
        // property this assertion protects: a raw clause that had escaped its
        // group would show up here as a moved parenthesis.
        expect(qbSql($tree))->toBe(
            'select * from "qb_projects" where ('
            .'"qb_projects"."name" like ? escape \'!\' '
            .'and (("qb_projects"."budget" >= ?) or ("qb_projects"."status" = ?))'
            .')'
        );

        expect(qbNames($tree))->toBe(['Apollo api', 'Cygnus api']);
    });

    it('binds a multi-rule group inside one branch of the disjunction', function (): void {
        $tree = [
            ['type' => 'or', 'groups' => [
                ['rules' => [
                    ['type' => 'status', 'operator' => 'is', 'settings' => ['value' => 'active']],
                    ['type' => 'is_featured', 'operator' => 'isTrue'],
                ]],
                ['rules' => [['type' => 'budget', 'operator' => 'isMax', 'settings' => ['number' => '1000']]]],
            ]],
        ];

        expect(qbSql($tree))->toBe(
            'select * from "qb_projects" where ('
            .'(("qb_projects"."status" = ? and "qb_projects"."is_featured" = ?) '
            .'or ("qb_projects"."budget" <= ?))'
            .')'
        );

        expect(qbNames($tree))->toBe(['Apollo api', 'Borealis']);
    });

    it('inverts an operator through the .inverse suffix v5 uses', function (): void {
        expect(qbNames([['type' => 'name', 'operator' => 'contains.inverse', 'settings' => ['text' => 'api']]]))
            ->toBe(['Borealis']);

        expect(qbNames([['type' => 'is_featured', 'operator' => 'isTrue.inverse']]))
            ->toBe(['Apollo api', 'Cygnus api']);

        expect(qbNames([['type' => 'due_date', 'operator' => 'isFilled.inverse']]))
            ->toBe(['Cygnus api']);
    });

    it('qualifies every column against the table', function (): void {
        expect(qbSql([['type' => 'budget', 'operator' => 'equals', 'settings' => ['number' => '1000']]]))
            ->toContain('"qb_projects"."budget"');
    });

    it('applies nothing for an empty tree', function (): void {
        expect(qbSql([]))->toBe('select * from "qb_projects"');
        expect(qbTree([])->isEmpty())->toBeTrue();
    });

    it('reads a date family through whereDate, whereMonth and whereYear', function (): void {
        expect(qbSql([['type' => 'due_date', 'operator' => 'isMonth', 'settings' => ['month' => '6']]]))
            ->toContain('strftime(\'%m\'');

        expect(qbNames([['type' => 'due_date', 'operator' => 'isMonth', 'settings' => ['month' => '6']]]))
            ->toBe(['Borealis']);

        expect(qbNames([['type' => 'due_date', 'operator' => 'isYear', 'settings' => ['year' => '2026']]]))
            ->toBe(['Apollo api', 'Borealis']);

        expect(qbNames([['type' => 'due_date', 'operator' => 'isAfter', 'settings' => ['date' => '2026-02-01']]]))
            ->toBe(['Borealis']);
    });
});

// --------------------------------------------------------------------------
// D3 — two authoring surfaces, one boundary.
// --------------------------------------------------------------------------

describe('the two authoring surfaces', function (): void {
    it('compiles identically through the filter and through a hand-composed rule builder', function (): void {
        $url = '/t?filter[q][rules][0][type]=name'
            .'&filter[q][rules][0][operator]=contains'
            .'&filter[q][rules][0][settings][text]=api';

        $throughFilter = qbFilterTable([
            QueryBuilder::make('q')->constraints(array_values(qbConstraints())),
        ])->filteredQuery(Request::create($url));

        $throughField = qbFilterTable([
            Filter::make('q')
                ->schema([RuleBuilder::make('rules')->constraints(array_values(qbConstraints()))])
                ->query(fn (Builder $query, array $data): Builder => ($data['rules'] ?? null) instanceof RuleTree
                    ? $data['rules']->apply($query)
                    : $query),
        ])->filteredQuery(Request::create($url));

        expect($throughFilter?->toSql())->toBe($throughField?->toSql());
        expect($throughFilter?->orderBy('name')->pluck('name')->all())->toBe(['Apollo api', 'Cygnus api']);
    });

    it('refuses a crafted tree through the hand-composed surface too', function (): void {
        $table = qbFilterTable([
            Filter::make('q')
                ->schema([RuleBuilder::make('rules')->constraints(array_values(qbConstraints()))])
                ->query(fn (Builder $query): Builder => $query),
        ]);

        expect(fn (): ?Builder => $table->filteredQuery(Request::create(
            '/t?filter[q][rules][0][type]=password_hash&filter[q][rules][0][operator]=contains&filter[q][rules][0][settings][text]=a'
        )))->toThrow(InvalidRuleTree::class);
    });

    it('answers 422 rather than 500, because a refused tree is traffic and not a bug', function (): void {
        expect((new InvalidRuleTree('x'))->getStatusCode())->toBe(422);
    });
});

// --------------------------------------------------------------------------
// The filter's wire surface and its state round trip.
// --------------------------------------------------------------------------

describe('the wire surface', function (): void {
    it('serializes the constraint vocabulary with its operators and their settings', function (): void {
        $node = qbFilterTable([
            QueryBuilder::make('q')->constraints([TextConstraint::make('name'), BooleanConstraint::make('is_featured')]),
        ])->toNode();

        $filter = $node['props']['filters'][0];

        expect($filter['type'])->toBe('query-builder');
        expect($filter['label'])->toBe('Query builder');

        $ruleBuilder = $filter['schema'][0];

        expect($ruleBuilder['type'])->toBe('rule-builder');
        expect($ruleBuilder['props']['maxRules'])->toBe(25);
        expect($ruleBuilder['props']['maxNestingDepth'])->toBe(3);

        [$text, $boolean] = $ruleBuilder['props']['constraints'];

        expect($text['name'])->toBe('name');
        expect($text['label'])->toBe('Name');
        expect(array_column($text['operators'], 'name'))->toBe(['contains', 'startsWith', 'endsWith', 'equals']);
        expect($text['operators'][0]['label'])->toBe('Contains');
        expect($text['operators'][0]['inverseLabel'])->toBe('Does not contain');
        expect($text['operators'][0]['settings'][0]['type'])->toBe('text-input');
        expect($text['operators'][0]['settings'][0]['props']['name'])->toBe('text');

        // An operator with no settings omits the key entirely (canonical form).
        expect($boolean['operators'][0]['name'])->toBe('isTrue');
        expect($boolean['operators'][0])->not->toHaveKey('settings');
    });

    it('never puts a column name on the wire', function (): void {
        $node = qbFilterTable([
            QueryBuilder::make('q')->constraints([TextConstraint::make('title')->attribute('internal_secret_column')]),
        ])->toNode();

        expect(json_encode($node))->not->toContain('internal_secret_column');
    });

    it('echoes the applied tree back field-keyed, in the shape it must be resubmitted in', function (): void {
        app()->instance('request', Request::create(
            '/t?filter[q][rules][0][type]=name&filter[q][rules][0][operator]=contains.inverse&filter[q][rules][0][settings][text]=api'
        ));

        $node = qbFilterTable([
            QueryBuilder::make('q')->constraints(array_values(qbConstraints())),
        ])->toNode();

        expect($node['props']['filters'][0]['value'])->toBe([
            'rules' => [
                ['type' => 'name', 'operator' => 'contains.inverse', 'settings' => ['text' => 'api']],
            ],
        ]);
    });

    it('offers isFilled only on a nullable constraint', function (): void {
        $plain = array_column(TextConstraint::make('name')->toArray()['operators'], 'name');
        $nullable = array_column(TextConstraint::make('name')->nullable()->toArray()['operators'], 'name');

        expect($plain)->not->toContain('isFilled');
        expect($nullable)->toContain('isFilled');
    });

    it('restricts the operator list by name', function (): void {
        $names = array_column(TextConstraint::make('name')->operators(['equals', 'contains'])->toArray()['operators'], 'name');

        expect($names)->toBe(['equals', 'contains']);
    });
});

// --------------------------------------------------------------------------
// Construction-time author errors.
// --------------------------------------------------------------------------

describe('author errors fail at construction', function (): void {
    it('refuses a dotted attribute, which v5 would read as a relationship path', function (): void {
        expect(fn (): TextConstraint => TextConstraint::make('author')->attribute('author.name'))
            ->toThrow(InvalidArgumentException::class, 'relationship constraint family is filed as the next slice');
    });

    it('refuses a duplicate constraint name', function (): void {
        expect(fn (): RuleBuilder => RuleBuilder::make('rules')->constraints([
            TextConstraint::make('name'),
            TextConstraint::make('name'),
        ]))->toThrow(InvalidArgumentException::class, 'declared twice');
    });

    it('refuses a constraint named "or", which the tree reserves', function (): void {
        expect(fn (): RuleBuilder => RuleBuilder::make('rules')->constraints([TextConstraint::make('or')]))
            ->toThrow(InvalidArgumentException::class, 'reserved');
    });

    it('refuses a rule builder with no constraints, at serialization', function (): void {
        expect(fn (): array => RuleBuilder::make('rules')->toNode())
            ->toThrow(InvalidArgumentException::class, 'declares no constraints');
    });

    it('refuses a select constraint with no options', function (): void {
        expect(fn (): array => SelectConstraint::make('status')->toArray())
            ->toThrow(InvalidArgumentException::class, 'declares no options');

        expect(fn (): SelectConstraint => SelectConstraint::make('status')->options([]))
            ->toThrow(InvalidArgumentException::class, 'given no options');
    });

    it('refuses an unknown operator name in a restriction', function (): void {
        expect(fn (): TextConstraint => TextConstraint::make('name')->operators(['nope']))
            ->toThrow(InvalidArgumentException::class, 'has no operator "nope"');
    });

    it('refuses bounds that allow nothing', function (): void {
        expect(fn (): RuleBuilder => RuleBuilder::make('r')->maxRules(0))
            ->toThrow(InvalidArgumentException::class, 'allows no rules at all');

        expect(fn (): RuleBuilder => RuleBuilder::make('r')->maxNestingDepth(0))
            ->toThrow(InvalidArgumentException::class, 'allows no rules at all');
    });
});

// --------------------------------------------------------------------------
// ADR-0054 amendment — DateConstraint's relative mode and time(), split into
// isAfter/isAfterRelative/isAfterOffset and their isBefore twins so no
// operator's settings list is conditional on another setting (the boundary's
// "exactly" requirement, RuleTree::parseSettings()'s docblock).
// --------------------------------------------------------------------------

/**
 * @return array<string, Constraint>
 */
function qbDateConstraints(bool $hasTime = false): array
{
    return ['due_date' => DateConstraint::make('due_date')->nullable()->time($hasTime)];
}

function qbDateSql(mixed $raw, bool $hasTime = false): string
{
    return RuleTree::fromState($raw, qbDateConstraints($hasTime))->apply(QbProject::query())->toSql();
}

describe('the relative-date and offset operators', function (): void {
    beforeEach(function (): void {
        Carbon::setTestNow('2026-08-09 12:00:00');
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('compiles a NAMED preset through whereDate, in both directions and both inverses', function (): void {
        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isAfterRelative', 'settings' => ['preset' => 'past_month']]]))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") >= cast(? as text))');

        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isAfterRelative.inverse', 'settings' => ['preset' => 'past_month']]]))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") < cast(? as text))');

        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isBeforeRelative', 'settings' => ['preset' => 'next_week']]]))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") <= cast(? as text))');

        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isBeforeRelative.inverse', 'settings' => ['preset' => 'next_week']]]))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") > cast(? as text))');
    });

    it('compiles a custom tense/value/unit offset through whereDate, in both directions and both inverses', function (): void {
        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isAfterOffset', 'settings' => ['tense' => 'past', 'value' => 3, 'unit' => 'day']]]))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") >= cast(? as text))');

        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isAfterOffset.inverse', 'settings' => ['tense' => 'past', 'value' => 3, 'unit' => 'day']]]))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") < cast(? as text))');

        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isBeforeOffset', 'settings' => ['tense' => 'future', 'value' => 2, 'unit' => 'week']]]))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") <= cast(? as text))');

        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isBeforeOffset.inverse', 'settings' => ['tense' => 'future', 'value' => 2, 'unit' => 'week']]]))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") > cast(? as text))');
    });

    /*
     * The space-separated string below is now the one DateConstraint::time()'s own
     * DateTimePicker produces, but it was hand-authored here before that was true:
     * until ADR-0066 the picker emitted `Y-m-d\TH:i:s` and this boundary refused
     * it, so this test asserted the working half of a broken pair. What ties the
     * two halves together is asserted in tests/StorageFormatTest.php, which reads
     * the format off the builder rather than restating it.
     */
    it('switches isAfter from whereDate to a plain where once time() is on', function (): void {
        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isAfter', 'settings' => ['date' => '2026-06-01']]], hasTime: false))
            ->toBe('select * from "qb_projects" where (strftime(\'%Y-%m-%d\', "qb_projects"."due_date") >= cast(? as text))');

        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isAfter', 'settings' => ['date' => '2026-06-01 10:00:00']]], hasTime: true))
            ->toBe('select * from "qb_projects" where ("qb_projects"."due_date" >= ?)');
    });

    it('refuses a time-only preset on a constraint without time(), and offers it once time() is on', function (): void {
        expect(fn (): string => qbDateSql([['type' => 'due_date', 'operator' => 'isAfterRelative', 'settings' => ['preset' => 'past_hour']]]))
            ->toThrow(InvalidRuleTree::class, 'one of the presets this constraint offers');

        // The positive control: v5 gates `past_hour` behind hasTime(), it does
        // not refuse it outright, and it is also one of the six presets whose
        // own isTimeBased() switches whereDate to a plain where.
        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isAfterRelative', 'settings' => ['preset' => 'past_hour']]], hasTime: true))
            ->toBe('select * from "qb_projects" where ("qb_projects"."due_date" >= ?)');
    });

    it('refuses a bad tense and a bad unit on the offset operators', function (): void {
        expect(fn (): string => qbDateSql([['type' => 'due_date', 'operator' => 'isAfterOffset', 'settings' => ['tense' => 'sideways', 'value' => 1, 'unit' => 'day']]]))
            ->toThrow(InvalidRuleTree::class, '"past" or "future"');

        expect(fn (): string => qbDateSql([['type' => 'due_date', 'operator' => 'isAfterOffset', 'settings' => ['tense' => 'past', 'value' => 1, 'unit' => 'fortnight']]]))
            ->toThrow(InvalidRuleTree::class, 'one of the units this constraint offers');

        // The positive control for the unit refusal: "hour" is a real DateUnit
        // member, refused above only because this constraint carries no time.
        expect(fn (): string => qbDateSql([['type' => 'due_date', 'operator' => 'isAfterOffset', 'settings' => ['tense' => 'past', 'value' => 1, 'unit' => 'hour']]]))
            ->toThrow(InvalidRuleTree::class, 'one of the units this constraint offers');

        expect(qbDateSql([['type' => 'due_date', 'operator' => 'isAfterOffset', 'settings' => ['tense' => 'past', 'value' => 1, 'unit' => 'hour']]], hasTime: true))
            ->toBe('select * from "qb_projects" where ("qb_projects"."due_date" >= ?)');
    });

    it('refuses an offset value of zero, where v5 declares minValue(1) but never enforces it', function (): void {
        expect(fn (): string => qbDateSql([['type' => 'due_date', 'operator' => 'isAfterOffset', 'settings' => ['tense' => 'past', 'value' => 0, 'unit' => 'day']]]))
            ->toThrow(InvalidRuleTree::class, 'a whole number of at least 1');
    });
});

// --------------------------------------------------------------------------
// ADR-0054 slice 2 — the relationship family, and the trust extension.
// --------------------------------------------------------------------------

/**
 * @return array<string, Constraint>
 */
function qbRelConstraints(): array
{
    $constraints = [
        'tasks' => RelationshipConstraint::make('tasks')->multiple()->selectable('title'),
        'open_tasks' => RelationshipConstraint::make('tasks')
            ->multiple()
            ->selectable('title')
            ->modifyOptionsQueryUsing(fn (Builder $query): Builder => $query->where('estimate', '>=', 20)),
        'task_estimate' => NumberConstraint::make('task_estimate')->attribute('tasks.estimate')->integer(),
    ];

    foreach ($constraints as $constraint) {
        $constraint->bindModel(new QbProject);
    }

    return $constraints;
}

function qbRelTree(mixed $raw): RuleTree
{
    return RuleTree::fromState($raw, qbRelConstraints());
}

function qbRelSql(mixed $raw): string
{
    return qbRelTree($raw)->apply(QbProject::query())->toSql();
}

/**
 * @return list<string>
 */
function qbRelNames(mixed $raw): array
{
    return qbRelTree($raw)->apply(QbProject::query())->orderBy('name')->pluck('name')->all();
}

describe('the relationship family compiles v5 shapes', function (): void {
    it('separates has, does-not-have and every count comparison over the same rows', function (): void {
        // Apollo api has three tasks, Borealis one, Cygnus api none. Four
        // questions, four DIFFERENT answers: the staging is what makes a
        // mutation of the comparison direction observable at all.
        expect(qbRelNames([['type' => 'tasks', 'operator' => 'hasMin', 'settings' => ['count' => '2']]]))
            ->toBe(['Apollo api'])
            ->and(qbRelNames([['type' => 'tasks', 'operator' => 'hasMin.inverse', 'settings' => ['count' => '2']]]))
            ->toBe(['Borealis', 'Cygnus api'])
            ->and(qbRelNames([['type' => 'tasks', 'operator' => 'equals', 'settings' => ['count' => '1']]]))
            ->toBe(['Borealis'])
            ->and(qbRelNames([['type' => 'tasks', 'operator' => 'isEmpty']]))
            ->toBe(['Cygnus api'])
            ->and(qbRelNames([['type' => 'tasks', 'operator' => 'isEmpty.inverse']]))
            ->toBe(['Apollo api', 'Borealis']);
    });

    it('compiles a count rule to v5\'s has() with the comparison on the subquery', function (): void {
        expect(qbRelSql([['type' => 'tasks', 'operator' => 'hasMax', 'settings' => ['count' => '2']]]))
            ->toBe(
                'select * from "qb_projects" where ('
                .'(select count(*) from "qb_tasks" where "qb_projects"."id" = "qb_tasks"."project_id") <= 2'
                .')'
            );
    });

    it('compiles the picker to whereHas over the related key, and its inverse to whereDoesntHave', function (): void {
        expect(qbRelNames([['type' => 'tasks', 'operator' => 'isRelatedTo', 'settings' => ['values' => ['4']]]]))
            ->toBe(['Borealis'])
            ->and(qbRelNames([['type' => 'tasks', 'operator' => 'isRelatedTo.inverse', 'settings' => ['values' => ['4']]]]))
            ->toBe(['Apollo api', 'Cygnus api']);
    });

    it('keeps a relationship rule inside an or-group, nested rather than escaping into the AND-list', function (): void {
        // The interplay pin. `has()` inside a nested closure works because
        // Eloquent hands that closure a MODEL builder, not a query one
        // (Eloquent\Builder::where(), Laravel 13.24), so the exists subquery
        // lands inside the group's parentheses rather than beside them.
        $tree = [
            ['type' => 'task_estimate', 'operator' => 'isMin', 'settings' => ['number' => '1', 'aggregate' => 'any']],
            ['type' => 'or', 'groups' => [
                ['rules' => [['type' => 'tasks', 'operator' => 'hasMin', 'settings' => ['count' => '3']]]],
                ['rules' => [['type' => 'tasks', 'operator' => 'equals', 'settings' => ['count' => '1']]]],
            ]],
        ];

        expect(qbRelSql($tree))->toBe(
            'select * from "qb_projects" where ('
            .'exists (select * from "qb_tasks" where "qb_projects"."id" = "qb_tasks"."project_id" and "qb_tasks"."estimate" >= ?) '
            .'and (('
            .'(select count(*) from "qb_tasks" where "qb_projects"."id" = "qb_tasks"."project_id") >= 3'
            .') or ('
            .'(select count(*) from "qb_tasks" where "qb_projects"."id" = "qb_tasks"."project_id") = 1'
            .'))'
            .')'
        );

        expect(qbRelNames($tree))->toBe(['Apollo api', 'Borealis']);
    });
});

describe('THE TRUST EXTENSION — a related key is a claim', function (): void {
    it('refuses a key no record carries, and applies the corrected tree', function (): void {
        expect(fn (): string => qbRelSql([['type' => 'tasks', 'operator' => 'isRelatedTo', 'settings' => ['values' => ['9999']]]]))
            ->toThrow(InvalidRuleTree::class, 'keys this constraint\'s relationship offers');

        // The positive control: the same rule naming a key that DOES exist
        // applies and narrows, so the refusal above is the boundary rather
        // than a picker that can never resolve anything.
        expect(qbRelNames([['type' => 'tasks', 'operator' => 'isRelatedTo', 'settings' => ['values' => ['1']]]]))
            ->toBe(['Apollo api']);
    });

    it('refuses a key the author\'s own scope excludes, which v5 would bind unchecked', function (): void {
        // Task 4 ("Spike", estimate 5) exists, but open_tasks scopes the
        // relationship query to estimate >= 20. Existence is not enough: the
        // key must exist WHERE THE CONSTRAINT LOOKS.
        expect(fn (): string => qbRelSql([['type' => 'open_tasks', 'operator' => 'isRelatedTo', 'settings' => ['values' => ['4']]]]))
            ->toThrow(InvalidRuleTree::class, 'keys this constraint\'s relationship offers');

        expect(qbRelNames([['type' => 'open_tasks', 'operator' => 'isRelatedTo', 'settings' => ['values' => ['3']]]]))
            ->toBe(['Apollo api']);
    });

    it('refuses a whole key LIST when any one member is unknown, never the surviving members', function (): void {
        // Dropping one member of a whereIn WIDENS the set it matches, which is
        // the same asymmetry the whole-tree refusal turns on, one level down.
        expect(fn (): string => qbRelSql([['type' => 'tasks', 'operator' => 'isRelatedTo', 'settings' => ['values' => ['1']]]]))
            ->not->toThrow(InvalidRuleTree::class);

        $constraints = qbRelConstraints();
        $constraint = $constraints['tasks'];
        assert($constraint instanceof RelationshipConstraint);

        expect($constraint->resolveRelatedKeys([1, 2]))->toBe([1, 2])
            ->and($constraint->resolveRelatedKeys([1, 9999]))->toBeNull();
    });

    it('binds the model\'s own key type, not the client\'s stringification', function (): void {
        $constraints = qbRelConstraints();
        $constraint = $constraints['tasks'];
        assert($constraint instanceof RelationshipConstraint);

        expect($constraint->resolveRelatedKeys(['2']))->toBe([2]);
    });

    it('bounds a count at v5\'s own declared minimum, which v5 declares and never enforces', function (): void {
        foreach (['0', '-1', '1.5'] as $bad) {
            expect(fn (): string => qbRelSql([['type' => 'tasks', 'operator' => 'hasMin', 'settings' => ['count' => $bad]]]))
                ->toThrow(InvalidRuleTree::class, 'a whole number of at least 1');
        }

        expect(qbRelNames([['type' => 'tasks', 'operator' => 'hasMin', 'settings' => ['count' => '1']]]))
            ->toBe(['Apollo api', 'Borealis']);
    });
});

describe('the relationship family refuses author errors at construction', function (): void {
    it('names the relationship the model does not have, rather than failing in SQL', function (): void {
        expect(function (): void {
            RelationshipConstraint::make('sponsors')->multiple()->bindModel(new QbProject);
        })
            ->toThrow(InvalidArgumentException::class, 'names "sponsors" on '.QbProject::class.', which is not a relationship there');
    });

    it('refuses attribute(), which v5 invites and then double-wraps the query for', function (): void {
        expect(fn (): Constraint => RelationshipConstraint::make('tasks')->attribute('title'))
            ->toThrow(InvalidArgumentException::class, 'filters on a relation rather than a column');
    });

    it('refuses nullable(), because a relation is empty rather than null', function (): void {
        expect(fn (): Constraint => RelationshipConstraint::make('tasks')->nullable())
            ->toThrow(InvalidArgumentException::class, 'a relation is empty rather than null');
    });

    it('refuses a constraint that offers no operator at all', function (): void {
        expect(fn (): array => RelationshipConstraint::make('tasks')->emptyable(false)->availableOperators())
            ->toThrow(InvalidArgumentException::class, 'offers no operators');
    });
});

describe('the picker serializes from the scoped query', function (): void {
    it('reads its options through the constraint\'s own scope, so picker and boundary agree', function (): void {
        $constraints = qbRelConstraints();
        $all = $constraints['tasks'];
        $open = $constraints['open_tasks'];
        assert($all instanceof RelationshipConstraint && $open instanceof RelationshipConstraint);

        // Ordered by the title column, so a bounded list is a predictable one:
        // Build is task 2, Design task 1, Ship task 3, Spike task 4.
        expect($all->pickerOptions())->toBe([2 => 'Build', 1 => 'Design', 3 => 'Ship', 4 => 'Spike'])
            // The scope keeps only the two tasks estimated at 20 or more.
            ->and($open->pickerOptions())->toBe([2 => 'Build', 3 => 'Ship']);
    });

    it('bounds the list without bounding what the boundary accepts, which is the D4 seam', function (): void {
        $constraint = RelationshipConstraint::make('tasks')->multiple()->selectable('title')->optionsLimit(1);
        $constraint->bindModel(new QbProject);

        expect($constraint->pickerOptions())->toHaveCount(1)
            // A key past the display cap is still in scope, so it is accepted.
            ->and($constraint->resolveRelatedKeys([4]))->toBe([4]);
    });

    it('never puts the relationship path on the wire, only the vocabulary', function (): void {
        $constraints = qbRelConstraints();
        $constraint = $constraints['tasks'];
        assert($constraint instanceof RelationshipConstraint);

        $wire = $constraint->toArray();

        expect($wire['name'])->toBe('tasks')
            ->and($wire)->not->toHaveKey('attribute')
            ->and(array_column($wire['operators'], 'name'))
            ->toBe(['hasMin', 'hasMax', 'equals', 'isEmpty', 'isRelatedTo']);
    });
});

describe('number aggregates over a relationship', function (): void {
    it('compiles each aggregate to a correlated sub-select', function (): void {
        expect(qbRelNames([['type' => 'task_estimate', 'operator' => 'isMin', 'settings' => ['number' => '50', 'aggregate' => 'sum']]]))
            ->toBe(['Apollo api'])
            ->and(qbRelNames([['type' => 'task_estimate', 'operator' => 'isMin', 'settings' => ['number' => '25', 'aggregate' => 'max']]]))
            ->toBe(['Apollo api'])
            ->and(qbRelNames([['type' => 'task_estimate', 'operator' => 'isMax', 'settings' => ['number' => '10', 'aggregate' => 'min']]]))
            ->toBe(['Apollo api', 'Borealis'])
            ->and(qbRelNames([['type' => 'task_estimate', 'operator' => 'isMin', 'settings' => ['number' => '20', 'aggregate' => 'avg']]]))
            ->toBe(['Apollo api']);
    });

    it('asks a different question under v5\'s blank aggregate, which Oriel names Any', function (): void {
        // "any task costs at least 25" is not "the tasks cost at least 25 in
        // total": Apollo passes both, Borealis passes neither, and a sum of 25
        // would be satisfied by three cheap tasks that no single rule matches.
        expect(qbRelSql([['type' => 'task_estimate', 'operator' => 'isMin', 'settings' => ['number' => '25', 'aggregate' => 'any']]]))
            ->toBe(
                'select * from "qb_projects" where ('
                .'exists (select * from "qb_tasks" where "qb_projects"."id" = "qb_tasks"."project_id" and "qb_tasks"."estimate" >= ?)'
                .')'
            );

        expect(qbRelSql([['type' => 'task_estimate', 'operator' => 'isMin', 'settings' => ['number' => '25', 'aggregate' => 'sum']]]))
            ->toBe(
                'select * from "qb_projects" where ('
                .'(select sum("qb_tasks"."estimate") from "qb_tasks" where "qb_tasks"."project_id" = "qb_projects"."id") >= ?'
                .')'
            );
    });

    it('refuses an aggregate the vocabulary does not carry', function (): void {
        expect(fn (): string => qbRelSql([['type' => 'task_estimate', 'operator' => 'isMin', 'settings' => ['number' => '5', 'aggregate' => 'median']]]))
            ->toThrow(InvalidRuleTree::class, 'one of any, sum, avg, max, min');
    });

    it('requires the aggregate rather than letting a blank one silently change the question', function (): void {
        expect(fn (): string => qbRelSql([['type' => 'task_estimate', 'operator' => 'isMin', 'settings' => ['number' => '5']]]))
            ->toThrow(InvalidRuleTree::class, 'must carry exactly the settings aggregate, number');
    });

    it('offers no aggregate at all on a plain column, so the setting cannot be smuggled in', function (): void {
        expect(fn (): string => qbSql([['type' => 'budget', 'operator' => 'isMin', 'settings' => ['number' => '5', 'aggregate' => 'sum']]]))
            ->toThrow(InvalidRuleTree::class, 'must carry exactly the settings number');
    });

    it('names an unsupported relation TYPE at bind time, where v5 throws from inside a compiler', function (): void {
        expect(function (): void {
            NumberConstraint::make('x')->attribute('parent.budget')->bindModel(new QbProject);
        })
            ->toThrow(InvalidArgumentException::class, 'which is a BelongsTo');
    });

    it('refuses a nested aggregate path, which v5 accepts and then calls as a method', function (): void {
        expect(fn (): Constraint => NumberConstraint::make('x')->attribute('owner.team.size'))
            ->toThrow(InvalidArgumentException::class, 'nests 2 relationships deep');
    });
});

describe('every serialized label is translated', function (): void {
    /*
     * The guard that was missing. ADR-0054 slice 2 shipped its operators
     * before their translations, so every relationship and aggregate label
     * serialized as its own key — "relationship.has_min.label" rendered in the
     * picker where "Has minimum" belonged. Nothing failed: a missing key is a
     * string, an operator label is a string, and every structural assertion
     * still passed. This asserts the PROPERTY that was actually broken.
     */
    it('never serializes a translation key as a label, on any constraint family', function (): void {
        $constraints = [
            ...array_values(qbConstraints()),
            ...array_values(qbRelConstraints()),
            DateConstraint::make('due_date')->time(),
        ];

        $labels = [];

        foreach ($constraints as $constraint) {
            $wire = $constraint->toArray();
            $labels[] = $wire['label'];

            foreach ($wire['operators'] as $operator) {
                $labels[] = $operator['label'];
                $labels[] = $operator['inverseLabel'];

                foreach ($operator['settings'] ?? [] as $setting) {
                    foreach ($setting['props']['options'] ?? [] as $option) {
                        $labels[] = $option['label'];
                    }
                }
            }
        }

        $untranslated = array_values(array_filter(
            $labels,
            static fn (mixed $label): bool => is_string($label) && str_contains($label, '.') && ! str_contains($label, ' '),
        ));

        expect($untranslated)->toBe([]);
    });
});

/**
 * The chrome() static swap (ninth election verdict 9, 2026-09-08). Three of the
 * 32 static-context package-translation calls live in this subsystem: the two
 * in DateConstraint::tenseOptions() and the one in
 * Constraint::translatedOptions(), which the aggregate, preset and unit option
 * builders all delegate to. Each carried a comment naming the static context as
 * the reason it could not reach the seam. chrome() is static now, so the reason
 * is gone and these assert that they actually route through the loud-miss guard
 * rather than around it, which is the whole of what the swap buys.
 */
it('routes the static constraint option builders through the loud-miss guard', function () {
    $build = fn (): array => RuleBuilder::make('rules')
        ->constraints([DateConstraint::make('due_date')->nullable()])
        ->toNode();

    // Positive control FIRST: with translations loaded these resolve to real
    // English copy rather than to their own key names.
    $serialized = json_encode($build());

    expect($serialized)->toContain('Past')
        ->and($serialized)->toContain('Future')
        ->and($serialized)->not->toContain('oriel::query-builder');

    // Remove ONLY the two keys tenseOptions() reads, leaving every other
    // query-builder key loaded. Blanking the whole namespace would prove
    // nothing here: RuleBuilder's own fourteen chrome() calls would throw
    // first, so the assertion would pass with these three sites never
    // swapped at all. That vacuous form was written, caught by its own
    // mutation check, and replaced with this one.
    $group = require __DIR__.'/../resources/lang/en/query-builder.php';
    unset($group['date']['tenses']);
    app('translator')->setLoaded(['oriel' => ['query-builder' => ['en' => $group]]]);

    expect($build)->toThrow(InvalidArgumentException::class, 'date.tenses.past');
});

/*
 * ADR-0097 D2: the chip text moved back to the server when the server began
 * writing every chip. One chip per TOP-LEVEL rule, each removing that rule by
 * index, with no filter-label prefix (v5's `getRuleSummaries()`).
 */
describe('the query builder writes its own chips (ADR-0097)', function (): void {
    function qbIndicators(array $rules): ?array
    {
        app()->instance('request', Request::create('/t?'.http_build_query(['filter' => ['q' => ['rules' => $rules]]])));

        return qbFilterTable([QueryBuilder::make('q')->constraints(array_values(qbConstraints()))])
            ->toNode()['props']['filters'][0]['indicators'] ?? null;
    }

    it('summarises each top-level rule into its own removable chip', function (): void {
        expect(qbIndicators([
            ['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'api']],
            ['type' => 'status', 'operator' => 'is', 'settings' => ['value' => 'planned']],
            ['type' => 'is_featured', 'operator' => 'isTrue.inverse'],
        ]))->toBe([
            ['label' => 'Name contains api', 'removeField' => '0'],
            // A select setting reads through its OPTION label, not the stored value.
            ['label' => 'Status is Planned', 'removeField' => '1'],
            ['label' => 'Is featured is false', 'removeField' => '2'],
        ]);
    });

    it('summarises an OR block into one chip, a multi-rule group in parentheses', function (): void {
        expect(qbIndicators([
            ['type' => 'or', 'groups' => [
                ['rules' => [['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'api']]]],
                ['rules' => [
                    ['type' => 'status', 'operator' => 'is', 'settings' => ['value' => 'active']],
                    ['type' => 'name', 'operator' => 'contains.inverse', 'settings' => ['text' => 'old']],
                ]],
            ]],
        ]))->toBe([
            ['label' => 'Name contains api Or (Status is Active And Name does not contain old)', 'removeField' => '0'],
        ]);
    });

    it('draws no chip on a table whose query builder holds no rules', function (): void {
        app()->instance('request', Request::create('/t'));

        expect(qbFilterTable([QueryBuilder::make('q')->constraints(array_values(qbConstraints()))])
            ->toNode()['props']['filters'][0])->not->toHaveKey('indicators')
            // POSITIVE CONTROL: one rule is one chip.
            ->and(qbIndicators([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'x']]]))->toHaveCount(1);
    });
});
