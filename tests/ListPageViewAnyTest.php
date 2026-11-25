<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/*
 * ADR-0155: a resource's list page asks the model's viewAny policy on its GET, as v5's does, so
 * the sidebar item and the list answer the same gate.
 */
class LvProject extends Model
{
    protected $table = 'lv_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<LvTask, $this> */
    public function lvTasks(): HasMany
    {
        return $this->hasMany(LvTask::class, 'project_id');
    }
}

class LvTask extends Model
{
    protected $table = 'lv_tasks';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<LvProject, $this> */
    public function lvProject(): BelongsTo
    {
        return $this->belongsTo(LvProject::class, 'project_id');
    }
}

class LvPolicy
{
    public static bool $allows = true;

    public function viewAny(?object $user): bool
    {
        return static::$allows;
    }
}

/** A policy that answers other abilities but declares no viewAny. */
class LvViewOnlyPolicy
{
    public function view(?object $user, Model $record): bool
    {
        return false;
    }
}

class LvProjectResource extends Resource
{
    protected static ?string $model = LvProject::class;

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

class LvTaskResource extends LvProjectResource
{
    protected static ?string $model = LvTask::class;

    protected static ?string $parentResource = LvProjectResource::class;
}

beforeEach(function (): void {
    Schema::create('lv_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('lv_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('name');
    });

    LvProject::query()->create(['name' => 'Apollo']);
    LvTask::query()->create(['project_id' => 1, 'name' => 'Write docs']);
    LvPolicy::$allows = true;
    LvProjectResource::routes();
    LvTaskResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('lv_tasks');
    Schema::dropIfExists('lv_projects');
});

it('answers 403 on the list GET when the policy refuses viewAny', function (): void {
    Gate::policy(LvProject::class, LvPolicy::class);
    LvPolicy::$allows = false;

    $this->get('/lv-projects', ['X-Inertia' => 'true'])->assertForbidden();
});

it('draws the list when the policy allows viewAny', function (): void {
    Gate::policy(LvProject::class, LvPolicy::class);

    $this->get('/lv-projects', ['X-Inertia' => 'true'])->assertOk()->assertSee('Apollo');
});

it('draws the list for a model with no policy, or a policy without viewAny', function (?string $policy): void {
    if ($policy !== null) {
        Gate::policy(LvProject::class, $policy);
    }

    $this->get('/lv-projects', ['X-Inertia' => 'true'])->assertOk()->assertSee('Apollo');
})->with(['no policy' => [null], 'no viewAny method' => [LvViewOnlyPolicy::class]]);

it('lets a refusing Gate::before() stand where no policy answers, as v5 does', function (): void {
    $this->actingAs(new GenericUser(['id' => 1]));
    Gate::before(fn (): bool => false);

    $this->get('/lv-projects', ['X-Inertia' => 'true'])->assertForbidden();
});

it('asks a nested list\'s viewAny after its parent boundary', function (): void {
    Gate::policy(LvTask::class, LvPolicy::class);

    $this->get('/lv-projects/1/lv-tasks', ['X-Inertia' => 'true'])->assertOk()->assertSee('Write docs');

    LvPolicy::$allows = false;

    // A missing parent answers 404 before the refused viewAny is asked.
    $this->get('/lv-projects/9/lv-tasks', ['X-Inertia' => 'true'])->assertNotFound();
    $this->get('/lv-projects/1/lv-tasks', ['X-Inertia' => 'true'])->assertForbidden();
});
