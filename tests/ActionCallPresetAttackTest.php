<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The self running presets on the call route (ADR-0170), asked as an attacker: a row the table does
 * not show, a kind the key does not name, a GET, a column outside the form, a reader the resource
 * policy refuses. Nothing runs and nothing is drawn for what is refused.
 */

class PatItem extends Model
{
    use SoftDeletes;

    protected $table = 'pat_items';

    protected $guarded = [];

    public $timestamps = false;
}

function patTable(Table $table): Table
{
    return $table->query(PatItem::query()->where('archived', false))->columns([TextColumn::make('name')])
        ->recordActions([
            EditAction::make()->schema([
                TextInput::make('name'),
                TextInput::make('code')->disabled(),
                TextInput::make('secret')->hidden(),
            ]),
            DeleteAction::make(),
            RestoreAction::make(),
            ForceDeleteAction::make(),
        ])
        ->toolbarActions([DeleteBulkAction::make(), RestoreBulkAction::make(), ForceDeleteBulkAction::make()]);
}

class PatPage extends Page
{
    protected function content(): array
    {
        return [
            CreateAction::make()->model(PatItem::class)->schema([
                TextInput::make('name')->required(),
                TextInput::make('code')->disabled(),
                TextInput::make('secret')->hidden(),
            ]),
            patTable(Table::make('items')),
        ];
    }
}

class PatResource extends Resource
{
    protected static ?string $model = PatItem::class;

    protected static ?string $slug = 'pat-items';

    public static function table(Table $table): Table
    {
        return patTable($table);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => PatListItems::class];
    }
}

class PatListItems extends ListRecords
{
    #[Override]
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->model(PatItem::class)->schema([TextInput::make('name')->required()])];
    }
}

class PatItemPolicy
{
    /** @var array<string, bool> */
    public static array $allow = [];

    public function viewAny(mixed $user): bool
    {
        return true;
    }

    public function create(mixed $user): bool
    {
        return self::$allow['create'] ?? true;
    }

    public function update(mixed $user, PatItem $item): bool
    {
        return self::$allow['update'] ?? true;
    }

    public function delete(mixed $user, PatItem $item): bool
    {
        return (self::$allow['delete'] ?? true) && $item->name !== 'Kept';
    }

    public function deleteAny(mixed $user): bool
    {
        return self::$allow['deleteAny'] ?? true;
    }

    public function restore(mixed $user, PatItem $item): bool
    {
        return self::$allow['restore'] ?? true;
    }

    public function restoreAny(mixed $user): bool
    {
        return self::$allow['restoreAny'] ?? true;
    }

    public function forceDelete(mixed $user, PatItem $item): bool
    {
        return self::$allow['forceDelete'] ?? true;
    }

    public function forceDeleteAny(mixed $user): bool
    {
        return self::$allow['forceDeleteAny'] ?? true;
    }
}

const PAT_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

beforeEach(function (): void {
    PatItemPolicy::$allow = [];

    Schema::create('pat_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->default('c');
        $table->string('secret')->default('s');
        $table->boolean('archived')->default(false);
        $table->softDeletes();
    });

    PatItem::insert([
        ['id' => 1, 'name' => 'Kept', 'archived' => false, 'deleted_at' => null],
        ['id' => 2, 'name' => 'Shown', 'archived' => false, 'deleted_at' => null],
        ['id' => 3, 'name' => 'Archived', 'archived' => true, 'deleted_at' => null],
        ['id' => 4, 'name' => 'Trashed', 'archived' => false, 'deleted_at' => '2026-01-01 00:00:00'],
    ]);

    Gate::policy(PatItem::class, PatItemPolicy::class);
    Page::route('pat', PatPage::class);
    PatResource::routes();
});

/** @return array<string, array<string, mixed>> every table row drawn, by the row's key */
function patRows(array $tree): array
{
    $rows = [];
    $walk = static function (array $node) use (&$walk, &$rows): void {
        foreach ($node['props']['rows'] ?? [] as $row) {
            $rows[(string) $row['_key']] = $row;
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $walk($value);
            }
        }
    };
    $walk($tree);

    return $rows;
}

/** @return array<int, array<string, mixed>> every row as stored, trashed included */
function patState(): array
{
    return PatItem::withTrashed()->orderBy('id')->get()->keyBy('id')->map(static fn (PatItem $item): array => [...$item->only(['name', 'code', 'secret', 'archived']), 'deleted_at' => $item->deleted_at?->toDateTimeString()])->all();
}

it('runs no preset on a row the table does not show, a trashed one it hides included', function (string $path, array $body): void {
    $before = patState();

    foreach (['/pat', '/pat-items'] as $page) {
        $this->actingAs(new User)->post($page.'/'.Page::CALL_SEGMENT.'/'.$path, $body)->assertNotFound();
    }

    expect(patState())->toBe($before);
})->with([
    'delete an archived row' => ['delete/3', []],
    'edit an archived row' => ['edit/3', ['name' => 'Hacked']],
    'restore a trashed row the table hides' => ['restore/4', []],
    'force delete a trashed row the table hides' => ['forceDelete/4', []],
    'force delete a row it is hidden for' => ['forceDelete/2', []],
    'restore a row it is hidden for' => ['restore/2', []],
    'a row preset sent as a bulk one' => ['delete/2?bulk=1', []],
    'a bulk preset sent as a row one' => ['deleteBulk', ['records' => ['2']]],
    'a bulk preset given a record' => ['deleteBulk/2?bulk=1', ['records' => ['2']]],
    'a preset no table draws' => ['replicate/2', []],
]);

it('answers a GET to a preset\'s call with no write', function (): void {
    $before = patState();

    $this->get('/pat/'.Page::CALL_SEGMENT.'/delete/2')->assertStatus(405);
    $this->get('/pat/'.Page::CALL_SEGMENT.'/deleteBulk?bulk=1&records[]=2')->assertStatus(405);

    expect(patState())->toBe($before);
});

it('keeps a bulk preset\'s selection inside the rows the table shows, explicit and all matching', function (): void {
    $this->post('/pat/'.Page::CALL_SEGMENT.'/deleteBulk?bulk=1', ['records' => ['3', '4', '2']])->assertRedirect();

    expect(PatItem::withTrashed()->find(3)?->trashed())->toBeFalse()
        ->and(PatItem::withTrashed()->find(2)?->trashed())->toBeTrue();

    $this->post('/pat/'.Page::CALL_SEGMENT.'/forceDeleteBulk?bulk=1', ['mode' => 'all'])->assertRedirect();

    // The table hides the trashed and archived rows, so all matching force deletes only the shown one, as v5 force deletes any selected row.
    expect(PatItem::withTrashed()->pluck('id')->all())->toBe([2, 3, 4]);

    $this->post('/pat/'.Page::CALL_SEGMENT.'/deleteBulk?bulk=1', ['mode' => 'all'])->assertRedirect();

    expect(PatItem::query()->pluck('id')->all())->toBe([3]);
});

it('writes only the fields its form draws enabled, on create and edit', function (): void {
    $smuggled = ['code' => 'x', 'secret' => 'x', 'archived' => true, 'id' => 99, 'deleted_at' => '2026-01-01 00:00:00'];

    $this->post('/pat/'.Page::CALL_SEGMENT.'/edit/2', ['name' => 'Renamed', ...$smuggled])->assertRedirect();
    $this->post('/pat/'.Page::CALL_SEGMENT.'/create', ['name' => 'Made', ...$smuggled])->assertRedirect();

    $state = patState();

    expect($state[2])->toBe(['name' => 'Renamed', 'code' => 'c', 'secret' => 's', 'archived' => 0, 'deleted_at' => null])
        ->and(array_keys($state))->toBe([1, 2, 3, 4, 5])
        ->and($state[5])->toBe(['name' => 'Made', 'code' => 'c', 'secret' => 's', 'archived' => 0, 'deleted_at' => null]);
});

it('draws no resource preset the policy refuses, anywhere in the page props, and answers its call with 403', function (string $ability, string $key, string $path, array $body): void {
    $this->actingAs(new User);

    $allowed = $this->get('/pat-items', PAT_INERTIA)->assertOk()->json('props');
    expect(json_encode($allowed))->toContain('"key":"'.$key.'"');

    PatItemPolicy::$allow[$ability] = false;
    $before = patState();

    $props = $this->get('/pat-items', PAT_INERTIA)->assertOk()->json('props');
    $hidden = collect(patRows($props))->every(static fn (array $row): bool => in_array($key, $row['_hiddenActions'] ?? [], true));

    expect(str_contains((string) json_encode($props), '"key":"'.$key.'"') === false || $hidden)->toBeTrue();

    $this->post('/pat-items/'.Page::CALL_SEGMENT.'/'.$path, $body)->assertForbidden();

    expect(patState())->toBe($before);
})->with([
    'create' => ['create', 'create', 'create', ['name' => 'Made']],
    'update' => ['update', 'edit', 'edit/2', ['name' => 'Hacked']],
    'delete' => ['delete', 'delete', 'delete/2', []],
    'deleteAny' => ['deleteAny', 'deleteBulk', 'deleteBulk?bulk=1', ['records' => ['2']]],
    'restoreAny' => ['restoreAny', 'restoreBulk', 'restoreBulk?bulk=1', ['mode' => 'all']],
    'forceDeleteAny' => ['forceDeleteAny', 'forceDeleteBulk', 'forceDeleteBulk?bulk=1', ['records' => ['2']]],
]);

it('hides a resource\'s DeleteAction only on the row its policy refuses, and refuses that row\'s call', function (): void {
    $this->actingAs(new User);

    $rows = patRows($this->get('/pat-items', PAT_INERTIA)->assertOk()->json('props.envelope'));

    expect($rows['1']['_hiddenActions'] ?? [])->toContain('delete')
        ->and($rows['2']['_hiddenActions'] ?? [])->not->toContain('delete');

    $this->post('/pat-items/'.Page::CALL_SEGMENT.'/delete/1')->assertForbidden();
    $this->post('/pat-items/'.Page::CALL_SEGMENT.'/delete/2')->assertRedirect();

    expect(PatItem::query()->pluck('id')->all())->toBe([1, 3]);
});
