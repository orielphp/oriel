<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A table with a column manager names its stored preference with a stable key (ADR-0025
 * amendment, decision D19). v5 keys the choice on the md5 of the Livewire component class
 * (HasColumnManager::getTableColumnsSessionKey()), so it is shared across records: the key here
 * derives from the declaring class and the table's id, never a record or an address.
 */
class CkProject extends Model
{
    protected $table = 'ck_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<CkTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(CkTask::class, 'project_id');
    }
}

class CkTask extends Model
{
    protected $table = 'ck_tasks';

    protected $guarded = [];

    public $timestamps = false;
}

class CkTasksManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title'), TextColumn::make('note')->toggleable()]);
    }
}

class CkPlainTasksManager extends CkTasksManager
{
    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('title')]);
    }
}

function ckColumns(): array
{
    return [TextColumn::make('name'), TextColumn::make('email')->toggleable()];
}

class CkPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('members')->columns(ckColumns())->records([['_key' => '1', 'name' => 'Ada', 'email' => 'ada@example.com']]),
            Table::make('guests')->queryStringIdentifier('g')->columns(ckColumns())->records([['_key' => '1', 'name' => 'Ada', 'email' => 'ada@example.com']]),
            Table::make('plain')->queryStringIdentifier('p')->columns([TextColumn::make('name')])->records([['_key' => '1', 'name' => 'Ada']]),
        ];
    }
}

class CkTwinPage extends Page
{
    protected function content(): array
    {
        return [Table::make('members')->columns(ckColumns())->records([['_key' => '1', 'name' => 'Ada', 'email' => 'ada@example.com']])];
    }
}

class CkRecordPage extends Page
{
    protected function content(): array
    {
        return [Region::make('tasks')];
    }

    protected function regions(): array
    {
        return ['tasks' => fn (): array => [CkTasksManager::getTable(CkProject::findOrFail(request()->route('id')))]];
    }
}

class CkRecordTwinPage extends CkRecordPage {}

beforeEach(function (): void {
    Schema::create('ck_projects', function (Blueprint $table): void {
        $table->id();
    });
    Schema::create('ck_tasks', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id')->nullable();
        $table->string('title')->nullable();
        $table->string('note')->nullable();
    });
    CkProject::insert([['id' => 1], ['id' => 2]]);

    Page::route('ck', CkPage::class);
    Page::route('ck-twin', CkTwinPage::class);
    Page::route('ck-record/{id}', CkRecordPage::class);
    Page::route('ck-twin-record/{id}', CkRecordTwinPage::class);
});

/** @return array<string, array<string, mixed>> the page's tables' props by id */
function ckPageTables(mixed $test, string $uri): array
{
    $page = $test->get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json();

    return collect($page['props']['envelope']['schema']['children'])->mapWithKeys(fn (array $node): array => [$node['props']['id'] => $node['props']])->all();
}

it('sends the same key for a manager\'s table on two record pages', function (): void {
    $first = CkTasksManager::getTable(CkProject::find(1))->toNode()['props']['columnManager']['key'] ?? null;
    $second = CkTasksManager::getTable(CkProject::find(2))->toNode()['props']['columnManager']['key'] ?? null;

    expect($first)->toBeString()->toMatch('/^[0-9a-f]{12}$/')->and($second)->toBe($first);
});

it('sends a different key for each table on one page, and for the same id on another page', function (): void {
    $here = ckPageTables($this, '/ck');
    $there = ckPageTables($this, '/ck-twin');

    expect($here['members']['columnManager']['key'])->toBeString()
        ->and($here['guests']['columnManager']['key'])->not->toBe($here['members']['columnManager']['key'])
        ->and($there['members']['columnManager']['key'])->toBeString()->not->toBe($here['members']['columnManager']['key']);
});

it('keeps the key across requests and names neither a class nor an address', function (): void {
    $first = ckPageTables($this, '/ck')['members']['columnManager']['key'];
    $second = ckPageTables($this, '/ck?search=x')['members']['columnManager']['key'];

    expect($second)->toBe($first)->and($first)->not->toContain('Ck')->not->toContain('/');
});

it('sends no key from a table with no column manager', function (): void {
    expect(ckPageTables($this, '/ck')['plain'])->not->toHaveKey('columnManager')
        ->and(CkPlainTasksManager::getTable(CkProject::find(1))->toNode()['props'])->not->toHaveKey('columnManager');
});

it('sends the same key for a manager\'s table drawn on two record pages', function (): void {
    $key = fn (int $id): ?string => $this->get("/ck-record/{$id}", ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.regions.tasks.0.props.columnManager.key');

    expect($key(1))->toBeString()->and($key(2))->toBe($key(1));
});

it('sends one key for a manager\'s table drawn by two different pages, as v5 keys the manager class', function (): void {
    $key = fn (string $uri): ?string => $this->get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.regions.tasks.0.props.columnManager.key');

    expect($key('/ck-record/1'))->toBeString()->and($key('/ck-twin-record/1'))->toBe($key('/ck-record/1'));
});
