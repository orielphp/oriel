<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Configurations\SavedView;
use Oriel\Oriel\Schema\Filters\SelectFilter;
use Oriel\Oriel\Support\PersistedTableState;

/*
 * A table that opts in remembers its last explicit state in the session (ADR-0069 amendment of
 * 2026-12-21). The URL stays the only thing the server reads: a fresh arrival on a bare URL is
 * redirected to the URL carrying the remembered state, and a table's own bare state visit, marked
 * with X-Oriel-Table, forgets it.
 */

class TssMember extends Model
{
    protected $table = 'tss_members';

    protected $guarded = [];

    public $timestamps = false;
}

class TssPage extends Page
{
    /** @var (Closure(): array<int, Table>)|null */
    public static ?Closure $tables = null;

    protected function content(): array
    {
        return (self::$tables ?? fn (): array => [tssTable()])();
    }
}

function tssTable(string $id = 'members'): Table
{
    return Table::make($id)
        ->query(TssMember::query())
        ->columns([
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('role')->sortable()->searchable(isIndividual: true),
            TextColumn::make('team'),
        ])
        ->filters([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])->multiple()])
        ->groups([Group::make('team')])
        ->toolbarActions([BulkAction::make('Bump')->key('bump-'.$id)->action(static fn (): null => null)]);
}

const TSS_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];
const TSS_PARTIAL = [...TSS_INERTIA, 'X-Inertia-Partial-Component' => 'OrielPage', 'X-Inertia-Partial-Data' => 'envelope'];
const TSS_OWN = [...TSS_PARTIAL, 'X-Oriel-Table' => 'members'];

/** @return array<string, mixed> */
function tssState(string $path = 'tss', string $id = 'members'): array
{
    return session()->get(PersistedTableState::sessionKey($path, $id), []);
}

beforeEach(function (): void {
    TssPage::$tables = null;

    Schema::create('tss_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('role');
        $table->string('team');
    });

    TssMember::insert([
        ['name' => 'Ada Lovelace', 'role' => 'admin', 'team' => 'core'],
        ['name' => 'Grace Hopper', 'role' => 'member', 'team' => 'core'],
        ['name' => 'Katherine Johnson', 'role' => 'member', 'team' => 'ops'],
    ]);

    Route::middleware('web')->group(function (): void {
        Page::route('tss', TssPage::class);
        Page::route('tss-owner/{owner}', TssPage::class);
    });
});

afterEach(function (): void {
    Schema::dropIfExists('tss_members');
});

/** @return list<array<string, mixed>> */
function tssRows(mixed $response): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = data_get($response->json('props.envelope.schema'), 'children.0.props.rows', []);

    return $rows;
}

it('remembers nothing until a table opts in', function (): void {
    $this->get('/tss?sort=-name', TSS_INERTIA)->assertOk();
    $this->get('/tss', TSS_INERTIA)->assertOk();

    expect(tssState())->toBe([]);
});

it('exposes v5\'s persist methods, each off by default and each chainable', function (): void {
    $table = tssTable();

    expect($table->persistsFiltersInSession())->toBeFalse()
        ->and($table->persistsSearchInSession())->toBeFalse()
        ->and($table->persistsColumnSearchesInSession())->toBeFalse()
        ->and($table->persistsSortInSession())->toBeFalse()
        ->and($table->persistsGroupInSession())->toBeFalse()
        ->and($table->persistsRecordsPerPageInSession())->toBeFalse()
        ->and($table->persistSortInSession())->toBe($table)
        ->and($table->persistsSortInSession())->toBeTrue()
        ->and($table->persistsFiltersInSession())->toBeFalse()
        ->and($table->persistInSession()->persistsRecordsPerPageInSession())->toBeTrue()
        ->and($table->persistInSession(false)->persistsSortInSession())->toBeFalse();
});

it('stores a family the URL carries and restores it through one redirect on a bare arrival', function (string $family, string $query, string $expected): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $this->get('/tss?'.$query, TSS_INERTIA)->assertOk();
    expect(tssState())->toHaveKey($family);

    $response = $this->get('/tss', TSS_INERTIA);
    $response->assertRedirect();
    expect(urldecode((string) $response->headers->get('Location')))->toContain($expected);

    $this->get($response->headers->get('Location'), TSS_INERTIA)->assertOk();
})->with([
    'sort' => ['sort', 'sort=-name', 'sort=-name'],
    'search' => ['search', 'search=ada', 'search=ada'],
    'column search' => ['column_search', 'column_search[role]=adm', 'column_search[role]=adm'],
    'filter' => ['filter', 'filter[role][values][]=admin', 'filter[role][values][0]=admin'],
    'group' => ['group', 'group=team', 'group=team'],
    'per page' => ['per_page', 'per_page=25', 'per_page=25'],
]);

it('restores the drawn rows, not only the address', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $this->get('/tss?filter[role][values][]=admin', TSS_INERTIA)->assertOk();

    $followed = $this->get($this->get('/tss', TSS_INERTIA)->assertRedirect()->headers->get('Location'), TSS_INERTIA);

    expect(array_column(tssRows($followed), 'name'))->toBe(['Ada Lovelace']);
});

it('lets the URL win per family and remembers the URL\'s family', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $this->get('/tss?sort=-name&search=ada', TSS_INERTIA)->assertOk();

    $response = $this->get('/tss?sort=name', TSS_INERTIA);
    $location = urldecode((string) $response->headers->get('Location'));

    $response->assertRedirect();
    expect($location)->toContain('sort=name')->not->toContain('sort=-name')->toContain('search=ada')
        ->and(tssState()['sort'])->toBe('name');
});

it('stores only the families the table persists', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistSortInSession()];

    $this->get('/tss?sort=-name&search=ada', TSS_INERTIA)->assertOk();

    expect(array_keys(tssState()))->toBe(['sort']);
});

it('forgets what a bare state visit of the table\'s own means the reader cleared', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $this->get('/tss?sort=-name&search=ada', TSS_INERTIA)->assertOk();
    $this->get('/tss?sort=-name', TSS_OWN)->assertOk();

    expect(array_keys(tssState()))->toBe(['sort']);

    $this->get('/tss', TSS_OWN)->assertOk();

    expect(tssState())->toBe([]);
    $this->get('/tss', TSS_INERTIA)->assertOk();
});

it('forgets nothing for another table\'s visit or an unmarked reload', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->queryStringIdentifier('members')->persistInSession(), tssTable('other')->queryStringIdentifier('other')->persistInSession()];

    $this->get('/tss?members[sort]=-name&other[sort]=-name', TSS_INERTIA)->assertOk();
    $this->get('/tss?other[sort]=-name', [...TSS_PARTIAL, 'X-Oriel-Table' => 'other'])->assertOk();

    expect(tssState('tss', 'members'))->not->toBe([]);
});

it('restores silently inside a partial reload that is not the table\'s own, and tells the renderer', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $this->get('/tss?filter[role][values][]=admin&sort=-name', TSS_INERTIA)->assertOk();

    $response = $this->get('/tss', TSS_PARTIAL)->assertOk();
    $props = data_get($response->json('props.envelope.schema'), 'children.0.props');

    expect(array_column(tssRows($response), 'name'))->toBe(['Ada Lovelace'])
        ->and($props['restoredQuery'])->toBe(['filter[role][values][0]' => 'admin', 'sort' => '-name']);
});

it('pins the restored state into the table\'s own calls', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $this->get('/tss?filter[role][values][]=admin', TSS_INERTIA)->assertOk();

    $response = $this->get('/tss', TSS_PARTIAL)->assertOk();
    $bulk = urldecode((string) data_get($response->json('props.envelope.schema'), 'children.0.props.toolbarActions.0.props.action'));

    expect($bulk)->toContain('filter[role][values][0]=admin')->toContain('bulk=1');
});

it('names no restoredQuery when nothing was restored', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $props = data_get($this->get('/tss?sort=name', TSS_PARTIAL)->json('props.envelope.schema'), 'children.0.props');

    expect($props)->not->toHaveKey('restoredQuery');
});

it('never stores what the server would refuse from the URL', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $this->get('/tss?sort=bogus&per_page=7&filter[role][values][]=nobody&group=nope&column_search[missing]=x', TSS_INERTIA)->assertOk();

    expect(tssState())->not->toHaveKey('sort')->not->toHaveKey('per_page')->not->toHaveKey('group')->not->toHaveKey('column_search')
        ->and($this->get('/tss', TSS_INERTIA)->assertOk())->not->toBeNull();
});

it('drops a remembered value that no longer resolves instead of redirecting on it', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];
    session()->put(PersistedTableState::sessionKey('tss', 'members'), ['sort' => 'gone', 'search' => 'ada']);

    $location = urldecode((string) $this->get('/tss', TSS_INERTIA)->assertRedirect()->headers->get('Location'));

    expect($location)->toContain('search=ada')->not->toContain('gone')
        ->and(tssState())->toBe(['search' => 'ada']);
});

it('keeps two tables on one page apart and redirects once for both', function (): void {
    TssPage::$tables = fn (): array => [
        tssTable()->queryStringIdentifier('members')->persistInSession(),
        tssTable('guests')->queryStringIdentifier('guests')->persistInSession(),
    ];

    $this->get('/tss?members[sort]=-name&guests[search]=ada', TSS_INERTIA)->assertOk();

    $location = urldecode((string) $this->get('/tss', TSS_INERTIA)->assertRedirect()->headers->get('Location'));

    expect($location)->toContain('members[sort]=-name')->toContain('guests[search]=ada')
        ->and(tssState('tss', 'members'))->toBe(['sort' => '-name'])
        ->and(tssState('tss', 'guests'))->toBe(['search' => 'ada']);
});

it('keys the memory by the page\'s path, so an owner record keeps its own', function (): void {
    TssPage::$tables = fn (): array => [tssTable()->persistInSession()];

    $this->get('/tss-owner/1?sort=-name', TSS_INERTIA)->assertOk();

    $this->get('/tss-owner/2', TSS_INERTIA)->assertOk();
    $this->get('/tss-owner/1', TSS_INERTIA)->assertRedirect();
});

it('lets a named view beat the memory, and the memory beat a default view', function (): void {
    $views = [SavedView::make('names', 'Names')->parameters(['sort' => 'name']), SavedView::make('start', 'Start')->default()->parameters(['sort' => '-role'])];
    TssPage::$tables = fn (): array => [tssTable()->savedViews($views)->persistInSession()];

    $default = $this->get('/tss', TSS_INERTIA)->assertOk();
    expect(data_get($default->json('props.envelope.schema'), 'children.0.props.sort.column'))->toBe('role');

    $this->get('/tss?sort=-name', TSS_INERTIA)->assertOk();
    $this->get('/tss', TSS_INERTIA)->assertRedirect();

    $this->get('/tss?view=names', TSS_INERTIA)->assertOk();
    expect(tssState()['sort'])->toBe('name');
});

it('refuses to persist a records() table, which never reads state', function (): void {
    Table::make('rows')->columns([TextColumn::make('name')])->records([['_key' => '1', 'name' => 'Ada']])->persistSortInSession()->toNode();
})->throws(LogicException::class, 'never reads');

class TssPickerTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')])->persistInSession();
    }
}

it('strips the flags from a picker table, which shares its configuration with a list', function (): void {
    $table = ModalTableSelect::make('owner')->tableConfiguration(TssPickerTable::class)->getTable();

    expect($table->persistsSortInSession())->toBeFalse()->and($table->persistsFiltersInSession())->toBeFalse();
});
