<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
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
            Action::make('Grade')->key('grade')->requiresConfirmation()->action(static function (TafDepartment $record, array $arguments): void {
                $record->update(Validator::make($arguments, ['grade' => ['required', 'in:A,B,C']])->validate());
            }),
            Action::make('Ship')->key('ship')->action('/ship')->arguments(['qty' => '1'])
                ->modalHeading(static fn (array $arguments): string => 'Ship '.$arguments['qty'])
                ->modalDescription(static fn (TafDepartment $record, array $arguments): string => $record->name.' x'.$arguments['qty'])
                ->fillForm(static fn (array $arguments): array => ['note' => 'qty '.$arguments['qty']])
                ->hidden(static fn (array $arguments): bool => $arguments['qty'] === '9')
                ->schema([TextInput::make('note')]),
            Action::make('Rename')->key('rename')->action('/rename')->schema([TextInput::make('name')])->disabled(fn (TafDepartment $record): bool => $record->name === 'Sales'),
            Action::make('Audit')->key('audit')->action('/audit')->requiresConfirmation()->authorize('update')->authorizationMessage('Not yours')->authorizationNotification(),
            ViewAction::make('Peek')->key('peek')->arguments(['tab' => 'main'])->modalHeading(static fn (array $arguments): string => 'Peek '.$arguments['tab'])->schema([TextEntry::make('name')]),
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
        $table->string('grade')->nullable();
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

// ADR-0168 amendment 3: the link's values reach the action as v5 mounts them, merged over the declared ones.
it('hands the link\'s tableActionArguments to the action, merged over the declared ones and sealed to its request', function (): void {
    $mounted = tafTableProps($this, '?tableAction=tag&tableActionRecord=1&tableActionArguments[color]=blue&tableActionArguments[size]=xl')['mountedRecordAction'];

    expect($mounted['action'])->toBe('tag')
        ->and(SealedArguments::open('post /tag', $mounted['arguments']))->toBe(['color' => 'blue', 'size' => 'xl']);

    $plain = tafTableProps($this, '?tableAction=ping&tableActionRecord=1&tableActionArguments[color]=red')['mountedRecordAction'];

    expect(SealedArguments::open('post /ping', $plain['arguments']))->toBe(['color' => 'red'])
        // The table's own node keeps the declared arguments for every other row.
        ->and(SealedArguments::open('post /tag', tafTableProps($this, '?tableAction=tag&tableActionRecord=1&tableActionArguments[color]=blue')['recordActions'][2]['props']['arguments']))->toBe(['color' => 'red'])
        ->and(tafTableProps($this, '?tableAction=tag&tableActionRecord=1')['mountedRecordAction'])->not->toHaveKey('arguments');
});

it('runs a closure with the link\'s hostile value, which the closure validates', function (): void {
    $mounted = tafTableProps($this, '?tableAction=grade&tableActionRecord=1&tableActionArguments[grade]=%3Cscript%3E')['mountedRecordAction'];

    $this->post('/taf-departments/'.Page::CALL_SEGMENT.'/grade/1', [SealedArguments::REQUEST_KEY => $mounted['arguments']])
        ->assertSessionHasErrors('grade');

    expect(TafDepartment::query()->find(1)?->grade)->toBeNull();

    $mounted = tafTableProps($this, '?tableAction=grade&tableActionRecord=1&tableActionArguments[grade]=A')['mountedRecordAction'];

    $this->post('/taf-departments/'.Page::CALL_SEGMENT.'/grade/1', [SealedArguments::REQUEST_KEY => $mounted['arguments']])->assertRedirect();

    expect(TafDepartment::query()->find(1)?->grade)->toBe('A');
});

it('opens nothing for a missing record, one the table leaves out, an action hidden for it, an unknown action or one with no modal', function (string $query): void {
    expect(tafTableProps($this, $query))->not->toHaveKey('mountedRecordAction');
})->with([
    'missing record' => '?tableAction=view&tableActionRecord=99',
    'outside the table query' => '?tableAction=view&tableActionRecord=3',
    'hidden for the record' => '?tableAction=view&tableActionRecord=2',
    'unknown action' => '?tableAction=delete&tableActionRecord=1',
    'arguments as a string' => '?tableAction=tag&tableActionRecord=1&tableActionArguments=red',
    'arguments without names' => '?tableAction=tag&tableActionRecord=1&tableActionArguments[]=red',
    'arguments that are not UTF-8' => '?tableAction=tag&tableActionRecord=1&tableActionArguments[color]=%FF',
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

// The modal's own closures read the merged arguments where a link opens it (ADR-0168 amendment 3, as v5 mounts with them).
it('draws the linked modal with the link\'s arguments in its heading, description, fill and visibility closures', function (): void {
    $mounted = tafTableProps($this, '?tableAction=ship&tableActionRecord=1&tableActionArguments[qty]=5')['mountedRecordAction'];
    $node = $mounted['node'];

    expect($node['key'])->toBe('ship')
        ->and($node['props']['modal']['heading'])->toBe('Ship 5')
        ->and($node['props']['modal']['description'])->toBe('Sales x5')
        ->and(json_encode($node))->toContain('qty 5')
        ->and($node['props']['arguments'])->toBe($mounted['arguments']);

    $list = tafTableProps($this, '?tableAction=ship&tableActionRecord=1&tableActionArguments[qty]=5');
    $row = array_values(array_filter($list['recordActions'], static fn (array $action): bool => ($action['key'] ?? null) === 'ship'))[0];

    // Every other row keeps the declared arguments, and a link without arguments sends no node.
    expect($row['props']['modal']['heading'])->toBe('Ship 1')
        ->and(tafTableProps($this, '?tableAction=ship&tableActionRecord=1')['mountedRecordAction'])->not->toHaveKey('node')
        // The action's visibility is asked with the link's arguments too, as v5 mounts it before it asks.
        ->and(tafTableProps($this, '?tableAction=ship&tableActionRecord=1&tableActionArguments[qty]=9'))->not->toHaveKey('mountedRecordAction');
});

// v5 mounts the linked action with the link's arguments (InteractsWithActions.php:622-623), so a mount pass reads them as the opening did.
it('hands the link\'s arguments to the linked action\'s mount pass, and to no other row\'s', function (string $query, string $heading): void {
    $answer = $this->post('/taf-departments/'.Page::REACTIVE_SEGMENT.$query, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'peek', Page::REACTIVE_RECORD_KEY => '1', Page::REACTIVE_MOUNTING_KEY => true]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($answer['props']['modal']['heading'] ?? null)->toBe($heading);
})->with([
    'linked' => ['?tableAction=peek&tableActionRecord=1&tableActionArguments[tab]=notes', 'Peek notes'],
    'not linked' => ['', 'Peek main'],
    'another record linked' => ['?tableAction=peek&tableActionRecord=2&tableActionArguments[tab]=notes', 'Peek main'],
    'another action linked' => ['?tableAction=view&tableActionRecord=1&tableActionArguments[tab]=notes', 'Peek main'],
]);

// v5 refuses the mount with the refusal as a toast (actions/src/Concerns/InteractsWithActions.php:179-185).
it('opens no row action the policy refuses under authorizationNotification(), and sends the refusal as a toast', function (): void {
    TafDepartmentPolicy::$update = false;

    expect(tafTableProps($this, '?tableAction=audit&tableActionRecord=1'))->not->toHaveKey('mountedRecordAction')
        // The answer took the toast (the next test reads it there), so nothing is left for the next request.
        ->and(Notification::flashed())->toBe([]);

    // The positive control: the reader the policy allows gets the modal.
    TafDepartmentPolicy::$update = true;

    expect(tafTableProps($this, '?tableAction=audit&tableActionRecord=1')['mountedRecordAction']['action'])->toBe('audit');
});

it('draws the refusal toast of a ?tableAction= link on the page the link opens, not on the next request', function (): void {
    TafDepartmentPolicy::$update = false;

    $props = $this->get('/taf-departments?tableAction=audit&tableActionRecord=1', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props');

    expect(array_column($props['oriel']['notifications'], 'title'))->toBe(['Not yours']);
});

// Through the web group, so the session starts, saves and ages its flash as a real reader's does.
it('draws each refusal toast on one answer only, across requests in a row', function (): void {
    Route::middleware('web')->group(fn () => TafDepartmentResource::routes());
    TafDepartmentPolicy::$update = false;
    $toasts = fn (string $query): array => array_column($this->get('/taf-departments'.$query, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.oriel.notifications'), 'title');

    expect($toasts('?tableAction=audit&tableActionRecord=1'))->toBe(['Not yours'])
        ->and($toasts('?tableAction=audit&tableActionRecord=1'))->toBe(['Not yours'])
        ->and($toasts(''))->toBe([]);
});

it('draws a toast sent before a redirect on the visit that follows it, once', function (): void {
    Route::middleware('web')->group(fn () => TafDepartmentResource::routes());
    Route::middleware('web')->get('/taf-toast', function () {
        Notification::make()->title('Saved')->send();

        return redirect('/taf-departments');
    });
    $toasts = fn (): array => array_column($this->get('/taf-departments', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.oriel.notifications'), 'title');

    $this->get('/taf-toast')->assertRedirect('/taf-departments');

    expect($toasts())->toBe(['Saved'])
        ->and($toasts())->toBe([]);
});
