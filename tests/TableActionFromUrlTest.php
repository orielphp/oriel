<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * v5's `?tableAction=` and `?tableActionRecord=`: the list opens a row action's modal for a record
 * from the address, as a global search result of a resource without a view page links to it.
 */

class TafDepartment extends Model
{
    protected $table = 'taf_departments';

    protected $guarded = [];

    public $timestamps = false;
}

class TafDepartmentPolicy
{
    public static bool $view = true;

    public static bool $update = true;

    public function view(mixed $user, TafDepartment $department): bool
    {
        return self::$view;
    }

    public function update(mixed $user, TafDepartment $department): bool
    {
        return self::$update;
    }
}

class TafDepartmentResource extends Resource
{
    protected static ?string $model = TafDepartment::class;

    protected static ?string $slug = 'taf-departments';

    public static function table(Table $table): Table
    {
        return $table->query(TafDepartment::query()->where('archived', false))->columns([TextColumn::make('name')])->recordActions([
            ViewAction::make()->schema([TextEntry::make('name')])->hidden(fn (TafDepartment $record): bool => $record->name === 'Secret'),
            Action::make('Ping')->key('ping')->action('/ping')->requiresConfirmation(),
            Action::make('Tag')->key('tag')->action('/tag')->arguments(['color' => 'red'])->requiresConfirmation(),
            Action::make('Rename')->key('rename')->action('/rename')->schema([TextInput::make('name')])->disabled(fn (TafDepartment $record): bool => $record->name === 'Sales'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

beforeEach(function (): void {
    TafDepartmentPolicy::$view = true;
    TafDepartmentPolicy::$update = true;

    Schema::create('taf_departments', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->boolean('archived')->default(false);
    });

    TafDepartment::insert([
        ['id' => 1, 'name' => 'Sales', 'archived' => false],
        ['id' => 2, 'name' => 'Secret', 'archived' => false],
        ['id' => 3, 'name' => 'Gone', 'archived' => true],
    ]);

    Gate::policy(TafDepartment::class, TafDepartmentPolicy::class);
    TafDepartmentResource::routes();
});

/** @return array<string, mixed> */
function tafTableProps(mixed $test, string $query): array
{
    $find = static function (array $nodes) use (&$find): ?array {
        foreach ($nodes as $node) {
            if (($node['type'] ?? null) === 'table') {
                return $node['props'];
            }

            if (($found = $find($node['children'] ?? [])) !== null) {
                return $found;
            }
        }

        return null;
    };

    return $find($test->get('/taf-departments'.$query, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope.schema.children')) ?? [];
}

it('opens a row action\'s modal for the record the address names', function (): void {
    expect(tafTableProps($this, '?tableAction=rename&tableActionRecord=2')['mountedRecordAction']['action'])->toBe('rename');

    $mounted = tafTableProps($this, '?tableAction=view&tableActionRecord=1')['mountedRecordAction'];

    expect($mounted['action'])->toBe('view')
        ->and($mounted['row']['_key'])->toBe('1')
        ->and($mounted['row']['name'])->toBe('Sales');
});

it('opens a confirmation from the address, as v5 mounts its modal', function (): void {
    expect(tafTableProps($this, '?tableAction=ping&tableActionRecord=1')['mountedRecordAction']['action'])->toBe('ping');
});

it('reads tableActionArguments only as the arguments the action\'s author declared, never a value the reader chose', function (): void {
    expect(tafTableProps($this, '?tableAction=tag&tableActionRecord=1&tableActionArguments[color]=red')['mountedRecordAction']['action'])->toBe('tag')
        ->and(tafTableProps($this, '?tableAction=tag&tableActionRecord=1')['mountedRecordAction']['action'])->toBe('tag');
});

it('opens nothing for a missing record, one the table leaves out, an action hidden for it, an unknown action or one with no modal', function (string $query): void {
    expect(tafTableProps($this, $query))->not->toHaveKey('mountedRecordAction');
})->with([
    'missing record' => '?tableAction=view&tableActionRecord=99',
    'outside the table query' => '?tableAction=view&tableActionRecord=3',
    'hidden for the record' => '?tableAction=view&tableActionRecord=2',
    'unknown action' => '?tableAction=delete&tableActionRecord=1',
    'arguments the action does not declare' => '?tableAction=ping&tableActionRecord=1&tableActionArguments[color]=red',
    'an argument the action declares with another value' => '?tableAction=tag&tableActionRecord=1&tableActionArguments[color]=blue',
    'an argument beside the declared one' => '?tableAction=tag&tableActionRecord=1&tableActionArguments[color]=red&tableActionArguments[size]=xl',
    'arguments as a string' => '?tableAction=tag&tableActionRecord=1&tableActionArguments=red',
    'no record' => '?tableAction=view',
    'disabled for the record' => '?tableAction=rename&tableActionRecord=1',
    'an array for the action' => '?tableAction[]=view&tableActionRecord=1',
    'an array for the record' => '?tableAction=view&tableActionRecord[]=1',
    'a very long record key' => '?tableAction=view&tableActionRecord='.str_repeat('9', 5000),
    'a very long action name' => '?tableAction='.str_repeat('v', 5000).'&tableActionRecord=1',
]);

it('links a global search result of a resource without record pages to the list with its view modal open', function (): void {
    expect(TafDepartmentResource::getGlobalSearchResultUrl(TafDepartment::find(1)))->toBe('/taf-departments?tableAction=view&tableActionRecord=1');

    TafDepartmentPolicy::$view = false;

    expect(TafDepartmentResource::getGlobalSearchResultUrl(TafDepartment::find(1)))->toBe('/taf-departments?tableAction=edit&tableActionRecord=1');

    TafDepartmentPolicy::$update = false;

    expect(TafDepartmentResource::getGlobalSearchResultUrl(TafDepartment::find(1)))->toBeNull();
});
