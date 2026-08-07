<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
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
});

afterEach(function () {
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

    it('escapes LIKE wildcards a submitted value carries, where v5 passes them through', function (): void {
        // v5 builds "%{$text}%" verbatim, so a value of "%" matches every row
        // and a contains-rule becomes a match-anything.
        expect(qbNames([['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => '%']]]))
            ->toBe([]);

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
        // own conjunction bound.
        expect(qbSql($tree))->toBe(
            'select * from "qb_projects" where ('
            .'"qb_projects"."name" like ? '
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

    it('summarises a tree for the filter chip', function (): void {
        $tree = qbTree([
            ['type' => 'name', 'operator' => 'contains', 'settings' => ['text' => 'api']],
            ['type' => 'or', 'groups' => [
                ['rules' => [['type' => 'budget', 'operator' => 'isMin', 'settings' => ['number' => '5000']]]],
                ['rules' => [['type' => 'status', 'operator' => 'is', 'settings' => ['value' => 'planned']]]],
            ]],
        ]);

        expect($tree->summary())->toBe('Name contains api And Budget is minimum 5000 Or Status is planned');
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
