<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\QueryBuilder;
use Oriel\Oriel\Schema\QueryBuilder\BooleanConstraint;
use Oriel\Oriel\Schema\QueryBuilder\Constraint;
use Oriel\Oriel\Schema\QueryBuilder\DateConstraint;
use Oriel\Oriel\Schema\QueryBuilder\NumberConstraint;
use Oriel\Oriel\Schema\QueryBuilder\RelationshipConstraint;
use Oriel\Oriel\Schema\QueryBuilder\RuleTree;
use Oriel\Oriel\Schema\QueryBuilder\SelectConstraint;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

/**
 * Query builder depth: scalar constraints read across a relationship (v5's
 * `Constraint::relationship()`), and the record picker searches past its preloaded page.
 */
class QbdOwner extends Model
{
    protected $table = 'qbd_owners';

    protected $guarded = [];

    public $timestamps = false;
}

class QbdProject extends Model
{
    protected $table = 'qbd_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<QbdOwner, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(QbdOwner::class, 'owner_id');
    }

    /** @return HasMany<QbdTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(QbdTask::class, 'project_id');
    }
}

class QbdTask extends Model
{
    protected $table = 'qbd_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<QbdProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(QbdProject::class, 'project_id');
    }
}

beforeEach(function (): void {
    Schema::create('qbd_owners', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('region');
        $table->boolean('is_active');
        $table->date('joined_on');
    });

    Schema::create('qbd_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('owner_id')->nullable();
    });

    Schema::create('qbd_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('title');
        $table->integer('estimate');
    });

    QbdOwner::insert([
        ['name' => 'Ada', 'region' => 'eu', 'is_active' => true, 'joined_on' => '2024-01-01'],
        ['name' => 'Grace', 'region' => 'us', 'is_active' => false, 'joined_on' => '2025-06-01'],
    ]);

    // Cygnus has no owner, so an inverse across the relation can be told from a NOT over it.
    QbdProject::insert([
        ['name' => 'Apollo', 'owner_id' => 1],
        ['name' => 'Borealis', 'owner_id' => 2],
        ['name' => 'Cygnus', 'owner_id' => null],
    ]);

    QbdTask::insert([
        ['project_id' => 1, 'title' => 'Design', 'estimate' => 10],
        ['project_id' => 1, 'title' => 'Build', 'estimate' => 20],
        ['project_id' => 1, 'title' => 'Ship', 'estimate' => 30],
        ['project_id' => 2, 'title' => 'Spike', 'estimate' => 5],
    ]);
});

afterEach(function (): void {
    Schema::dropIfExists('qbd_tasks');
    Schema::dropIfExists('qbd_projects');
    Schema::dropIfExists('qbd_owners');
});

/**
 * @param  array<string, Constraint>  $constraints
 * @return list<string>
 */
function qbdNames(array $constraints, mixed $raw): array
{
    foreach ($constraints as $constraint) {
        $constraint->bindModel(new QbdProject);
    }

    return RuleTree::fromState($raw, $constraints)->apply(QbdProject::query())->orderBy('name')->pluck('name')->all();
}

describe('scalar constraints across a relationship', function (): void {
    it('compiles a text rule inside whereHas, the inverse inside it too, as v5 does', function (): void {
        $constraints = ['owner_name' => TextConstraint::make('owner_name')->relationship('owner', 'name')];

        expect(qbdNames($constraints, [['type' => 'owner_name', 'operator' => 'contains', 'settings' => ['text' => 'ad']]]))
            ->toBe(['Apollo'])
            // A project with no owner matches neither: the inverse asks about the owner it has.
            ->and(qbdNames($constraints, [['type' => 'owner_name', 'operator' => 'contains.inverse', 'settings' => ['text' => 'ad']]]))
            ->toBe(['Borealis']);

        $constraints['owner_name']->bindModel(new QbdProject);

        expect(RuleTree::fromState([['type' => 'owner_name', 'operator' => 'equals', 'settings' => ['text' => 'Ada']]], $constraints)->apply(QbdProject::query())->toSql())
            ->toContain('exists (select * from "qbd_owners" where "qbd_projects"."owner_id" = "qbd_owners"."id" and "qbd_owners"."name" like ?');
    });

    it('reads a boolean, a date and a select column on the related model', function (): void {
        $constraints = [
            'owner_active' => BooleanConstraint::make('owner_active')->attribute('owner.is_active'),
            'owner_joined' => DateConstraint::make('owner_joined')->relationship('owner', 'joined_on'),
            'owner_region' => SelectConstraint::make('owner_region')->relationship('owner', 'region')->options(['eu' => 'EU', 'us' => 'US']),
        ];

        expect(qbdNames($constraints, [['type' => 'owner_active', 'operator' => 'isTrue']]))->toBe(['Apollo'])
            ->and(qbdNames($constraints, [['type' => 'owner_active', 'operator' => 'isTrue.inverse']]))->toBe(['Borealis'])
            ->and(qbdNames($constraints, [['type' => 'owner_joined', 'operator' => 'isAfter', 'settings' => ['date' => '2025-01-01']]]))->toBe(['Borealis'])
            ->and(qbdNames($constraints, [['type' => 'owner_region', 'operator' => 'is', 'settings' => ['value' => 'eu']]]))->toBe(['Apollo']);
    });

    it('narrows the related query through relationship()\'s closure', function (): void {
        $rule = [['type' => 'owner_name', 'operator' => 'contains', 'settings' => ['text' => 'a']]];

        expect(qbdNames(['owner_name' => TextConstraint::make('owner_name')->relationship('owner', 'name', fn (Builder $query): Builder => $query->where('is_active', true))], $rule))
            ->toBe(['Apollo'])
            // POSITIVE CONTROL: unscoped, Grace contains an "a" too.
            ->and(qbdNames(['owner_name' => TextConstraint::make('owner_name')->relationship('owner', 'name')], $rule))
            ->toBe(['Apollo', 'Borealis']);
    });

    it('walks a nested path', function (): void {
        $constraint = TextConstraint::make('owner_name')->attribute('project.owner.name');
        $constraint->bindModel(new QbdTask);

        $titles = RuleTree::fromState([['type' => 'owner_name', 'operator' => 'equals', 'settings' => ['text' => 'Grace']]], ['owner_name' => $constraint])
            ->apply(QbdTask::query())
            ->pluck('title')
            ->all();

        expect($titles)->toBe(['Spike']);
    });

    it('names a segment that is not a relationship at bind time', function (): void {
        expect(fn () => TextConstraint::make('x')->attribute('nope.name')->bindModel(new QbdProject))
            ->toThrow(InvalidArgumentException::class, 'The constraint "x" reads "nope.name" across "nope" on QbdProject, which is not a relationship there.');

        // POSITIVE CONTROL: a real relation binds.
        TextConstraint::make('x')->attribute('owner.name')->bindModel(new QbdProject);
    });

    it('applies the relationship() scope to a number aggregate and to its any reading', function (): void {
        $scoped = fn (): NumberConstraint => NumberConstraint::make('estimate')->relationship('tasks', 'estimate', fn (Builder $query): Builder => $query->where('estimate', '>=', 20));
        $plain = fn (): NumberConstraint => NumberConstraint::make('estimate')->relationship('tasks', 'estimate');
        $sum = [['type' => 'estimate', 'operator' => 'isMin', 'settings' => ['number' => '55', 'aggregate' => 'sum']]];
        $any = [['type' => 'estimate', 'operator' => 'isMax', 'settings' => ['number' => '15', 'aggregate' => 'any']]];

        // Apollo's estimates sum to 60, 50 counting only those at 20 or more.
        expect(qbdNames(['estimate' => $plain()], $sum))->toBe(['Apollo'])
            ->and(qbdNames(['estimate' => $scoped()], $sum))->toBe([])
            ->and(qbdNames(['estimate' => $plain()], $any))->toBe(['Apollo', 'Borealis'])
            ->and(qbdNames(['estimate' => $scoped()], $any))->toBe([]);
    });

    it('applies through a table\'s query builder filter, which binds the model', function (): void {
        $table = Table::make('projects')
            ->query(QbdProject::query())
            ->columns([TextColumn::make('name')])
            ->filters([QueryBuilder::make('q')->constraints([TextConstraint::make('owner_name')->relationship('owner', 'name')])]);

        $query = $table->filteredQuery(Request::create('/t?'.http_build_query(['filter' => ['q' => ['rules' => [
            ['type' => 'owner_name', 'operator' => 'equals', 'settings' => ['text' => 'Grace']],
        ]]]])));

        expect($query?->pluck('name')->all())->toBe(['Borealis']);
    });
});

/**
 * @return array{0: Table, 1: RelationshipConstraint}
 */
function qbdPickerTable(RelationshipConstraint $picker, bool $hidden = false): array
{
    $table = Table::make('projects')
        ->query(QbdProject::query())
        ->columns([TextColumn::make('name')])
        ->filters([QueryBuilder::make()->constraints([$picker])->hidden($hidden)]);

    return [$table, $picker];
}

/**
 * @param  array<string, mixed>  $node
 * @return array<string, mixed>
 */
function qbdPickerSetting(array $node): array
{
    $constraint = $node['props']['filters'][0]['schema'][0]['props']['constraints'][0];
    $operator = array_values(array_filter($constraint['operators'], fn (array $operator): bool => $operator['name'] === 'isRelatedTo'))[0];

    return $operator['settings'][0]['props'];
}

describe('the searchable record picker', function (): void {
    it('searches the title attribute inside the scope, capped at optionsLimit()', function (): void {
        $picker = RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable();

        expect($picker->searchResults(new QbdProject, 'sh'))->toBe([['value' => '3', 'label' => 'Ship']])
            ->and($picker->searchResults(new QbdProject, 's'))->toBe([
                ['value' => '1', 'label' => 'Design'],
                ['value' => '3', 'label' => 'Ship'],
                ['value' => '4', 'label' => 'Spike'],
            ]);

        $scoped = RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable()->optionsLimit(1)
            ->modifyOptionsQueryUsing(fn (Builder $query): Builder => $query->where('estimate', '>=', 20));

        expect($scoped->searchResults(new QbdProject, 's'))->toBe([['value' => '3', 'label' => 'Ship']]);
    });

    it('draws a lazy searchable picker against the injected options route, and preload() embeds the page', function (): void {
        app()->instance('request', Request::create('/t'));

        [$table] = qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable());
        $setting = qbdPickerSetting($table->prepareAsyncOptionUrls(fn (string $field): string => "/options/{$field}")->toNode());

        expect($setting['searchable'])->toBeTrue()
            ->and($setting['optionsUrl'])->toBe('/options/queryBuilder.rules.tasks')
            ->and($setting)->not->toHaveKey('options');

        [$preloaded] = qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable()->preload());
        $setting = qbdPickerSetting($preloaded->prepareAsyncOptionUrls(fn (string $field): string => "/options/{$field}")->toNode());

        expect(array_column($setting['options'], 'label'))->toBe(['Build', 'Design', 'Ship', 'Spike']);

        // POSITIVE CONTROL: an unsearchable picker is a plain embedded select.
        [$plain] = qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title'));
        $setting = qbdPickerSetting($plain->toNode());

        expect($setting)->not->toHaveKey('optionsUrl')
            ->and($setting)->not->toHaveKey('searchable')
            ->and($setting['options'])->toHaveCount(4);
    });

    it('is found by the options route under filter.ruleBuilder.constraint, and not once the filter is hidden', function (): void {
        [$table, $picker] = qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable());

        expect($table->findAsyncFilter('queryBuilder.rules.tasks'))->toBe($picker)
            ->and($table->findAsyncFilter('queryBuilder.rules.tasks')?->searchResults(new QbdProject, 'spi'))->toBe([['value' => '4', 'label' => 'Spike']])
            ->and($table->findAsyncFilter('queryBuilder.rules.owner'))->toBeNull();

        [$hidden] = qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable(), hidden: true);

        expect($hidden->findAsyncFilter('queryBuilder.rules.tasks'))->toBeNull();
    });

    it('labels a picked record past the preloaded page, in the control and the chip', function (): void {
        app()->instance('request', Request::create('/t?'.http_build_query(['filter' => ['queryBuilder' => ['rules' => [
            ['type' => 'tasks', 'operator' => 'isRelatedTo', 'settings' => ['values' => ['4']]],
        ]]]])));

        [$table] = qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable()->preload()->optionsLimit(1));
        $node = $table->prepareAsyncOptionUrls(fn (string $field): string => "/options/{$field}")->toNode();

        // String values, as the client's rule draft holds them, so an integer key labels its chip.
        expect(qbdPickerSetting($node)['options'])->toBe([
            ['value' => '2', 'label' => 'Build'],
            ['value' => '4', 'label' => 'Spike'],
        ])
            ->and($node['props']['filters'][0]['indicators'][0]['label'])->toContain('Spike');
    });

    it('refuses a searchable picker with no options route, and one with nothing to search', function (): void {
        app()->instance('request', Request::create('/t'));

        expect(fn () => qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable())[0]->toNode())
            ->toThrow(InvalidArgumentException::class, 'The relationship constraint "tasks" has a searchable() picker, which fetches its records from the options route, and none was injected.')
            ->and(fn () => qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->searchable())[0]->toNode())
            ->toThrow(InvalidArgumentException::class, 'The relationship constraint "tasks" declares searchable() without selectable(), so there is no picker to search.')
            ->and(fn () => qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title')->preload())[0]->toNode())
            ->toThrow(InvalidArgumentException::class, 'The relationship constraint "tasks" declares preload() without searchable()');

        // POSITIVE CONTROL: the same picker with its route draws.
        expect(qbdPickerTable(RelationshipConstraint::make('tasks')->multiple()->selectable('title')->searchable())[0]
            ->prepareAsyncOptionUrls(fn (string $field): string => "/options/{$field}")
            ->toNode()['props']['filters'])->toHaveCount(1);
    });
});
