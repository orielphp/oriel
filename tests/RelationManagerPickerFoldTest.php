<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Support\LikeTerm;

/*
 * The attach and associate picker folds case through the one rule MorphToSelect's type and a select
 * column's relationship search already share, LikeTerm::foldsCaseInsensitively(): v5's default of
 * forced on PostgreSQL and off elsewhere, an explicit setting winning.
 */
class PfProject extends Model
{
    protected $table = 'pf_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<PfTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(PfTask::class, 'project_id');
    }
}

class PfTask extends Model
{
    protected $table = 'pf_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class PfDefaultManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $recordTitleAttribute = 'title';

    public function table(Table $table): Table
    {
        return $table;
    }
}

class PfForcedManager extends PfDefaultManager
{
    protected static ?bool $forceSearchCaseInsensitive = true;
}

class PfUnforcedManager extends PfDefaultManager
{
    protected static ?bool $forceSearchCaseInsensitive = false;
}

beforeEach(function (): void {
    Schema::create('pf_projects', function (Blueprint $table): void {
        $table->id();
    });
    Schema::create('pf_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title');
    });

    PfProject::insert([['id' => 1]]);
    PfTask::insert([['id' => 1, 'title' => 'Alpha'], ['id' => 2, 'title' => 'Beta']]);
});

/** @return list<string> the picker's SQL for one search */
function pfSql(string $manager): array
{
    DB::enableQueryLog();
    DB::flushQueryLog();

    $labels = array_column($manager::attachableOptions(PfProject::find(1), 'ALP'), 'label');

    expect($labels)->toBe(['Alpha']);

    return array_column(DB::getQueryLog(), 'query');
}

it('compares lower(column) when the manager forces the fold', function (): void {
    expect(implode(' ', pfSql(PfForcedManager::class)))->toContain('lower("pf_tasks"."title")');
});

it('does not fold under SQLite by default, and not when forced off', function (string $manager): void {
    expect(implode(' ', pfSql($manager)))->not->toContain('lower(');
})->with([PfDefaultManager::class, PfUnforcedManager::class]);

it('shares one rule for the default and the explicit setting', function (?bool $forced, string $driver, bool $folds): void {
    expect(LikeTerm::foldsCaseInsensitively($forced, $driver))->toBe($folds);
})->with([
    'default on pgsql' => [null, 'pgsql', true],
    'default on mysql' => [null, 'mysql', false],
    'default on sqlite' => [null, 'sqlite', false],
    'forced on mysql' => [true, 'mysql', true],
    'forced off on pgsql' => [false, 'pgsql', false],
]);
