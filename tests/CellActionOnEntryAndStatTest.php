<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;

/*
 * Decision D35: a cell action with a closure on an Entry and on a Stat is routed to the page's call
 * route as a column's cell action is, through the same walk. Every assertion reads the address the
 * node carries and what the route answers and runs.
 */
class CaeProject extends Model
{
    protected $table = 'cae_projects';

    protected $guarded = [];

    public $timestamps = false;
}

final class CaeLog
{
    /** @var list<mixed> */
    public static array $log = [];

    public static string $mode = 'plain';

    /** The action a test hangs on an entry or a stat, shaped by the mode. */
    public static function action(string $key): Action
    {
        $action = Action::make('Go')->key($key)->action(static function (array $arguments, Page $page, ?Model $record = null) use ($key): void {
            CaeLog::$log[] = [$key, $record?->getKey(), $page::class];
        });

        return match (self::$mode) {
            'hidden' => $action->hidden(),
            'disabled' => $action->disabled(),
            'unauthorized' => $action->authorize(false),
            'form' => Action::make('Go')->key($key)->schema([TextInput::make('note')->required()])->action(static function (array $data, ?Model $record = null) use ($key): void {
                CaeLog::$log[] = [$key, $record?->getKey(), $data];
            }),
            default => $action,
        };
    }
}

class CaeEntryPage extends Page
{
    protected function content(): array
    {
        return [
            Infolist::make()->record(CaeProject::query()->find(4))->schema([
                Section::make('About')->schema([
                    Tabs::make()->tabs([Tab::make('First')->schema([TextEntry::make('name')->action(CaeLog::action('entry'))])]),
                ]),
            ]),
        ];
    }
}

class CaeStatPage extends Page
{
    protected function content(): array
    {
        return [
            Grid::make(2)->schema([
                Stat::make('Open', 1)->action(CaeLog::action('stat')),
                Section::make('Nested')->schema([Stat::make('Closed', 2)->action(CaeLog::action('nested-stat'))]),
            ]),
            Region::make('side'),
        ];
    }

    protected function regions(): array
    {
        return ['side' => static fn (): array => [Stat::make('Later', 3)->action(CaeLog::action('region-stat'))]];
    }
}

class CaeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string']];
    }
}

class CaeViewProject extends ViewRecord {}

class CaeProjectResource extends Resource
{
    protected static ?string $model = CaeProject::class;

    protected static ?string $slug = 'cae-projects';

    protected static ?string $updateRequest = CaeRequest::class;

    public static function table(Table $table): Table
    {
        return $table->query(CaeProject::query())->columns([TextColumn::make('name')])->recordActions([
            ViewAction::make()->schema([TextEntry::make('name')->action(CaeLog::action('modal-entry'))]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([TextEntry::make('name')->action(CaeLog::action('view-entry'))]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'view' => CaeViewProject::class];
    }
}

beforeEach(function (): void {
    Schema::create('cae_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    CaeProject::insert([['id' => 4, 'name' => 'Apollo'], ['id' => 5, 'name' => 'Borealis']]);

    CaeLog::$log = [];
    CaeLog::$mode = 'plain';
    Page::route('cae-entry', CaeEntryPage::class);
    Page::route('cae-stat', CaeStatPage::class);
    CaeProjectResource::routes();
});

afterEach(function (): void {
    CaeLog::$mode = 'plain';
    Schema::dropIfExists('cae_projects');
});

const CAE_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

dataset('cell actions', [
    'an entry' => ['/cae-entry', 'entry', 4],
    'a stat' => ['/cae-stat', 'stat', null],
    'a stat in a section' => ['/cae-stat', 'nested-stat', null],
    'a stat in a declared region' => ['/cae-stat', 'region-stat', null],
    'an entry on the resource view page' => ['/cae-projects/5', 'view-entry', 5],
]);

it('draws a cell action with its call address, with no row key to fill', function (string $page, string $key): void {
    $envelope = test()->get($page, CAE_INERTIA)->assertOk()->json('props.envelope');

    $node = nodeWithKey($envelope, $key);

    // A region's node arrives by its own request; every other draws now.
    if ($key !== 'region-stat') {
        expect($node['props']['action'] ?? null)->toBe($page.'/'.Page::CALL_SEGMENT.'/'.$key);
    }
})->with([
    'an entry' => ['/cae-entry', 'entry'],
    'a stat' => ['/cae-stat', 'stat'],
    'a stat in a section' => ['/cae-stat', 'nested-stat'],
    'an entry on the resource view page' => ['/cae-projects/5', 'view-entry'],
]);

it('runs the cell action on the call route and injects what a column\'s cell action gets', function (string $page, string $key, ?int $record): void {
    $url = ($page === '/cae-projects/5' ? $page.'/' : $page.'/').Page::CALL_SEGMENT.'/'.$key;
    $region = $key === 'region-stat' ? '?'.Page::CALL_REGION.'=side' : '';

    test()->post($url.$region)->assertRedirect();

    expect(CaeLog::$log)->toHaveCount(1)
        ->and(CaeLog::$log[0][0])->toBe($key)
        ->and(CaeLog::$log[0][1])->toBe($record);
})->with('cell actions');

it('answers a hidden, a disabled and an unauthorized cell action as a column\'s cell action is answered', function (string $mode, int $status): void {
    CaeLog::$mode = $mode;

    foreach (['/cae-entry/'.Page::CALL_SEGMENT.'/entry', '/cae-stat/'.Page::CALL_SEGMENT.'/stat'] as $url) {
        test()->post($url)->assertStatus($status);
    }

    expect(CaeLog::$log)->toBe([]);
})->with([
    'hidden' => ['hidden', 404],
    'disabled' => ['disabled', 404],
    'unauthorized' => ['unauthorized', 403],
]);

it('runs the closure with the modal form\'s data, the whole round trip', function (string $page, string $key, ?int $record): void {
    CaeLog::$mode = 'form';

    $envelope = test()->get($page, CAE_INERTIA)->assertOk()->json('props.envelope');
    $node = nodeWithKey($envelope, $key);

    expect($node['props']['action'] ?? null)->toBe($page.'/'.Page::CALL_SEGMENT.'/'.$key);

    // An invalid submit runs nothing.
    test()->post($page.'/'.Page::CALL_SEGMENT.'/'.$key, ['note' => ''])->assertSessionHasErrors('note');
    expect(CaeLog::$log)->toBe([]);

    test()->post($page.'/'.Page::CALL_SEGMENT.'/'.$key, ['note' => 'hello'])->assertRedirect();

    expect(CaeLog::$log)->toBe([[$key, $record, ['note' => 'hello']]]);
})->with([
    'an entry' => ['/cae-entry', 'entry', 4],
    'a stat' => ['/cae-stat', 'stat', null],
]);

it('keeps a cell action out of a page that does not route it, loudly', function (): void {
    expect(fn () => Stat::make('Open', 1)->action(CaeLog::action('loose'))->toNode())->toThrow(LogicException::class, 'nothing routed it there');
});

it('runs a cell action of an entry in a row\'s view modal on the row the modal shows', function (): void {
    $props = test()->post('/cae-projects/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], Page::REACTIVE_ACTION_KEY => 'view', Page::REACTIVE_RECORD_KEY => '5', Page::REACTIVE_MOUNTING_KEY => true]], [
        ...CAE_INERTIA,
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props');

    // The modal's answer keeps the row placeholder for the client to fill, as a row action's does.
    expect($props[Page::ACTION_SCOPE_PROP]['slots']['modal-content'][0]['children'][0]['props']['action']['props']['action'])->toBe('/cae-projects/'.Page::CALL_SEGMENT.'/modal-entry/{key}');

    test()->post('/cae-projects/'.Page::CALL_SEGMENT.'/modal-entry/5')->assertRedirect();

    expect(CaeLog::$log)->toHaveCount(1)->and(CaeLog::$log[0][1])->toBe(5);
});

class CaeRepeatablePage extends Page
{
    protected function content(): array
    {
        return [
            Infolist::make()->record(['steps' => [['name' => 'One']]])->schema([
                RepeatableEntry::make('steps')->schema([TextEntry::make('name')->action(CaeLog::action('item-entry'))]),
            ]),
        ];
    }
}

it('leaves an entry inside a repeatable entry unrouted, which no item key could name, and says so when drawn', function (): void {
    Page::route('cae-repeatable', CaeRepeatablePage::class);

    test()->post('/cae-repeatable/'.Page::CALL_SEGMENT.'/item-entry')->assertNotFound();
    expect(fn () => test()->withoutExceptionHandling()->get('/cae-repeatable', CAE_INERTIA))->toThrow(LogicException::class, 'nothing routed it there');
});
