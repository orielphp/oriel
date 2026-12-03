<?php

declare(strict_types=1);

use Illuminate\Bus\PendingBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Oriel\Oriel\Exports\Enums\ExportFormat;
use Oriel\Oriel\Exports\ExportColumn;
use Oriel\Oriel\Exports\Exporter;
use Oriel\Oriel\Exports\Jobs\CreateXlsxFile;
use Oriel\Oriel\Exports\Jobs\ExportCompletion;
use Oriel\Oriel\Exports\Jobs\PrepareCsvExport;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Exports\OrielExports;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\ExportBulkAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

// Mirrors v5's export. The testing queue is synchronous, so a submit runs the whole batch.

class XptUser extends AuthUser
{
    use Notifiable;

    protected $table = 'xpt_users';

    protected $guarded = [];

    public $timestamps = false;
}

class XptTeam extends Model
{
    protected $table = 'xpt_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class XptMember extends Model
{
    protected $table = 'xpt_members';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<XptTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(XptTeam::class, 'team_id');
    }

    /** @return HasMany<XptMember, $this> */
    public function mentees(): HasMany
    {
        return $this->hasMany(XptMember::class, 'mentor_id');
    }
}

class XptMemberExporter extends Exporter
{
    protected static ?string $model = XptMember::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name'),
            ExportColumn::make('email')->label('Email address'),
            ExportColumn::make('team.name'),
            ExportColumn::make('mentees_count')->counts('mentees')->enabledByDefault(false),
            ExportColumn::make('bio')->limit(5)->preventFormulaInjection()->enabledByDefault(false),
            ExportColumn::make('initials')->state(fn (XptMember $record): string => strtoupper(substr((string) $record->getAttribute('name'), 0, 2)))->prefix('<')->suffix('>')->enabledByDefault(false),
            ExportColumn::make('secret')->hidden(),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return "{$export->successful_rows} members exported.";
    }
}

class XptTabExporter extends XptMemberExporter
{
    public static function getCsvDelimiter(): string
    {
        return "\t";
    }
}

class XptOrScopedExporter extends XptMemberExporter
{
    public static function modifyQuery(Builder $query): Builder
    {
        return $query->where('email', 'like', '%nomatch')->orWhere('name', 'Grace');
    }
}

function xptTable(string $exporter = XptMemberExporter::class, ?Closure $actionScope = null): Table
{
    return Table::make('members')
        ->query(XptMember::query())
        ->columns([TextColumn::make('name')->searchable()->sortable(), TextColumn::make('email')->toggledHiddenByDefault()])
        ->headerActions([
            ExportAction::make()->exporter($exporter)->modifyQueryUsing($actionScope)->action('/xpt/export/export')->chunkSize(2),
            ExportAction::make()->key('hidden-export')->exporter(XptMemberExporter::class)->action('/xpt/export/hidden-export')->hidden(),
            ExportAction::make()->key('disabled-export')->exporter(XptMemberExporter::class)->action('/xpt/export/disabled-export')->disabled(),
            ExportAction::make()->key('told-export')->exporter(XptMemberExporter::class)->action('/xpt/export/told-export')->authorize(fn (): bool => false)->authorizationMessage('Not allowed')->authorizationNotification(),
            ExportAction::make()->key('refused-export')->exporter(XptMemberExporter::class)->action('/xpt/export/refused-export')->authorize(fn (): bool => false),
            ExportAction::make()->key('staff-export')->exporter(XptMemberExporter::class)->action('/xpt/export/staff-export')->authGuard('staff'),
        ])
        ->toolbarActions([ExportBulkAction::make()->exporter($exporter)->modifyQueryUsing($actionScope)->action('/xpt/export/export-selected')]);
}

class XptHeaderListMembers extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [ExportAction::make()->exporter(XptMemberExporter::class)];
    }
}

/** v5 places export in the list page's getHeaderActions(), exporting the table's query (ADR-0160). */
class XptHeaderMemberResource extends Resource
{
    protected static ?string $model = XptMember::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function getPages(): array
    {
        return ['index' => XptHeaderListMembers::class];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->searchable(), TextColumn::make('email')->toggledHiddenByDefault()]);
    }
}

class XptPage extends Page
{
    protected function content(): array
    {
        return [xptTable()];
    }
}

/** @return array<string, mixed> the default column map, every enabled-by-default column ticked */
function xptColumnMap(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => ['isEnabled' => true, 'label' => 'Name'],
        'email' => ['isEnabled' => true, 'label' => 'Email address'],
        'team' => ['name' => ['isEnabled' => true, 'label' => 'Team']],
        'mentees_count' => ['isEnabled' => false],
        'bio' => ['isEnabled' => false],
        'initials' => ['isEnabled' => false],
    ], $overrides);
}

function xptCsv(Export $export): string
{
    $disk = $export->getFileDisk();
    $files = array_filter($disk->files($export->getFileDirectory()), static fn (string $file): bool => str_ends_with($file, '.csv') && ! str_ends_with($file, 'headers.csv'));
    sort($files);

    return implode('', array_map(static fn (string $file): string => (string) $disk->get($file), [$export->getFileDirectory().'/headers.csv', ...$files]));
}

beforeEach(function (): void {
    Storage::fake('local');
    config()->set('filesystems.default', 'local');
    config()->set('auth.providers.users.model', XptUser::class);
    config()->set('queue.batching.database', 'testing');

    Schema::create('xpt_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('password')->nullable();
    });
    Schema::create('xpt_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('xpt_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('bio')->nullable();
        $table->foreignId('team_id')->nullable();
        $table->foreignId('mentor_id')->nullable();
    });
    Schema::create('exports', function (Blueprint $table): void {
        $table->id();
        $table->timestamp('completed_at')->nullable();
        $table->string('file_disk');
        $table->string('file_name')->nullable();
        $table->string('exporter');
        $table->unsignedInteger('processed_rows')->default(0);
        $table->unsignedInteger('total_rows');
        $table->unsignedInteger('successful_rows')->default(0);
        $table->foreignId('user_id');
        $table->timestamps();
    });
    Schema::create('job_batches', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('name');
        $table->integer('total_jobs');
        $table->integer('pending_jobs');
        $table->integer('failed_jobs');
        $table->longText('failed_job_ids');
        $table->mediumText('options')->nullable();
        $table->integer('cancelled_at')->nullable();
        $table->integer('created_at');
        $table->integer('finished_at')->nullable();
    });
    Schema::create('notifications', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('type');
        $table->morphs('notifiable');
        $table->text('data');
        $table->timestamp('read_at')->nullable();
        $table->timestamps();
    });

    $red = XptTeam::create(['name' => 'Red']);
    $blue = XptTeam::create(['name' => 'Blue']);
    $ada = XptMember::create(['name' => 'Ada', 'email' => 'ada@example.com', 'bio' => '=HYPERLINK(1)', 'team_id' => $red->id]);
    XptMember::create(['name' => 'Grace', 'email' => 'grace@example.com', 'team_id' => $blue->id, 'mentor_id' => $ada->id]);
    XptMember::create(['name' => 'Alan', 'email' => 'alan@example.com', 'team_id' => $red->id, 'mentor_id' => $ada->id]);

    $this->reader = XptUser::create(['name' => 'Reader', 'email' => 'reader@example.com']);
    $this->other = XptUser::create(['name' => 'Other', 'email' => 'other@example.com']);

    Page::route('xpt', XptPage::class);
    OrielExports::tableRoutes('/xpt/export', fn () => xptTable());
    OrielExports::routes();
});

it('draws v5\'s modal: a ticked box and a label per visible column, the hidden one left out', function (): void {
    $envelope = $this->get('/xpt', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $export = nodeWithKey($envelope, ExportAction::KEY);

    $names = [];
    array_walk_recursive($export, function (mixed $value, string|int $key) use (&$names): void {
        if ($key === 'name' && is_string($value)) {
            $names[] = $value;
        }
    });

    expect($export['props']['label'])->toBe('Export xpt members')
        ->and($export['props']['modal']['heading'])->toBe('Export Xpt Members')
        ->and($export['props']['carriesTableState'])->toBeTrue()
        ->and($export['props']['reactive'])->toEndWith('/xpt/'.Page::REACTIVE_SEGMENT)
        ->and($names)->toContain('columnMap.name.isEnabled', 'columnMap.team.name.label', 'columnMap.initials.isEnabled')
        ->and($names)->not->toContain('columnMap.secret.isEnabled');
});

it('writes the table\'s rows as the reader sees them, in chunks, as CSV and XLSX, and notifies the reader', function (): void {
    $this->actingAs($this->reader)
        ->post('/xpt/export/export?search=a&sort=name', ['columnMap' => xptColumnMap(['name' => ['label' => 'Who']])])
        ->assertRedirect();

    $export = Export::query()->sole();

    expect($export->total_rows)->toBe(3)
        ->and($export->successful_rows)->toBe(3)
        ->and($export->completed_at)->not->toBeNull()
        ->and($export->user_id)->toBe($this->reader->id)
        ->and(count($export->getFileDisk()->files($export->getFileDirectory())))->toBe(4)
        ->and(xptCsv($export))->toBe("\u{FEFF}Who,\"Email address\",Team\nAda,ada@example.com,Red\nAlan,alan@example.com,Red\nGrace,grace@example.com,Blue\n");

    $xlsx = new XlsxReader;
    $xlsx->open(Storage::disk('local')->path($export->getFileDirectory().'/'.$export->file_name.'.xlsx'));
    $rows = [];

    foreach ($xlsx->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $xlsx->close();

    expect($rows)->toBe([['Who', 'Email address', 'Team'], ['Ada', 'ada@example.com', 'Red'], ['Alan', 'alan@example.com', 'Red'], ['Grace', 'grace@example.com', 'Blue']]);

    $flashed = Notification::flashed();

    expect($flashed)->toHaveCount(1)
        ->and($flashed[0]['title'])->toBe('Export completed')
        ->and($flashed[0]['body'])->toBe('3 members exported.')
        ->and($flashed[0]['duration'] ?? null)->toBe(Notification::PERSISTENT)
        ->and(array_column(array_column($flashed[0]['actions'], 'props'), 'label'))->toBe(['Download .csv', 'Download .xlsx']);
});

it('ignores a column the exporter hides, however the reader ticks it', function (): void {
    $this->actingAs($this->reader)
        ->post('/xpt/export/export?search=gr', ['columnMap' => xptColumnMap(['secret' => ['isEnabled' => true, 'label' => 'Leaked']])])
        ->assertRedirect();

    expect(xptCsv(Export::query()->sole()))->toBe("\u{FEFF}Name,\"Email address\",Team\nGrace,grace@example.com,Blue\n");
});

it('narrows to the reader\'s search, and follows the reader\'s sort', function (): void {
    $this->actingAs($this->reader)->post('/xpt/export/export?search=gr', ['columnMap' => xptColumnMap()])->assertRedirect();
    $this->actingAs($this->reader)->post('/xpt/export/export?sort=-name', ['columnMap' => xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]])])->assertRedirect();

    [$searched, $sorted] = Export::query()->orderBy('id')->get()->all();

    expect(xptCsv($searched))->toBe("\u{FEFF}Name,\"Email address\",Team\nGrace,grace@example.com,Blue\n")
        ->and(xptCsv($sorted))->toBe("\u{FEFF}Name\nGrace\nAlan\nAda\n");
});

it('formats, aggregates, reads a state closure and neutralizes a formula', function (): void {
    $this->actingAs($this->reader)->post('/xpt/export/export?sort=name', ['columnMap' => xptColumnMap([
        'email' => ['isEnabled' => false],
        'team' => ['name' => ['isEnabled' => false]],
        'mentees_count' => ['isEnabled' => true, 'label' => 'Mentees'],
        'bio' => ['isEnabled' => true, 'label' => 'Bio'],
        'initials' => ['isEnabled' => true, 'label' => 'Initials'],
    ])])->assertRedirect();

    expect(xptCsv(Export::query()->sole()))->toBe("\u{FEFF}Name,Mentees,Bio,Initials\nAda,2,'=HYPE...,<AD>\nAlan,0,,<AL>\nGrace,0,,<GR>\n");
});

it('exports only the selection for an export bulk action', function (): void {
    $grace = XptMember::query()->where('name', 'Grace')->value('id');

    $this->actingAs($this->reader)->post('/xpt/export/export-selected', ['records' => [(string) $grace], 'columnMap' => xptColumnMap()])->assertRedirect();

    expect(xptCsv(Export::query()->sole()))->toBe("\u{FEFF}Name,\"Email address\",Team\nGrace,grace@example.com,Blue\n");
});

it('refuses no columns, a ticked column with no label, and more rows than maxRows, creating no export', function (): void {
    $none = xptColumnMap(['name' => ['isEnabled' => false], 'email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]]);

    $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => $none])->assertRedirect();

    expect(Notification::flashed()[0]['title'])->toBe('No columns selected');

    $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap(['name' => ['label' => '']])])
        ->assertSessionHasErrors(['columnMap.name.label']);

    Route::post('/xpt/capped', fn (Request $request) => (clone xptTable())->headerActions([ExportAction::make()->exporter(XptMemberExporter::class)->action('/xpt/capped')->maxRows(2)])->export('export', $request));

    $this->actingAs($this->reader)->post('/xpt/capped', ['columnMap' => xptColumnMap()])->assertRedirect();

    expect(collect(Notification::flashed())->firstWhere('title', 'Export is too large')['body'] ?? null)->toBe('You may not export more than 2 rows at once.')
        ->and(Export::query()->count())->toBe(0);
});

it('downloads for its own reader only, through the signed link, in either format', function (): void {
    $this->actingAs($this->reader)->post('/xpt/export/export?sort=name', ['columnMap' => xptColumnMap()]);
    $export = Export::query()->sole();
    $csv = URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'web', 'export' => $export->id, 'format' => 'csv'], absolute: false);
    $xlsx = URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'web', 'export' => $export->id, 'format' => 'xlsx'], absolute: false);

    $response = $this->actingAs($this->reader)->get($csv)->assertOk();

    expect($response->streamedContent())->toBe(xptCsv($export))
        ->and($response->headers->get('Content-Disposition'))->toContain($export->file_name.'.csv');

    $this->actingAs($this->reader)->get($xlsx)->assertOk()->assertDownload($export->file_name.'.xlsx');
    $this->actingAs($this->other)->get($csv)->assertForbidden();
    $this->actingAs($this->reader)->get(URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'web', 'export' => $export->id, 'format' => 'pdf'], absolute: false))->assertNotFound();

    auth()->logout();

    $this->get($csv)->assertUnauthorized();
});

it('answers an unknown format with a 404 when the format arrives as an array, not a server error', function (): void {
    $this->actingAs($this->reader)->post('/xpt/export/export?sort=name', ['columnMap' => xptColumnMap()]);
    $export = Export::query()->sole();

    $this->actingAs($this->reader)->get(URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'web', 'export' => $export->id, 'format' => ['csv']], absolute: false))->assertNotFound();

    // The positive control: the same export with the format as a string downloads.
    $this->actingAs($this->reader)->get(URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'web', 'export' => $export->id, 'format' => 'csv'], absolute: false))->assertOk();
});

it('notifies a queued export\'s reader through the database, its download links stored as actions and as data', function (): void {
    $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap()]);
    $export = Export::query()->sole();

    (new ExportCompletion($export, ['name' => 'Name'], [ExportFormat::Csv], [], 'web'))->onConnection('database')->handle();

    $row = DB::table('notifications')->sole();
    $data = json_decode((string) $row->data, true);

    expect($row->notifiable_id)->toBe($this->reader->id)
        ->and($data['title'])->toBe('Export completed')
        // v5's getDownloadNotificationAction(): a stored url action opening a new tab and marking the notification read.
        ->and($data['actions'])->toBe([['type' => 'action', 'props' => ['label' => 'Download .csv', 'url' => $data['downloads'][0]['url'], 'urlInNewTab' => true, 'markAsRead' => true, 'variant' => 'link']]])
        ->and($data['downloads'][0]['label'])->toBe('Download .csv')
        ->and($data['downloads'][0]['url'])->toContain('signature=');

    $this->actingAs($this->reader)->get($data['downloads'][0]['url'])->assertOk();
});

it('refuses an export on a records() table, and a submit from no reader', function (): void {
    $records = Table::make('rows')->records([['_key' => 'a', 'name' => 'A']])->columns([TextColumn::make('name')])
        ->headerActions([ExportAction::make()->exporter(XptMemberExporter::class)->action('/x')]);

    expect(fn () => $records->toNode())->toThrow(LogicException::class, 'records()');

    $this->withoutExceptionHandling();

    expect(fn () => $this->post('/xpt/export/export', ['columnMap' => xptColumnMap()]))->toThrow(LogicException::class, 'no authenticated user');
});

it('gives a resource table\'s export action its route at once, so the modal answers on its own', function (): void {
    $alone = ExportAction::make()->exporter(XptMemberExporter::class);

    Table::make('members')->query(XptMember::query())->columns([TextColumn::make('name')])
        ->headerActions([$alone])
        ->exportUrlUsing(static fn (string $key): string => "/members/export/{$key}");

    expect($alone->reactive('/members/_oriel/reactive')->toNode()['props']['action'])->toBe('/members/export/export');
});

it('answers a live field\'s Precognition validation without writing an export', function (): void {
    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'columnMap.name.label'];

    $this->actingAs($this->reader)->withHeaders($headers)->post('/xpt/export/export', ['columnMap' => xptColumnMap()])
        ->assertNoContent()
        ->assertHeader('Precognition', 'true')
        ->assertHeader('Precognition-Success', 'true');

    $this->actingAs($this->reader)->withHeaders($headers)->postJson('/xpt/export/export', ['columnMap' => xptColumnMap(['name' => ['label' => '']])])
        ->assertStatus(422)
        ->assertHeader('Precognition', 'true')
        ->assertJsonValidationErrors(['columnMap.name.label']);

    expect(Export::query()->count())->toBe(0);

    // The positive control: the same body without the header does export.
    $this->flushHeaders()->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap()])->assertRedirect();

    expect(Export::query()->count())->toBe(1);
});

it('draws the modal without the round trip where no page wires it, validating the submit the same way', function (): void {
    $action = ExportAction::make()->exporter(XptMemberExporter::class)->action('/x');
    $node = $action->toNode();
    $label = nodeWithKey($node, 'columnMap.name.label') ?? collect($node['children'][0]['children'] ?? [])->flatMap(fn (array $flex): array => $flex['children'])->firstWhere('props.name', 'columnMap.name.label');

    expect(json_encode($node))->not->toContain('"live"')
        ->and($label['props'])->not->toHaveKeys(['disabled', 'required']);

    // The submit validates the same way: an emptied label on a ticked column is refused.
    $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap(['name' => ['label' => '']])])
        ->assertSessionHasErrors(['columnMap.name.label']);
});

it('honours the link\'s auth guard only when the link is signed', function (): void {
    config()->set('auth.guards.staff', ['driver' => 'session', 'provider' => 'staff']);
    config()->set('auth.providers.staff', ['driver' => 'eloquent', 'model' => XptUser::class]);

    $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap()]);
    $export = Export::query()->sole();
    auth()->logout();

    // Signed in on another guard only, as the export's reader id (actingAs() would also make that
    // guard the default, which a real request never does): an unsigned link naming that guard is
    // not honoured, and the default guard has no one.
    auth()->shouldUse('web');
    auth()->guard('staff')->setUser($this->reader);

    $this->get(route(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'staff', 'export' => $export->id, 'format' => 'csv'], absolute: false))
        ->assertUnauthorized();

    // The positive control: signed, the same guard is honoured.
    $this->get(URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'staff', 'export' => $export->id, 'format' => 'csv'], absolute: false))
        ->assertOk();
});

it('exports a selection in the reader\'s sort, as v5 sorts a bulk export', function (): void {
    $keys = array_map(strval(...), XptMember::query()->pluck('id')->all());

    $this->actingAs($this->reader)->post('/xpt/export/export-selected?sort=-name', ['records' => $keys, 'columnMap' => xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]])])->assertRedirect();

    expect(xptCsv(Export::query()->sole()))->toBe("\u{FEFF}Name\nGrace\nAlan\nAda\n");
});

it('exports a selection by the table\'s own row key, which a relation manager\'s pivot rows use', function (): void {
    Route::post('/xpt/keyed/{action}', fn (Request $request, string $action) => xptTable()->recordKey('email', 'email')->export($action, $request));

    $this->actingAs($this->reader)->post('/xpt/keyed/export-selected', ['records' => ['grace@example.com'], 'columnMap' => xptColumnMap()])->assertRedirect();

    expect(xptCsv(Export::query()->sole()))->toBe("\u{FEFF}Name,\"Email address\",Team\nGrace,grace@example.com,Blue\n");
});

it('exports inside the table\'s query scope, for the reader\'s view and for a selection', function (): void {
    Route::post('/xpt/scoped/{action}', fn (Request $request, string $action) => xptTable()->modifyQueryUsing(fn (Builder $query) => $query->where('name', '!=', 'Grace'))->export($action, $request));
    $keys = array_map(strval(...), XptMember::query()->pluck('id')->all());
    $onlyName = xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]]);

    $this->actingAs($this->reader)->post('/xpt/scoped/export?sort=name', ['columnMap' => $onlyName])->assertRedirect();
    $this->actingAs($this->reader)->post('/xpt/scoped/export-selected?sort=name', ['records' => $keys, 'columnMap' => $onlyName])->assertRedirect();

    $csvs = Export::query()->orderBy('id')->get()->map(fn (Export $export): string => xptCsv($export))->all();

    // Grace sits outside the scope: the reader's view and a selection that names her both leave her
    // out.
    expect($csvs)->toBe(["\u{FEFF}Name\nAda\nAlan\n", "\u{FEFF}Name\nAda\nAlan\n"]);
});

it('exports inside the reader\'s list tab, for the reader\'s view and for a selection (ADR-0157)', function (): void {
    Route::post('/xpt/tabbed/{action}', fn (Request $request, string $action) => xptTable()->tabs([
        null => Tab::make('All'),
        'red' => Tab::make('Red')->query(fn (Builder $query) => $query->where('team_id', 1)),
    ])->export($action, $request));
    $keys = array_map(strval(...), XptMember::query()->pluck('id')->all());
    $onlyName = xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]]);

    $this->actingAs($this->reader)->post('/xpt/tabbed/export?sort=name&tab=red', ['columnMap' => $onlyName])->assertRedirect();
    $this->actingAs($this->reader)->post('/xpt/tabbed/export-selected?sort=name&tab=red', ['records' => $keys, 'columnMap' => $onlyName])->assertRedirect();
    $this->actingAs($this->reader)->post('/xpt/tabbed/export?sort=name', ['columnMap' => $onlyName])->assertRedirect();

    $csvs = Export::query()->orderBy('id')->get()->map(fn (Export $export): string => xptCsv($export))->all();

    // Grace is on the blue team: the red tab leaves her out of the view and of a selection naming
    // her; the default "All" tab keeps her.
    expect($csvs)->toBe(["\u{FEFF}Name\nAda\nAlan\n", "\u{FEFF}Name\nAda\nAlan\n", "\u{FEFF}Name\nAda\nAlan\nGrace\n"]);
});

it('keeps an orWhere in the exporter\'s modifyQuery() inside the table\'s scope, for the reader\'s view and for a selection', function (): void {
    Route::post('/xpt/orscope/{action}', fn (Request $request, string $action) => xptTable(XptOrScopedExporter::class)->modifyQueryUsing(fn (Builder $query) => $query->where('name', '!=', 'Grace'))->export($action, $request));
    $keys = array_map(strval(...), XptMember::query()->pluck('id')->all());
    $onlyName = xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]]);

    $this->actingAs($this->reader)->post('/xpt/orscope/export', ['columnMap' => $onlyName])->assertRedirect();
    $this->actingAs($this->reader)->post('/xpt/orscope/export-selected', ['records' => $keys, 'columnMap' => $onlyName])->assertRedirect();

    $csvs = Export::query()->orderBy('id')->get()->map(fn (Export $export): string => xptCsv($export))->all();

    expect($csvs)->toBe(["\u{FEFF}Name\n", "\u{FEFF}Name\n"]);
});

it('keeps an orWhere in the action\'s modifyQueryUsing() inside the table\'s scope, for the reader\'s view and for a selection', function (): void {
    $orScope = fn (Builder $query): Builder => $query->where('email', 'like', '%nomatch')->orWhere('name', 'Grace');
    Route::post('/xpt/oraction/{action}', fn (Request $request, string $action) => xptTable(XptMemberExporter::class, $orScope)->modifyQueryUsing(fn (Builder $query) => $query->where('name', '!=', 'Grace'))->export($action, $request));
    $keys = array_map(strval(...), XptMember::query()->pluck('id')->all());
    $onlyName = xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]]);

    $this->actingAs($this->reader)->post('/xpt/oraction/export', ['columnMap' => $onlyName])->assertRedirect();
    $this->actingAs($this->reader)->post('/xpt/oraction/export-selected', ['records' => $keys, 'columnMap' => $onlyName])->assertRedirect();

    $csvs = Export::query()->orderBy('id')->get()->map(fn (Export $export): string => xptCsv($export))->all();

    expect($csvs)->toBe(["\u{FEFF}Name\n", "\u{FEFF}Name\n"]);
});

it('neutralizes a reader typed header that opens like a formula, and leaves a plain label and a signed number alone', function (): void {
    $this->actingAs($this->reader)
        ->post('/xpt/export/export?sort=name', ['columnMap' => xptColumnMap([
            'name' => ['label' => '=HYPERLINK("http://x")'],
            'email' => ['label' => '@cmd'],
            'team' => ['name' => ['label' => '-5']],
        ])])
        ->assertRedirect();

    $header = strtok(xptCsv(Export::query()->sole()), "\n");

    expect($header)->toBe("\u{FEFF}\"'=HYPERLINK(\"\"http://x\"\")\",'@cmd,-5");
});

it('prunes an export past the configured retention with its files, and keeps every export when none is configured', function (): void {
    $old = Export::create(['file_disk' => 'local', 'exporter' => XptMemberExporter::class, 'user_id' => $this->reader->id, 'total_rows' => 1, 'created_at' => now()->subDays(40), 'updated_at' => now()->subDays(40)]);
    $recent = Export::create(['file_disk' => 'local', 'exporter' => XptMemberExporter::class, 'user_id' => $this->reader->id, 'total_rows' => 1]);

    foreach ([$old, $recent] as $export) {
        $export->getFileDisk()->put($export->getFileDirectory().'/headers.csv', 'Name');
    }

    $this->artisan('model:prune', ['--model' => [Export::class]])->assertSuccessful();

    expect(Export::query()->count())->toBe(2)
        ->and($old->getFileDisk()->exists($old->getFileDirectory()))->toBeTrue();

    config()->set('oriel.exports.retention_days', '30');
    $this->artisan('model:prune', ['--model' => [Export::class]])->assertSuccessful();

    expect(Export::query()->pluck('id')->all())->toBe([$recent->id])
        ->and($old->getFileDisk()->exists($old->getFileDirectory()))->toBeFalse()
        ->and($recent->getFileDisk()->exists($recent->getFileDirectory()))->toBeTrue();
});

it('exports the rows a grouped hook and the table scope both allow, not none and not the union', function (): void {
    $orScope = fn (Builder $query): Builder => $query->where('name', 'Ada')->orWhere('name', 'Alan');
    Route::post('/xpt/orpositive/{action}', fn (Request $request, string $action) => xptTable(XptMemberExporter::class, $orScope)->modifyQueryUsing(fn (Builder $query) => $query->where('name', '!=', 'Alan'))->export($action, $request));

    $this->actingAs($this->reader)->post('/xpt/orpositive/export?sort=name', ['columnMap' => xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]])])->assertRedirect();

    expect(xptCsv(Export::query()->sole()))->toBe("\u{FEFF}Name\nAda\n");
});

it('exports a selection once each when the table query itself holds an orWhere', function (): void {
    Route::post('/xpt/orbase/{action}', fn (Request $request, string $action) => xptTable()->query(XptMember::query()->where('name', 'Ada')->orWhere('name', 'Grace'))->export($action, $request));
    $grace = (string) XptMember::query()->where('name', 'Grace')->value('id');

    $this->actingAs($this->reader)->post('/xpt/orbase/export-selected', ['records' => [$grace], 'columnMap' => xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]])])->assertRedirect();

    expect(xptCsv(Export::query()->sole()))->toBe("\u{FEFF}Name\nGrace\n");
});

it('refuses a hook that returns another builder, which would slip out from under the table\'s scope', function (): void {
    $other = fn (Builder $query): Builder => XptMember::query()->where('name', 'Ada');
    Route::post('/xpt/otherbuilder/{action}', fn (Request $request, string $action) => xptTable(XptMemberExporter::class, $other)->export($action, $request));

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->reader)->post('/xpt/otherbuilder/export', ['columnMap' => xptColumnMap()]))->toThrow(InvalidArgumentException::class, 'must return the builder it was given');
});

it('exports in the reader\'s sort alone, never led by the table\'s grouping, as v5 does', function (): void {
    Route::post('/xpt/grouped/{action}', fn (Request $request, string $action) => xptTable()->groups([Group::make('team_id')])->defaultGroup('team_id')->export($action, $request));

    // Grouped by team, the table draws Alan, Ada, then Grace.
    $this->actingAs($this->reader)->post('/xpt/grouped/export?sort=-name', ['columnMap' => xptColumnMap(['email' => ['isEnabled' => false], 'team' => ['name' => ['isEnabled' => false]]])])->assertRedirect();

    expect(xptCsv(Export::query()->sole()))->toBe("\u{FEFF}Name\nGrace\nAlan\nAda\n");
});

class XptStaff extends AuthUser
{
    protected $table = 'xpt_staff';

    protected $guarded = [];

    public $timestamps = false;
}

it('belongs to its reader through a MorphTo when the application asks, and still refuses another model holding the same id', function (): void {
    Export::polymorphicUserRelationship();
    Schema::table('exports', function (Blueprint $table): void {
        $table->string('user_type')->nullable();
    });
    Schema::create('xpt_staff', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    config()->set('auth.guards.staff', ['driver' => 'session', 'provider' => 'staff']);
    config()->set('auth.providers.staff', ['driver' => 'eloquent', 'model' => XptStaff::class]);

    try {
        $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap()]);
        $export = Export::query()->sole();
        $staff = XptStaff::create(['id' => $this->reader->id, 'name' => 'Staff']);

        expect($export->user_type)->toBe(XptUser::class);

        $this->actingAs($this->reader)->get(URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'web', 'export' => $export->id, 'format' => 'csv'], absolute: false))->assertOk();

        auth()->logout();
        auth()->guard('staff')->setUser($staff);

        $this->get(URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'staff', 'export' => $export->id, 'format' => 'csv'], absolute: false))->assertForbidden();
    } finally {
        Export::polymorphicUserRelationship(false);
    }
});

it('refuses a download to another guard\'s user holding the owner\'s id, as v5 compares the model and not the key', function (): void {
    Schema::create('xpt_staff', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    config()->set('auth.guards.staff', ['driver' => 'session', 'provider' => 'staff']);
    config()->set('auth.providers.staff', ['driver' => 'eloquent', 'model' => XptStaff::class]);

    $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap()]);
    $export = Export::query()->sole();
    $staff = XptStaff::create(['id' => $this->reader->id, 'name' => 'Staff']);

    auth()->logout();
    auth()->guard('staff')->setUser($staff);

    $this->get(URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'staff', 'export' => $export->id, 'format' => 'csv'], absolute: false))->assertForbidden();

    // The positive control: the owner, on its own guard, downloads.
    $this->actingAs($this->reader)->get(URL::signedRoute(OrielExports::DOWNLOAD_ROUTE, ['authGuard' => 'web', 'export' => $export->id, 'format' => 'csv'], absolute: false))->assertOk();
});

it('answers no export for an export action that is hidden, disabled or refused by authorize(), the refusal with 403', function (): void {
    $this->actingAs($this->reader)->post('/xpt/export/hidden-export', ['columnMap' => xptColumnMap()])->assertNotFound();
    $this->actingAs($this->reader)->post('/xpt/export/disabled-export', ['columnMap' => xptColumnMap()])->assertNotFound();
    // D10: authorize() refuses with 403, hidden or drawn under authorizationNotification() alike.
    $this->actingAs($this->reader)->post('/xpt/export/refused-export', ['columnMap' => xptColumnMap()])->assertForbidden();
    $this->actingAs($this->reader)->post('/xpt/export/told-export', ['columnMap' => xptColumnMap()])->assertForbidden();

    // The positive control: the visible export beside it runs.
    $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap()])->assertRedirect();

    expect(Export::query()->count())->toBe(1);
});

it('refuses an export made under a guard whose user is not the export\'s user model, unless the relationship is polymorphic', function (): void {
    Schema::create('xpt_staff', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    config()->set('auth.guards.staff', ['driver' => 'session', 'provider' => 'staff']);
    config()->set('auth.providers.staff', ['driver' => 'eloquent', 'model' => XptStaff::class]);
    $staff = XptStaff::create(['id' => $this->reader->id, 'name' => 'Staff']);

    $this->actingAs($staff, 'staff');
    $this->withoutExceptionHandling();

    expect(fn () => $this->post('/xpt/export/staff-export', ['columnMap' => xptColumnMap()]))->toThrow(LogicException::class, 'polymorphicUserRelationship()');
    expect(Export::query()->count())->toBe(0);
});

// v5's Exporter::test(): one record formatted as the file writes it, through the real columns.
describe('Exporter::test()', function (): void {
    it('formats a record through the columns a reader gets by default', function (): void {
        $ada = XptMember::query()->where('name', 'Ada')->sole();

        // The hidden column and the three off by default stay out.
        expect(XptMemberExporter::test()->export($ada))->toBe(['Ada', 'ada@example.com', 'Red']);
    });

    // The record is formatted as given, so an aggregate column needs its aggregate loaded, which
    // the export's own query does for the file.
    it('formats only the columns a map names, in its order', function (): void {
        $ada = XptMember::query()->withCount('mentees')->where('name', 'Ada')->sole();

        expect(XptMemberExporter::test(['initials' => 'Initials', 'bio' => 'Bio', 'mentees_count' => 'Mentees'])->export($ada))
            ->toBe(['<AD>', "'=HYPE...", 2]);
    });

    it('builds the exporter from the Export it is given', function (): void {
        $export = new Export(['file_disk' => 'local']);

        XptMemberExporter::test(['name' => 'Name'], ['source' => 'unit'], $export);

        expect($export->exporter)->toBe(XptMemberExporter::class)
            ->and($export->getColumnMap())->toBe(['name' => 'Name'])
            ->and($export->getOptions())->toBe(['source' => 'unit']);
    });
});

// v5's ExportFake swaps an injectable dispatcher; Oriel's action dispatches through Laravel's Bus.
it('dispatches through the Bus, which Bus::fake() asserts with no file written', function (): void {
    Bus::fake();

    $this->actingAs($this->reader)->post('/xpt/export/export', ['columnMap' => xptColumnMap()])->assertRedirect();

    Bus::assertChained([
        Bus::chainedBatch(fn (PendingBatch $batch): bool => $batch->jobs->count() === 1 && $batch->jobs->first() instanceof PrepareCsvExport),
        ExportCompletion::class,
        CreateXlsxFile::class,
    ]);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('puts the xlsx style on every cell of a styled row and none on a plain one', function (): void {
    $exporter = new XptMemberExporter(new Export, [], []);
    $styled = $exporter->makeXlsxRow(['a', 'b'], (new Style)->withFontBold(true));
    $plain = $exporter->makeXlsxRow(['a', 'b']);

    expect(array_map(static fn ($cell): bool => $cell->style?->fontBold ?? false, $styled->cells))->toBe([true, true])
        ->and(array_map(static fn ($cell): bool => $cell->style?->fontBold ?? false, $plain->cells))->toBe([false, false]);
});

function xptXlsxRows(Export $export): array
{
    $xlsx = new XlsxReader;
    $xlsx->open(Storage::disk('local')->path($export->getFileDirectory().'/'.$export->file_name.'.xlsx'));
    $rows = [];

    foreach ($xlsx->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $xlsx->close();

    return $rows;
}

describe('csvDelimiter()', function (): void {
    beforeEach(function (): void {
        OrielExports::tableRoutes('/xpt/delim', fn () => xptTable()
            ->headerActions([
                ExportAction::make()->exporter(XptMemberExporter::class)->action('/xpt/delim/export')->csvDelimiter(';'),
                ExportAction::make()->key('over-tab')->exporter(XptTabExporter::class)->action('/xpt/delim/over-tab')->csvDelimiter(';'),
                ExportAction::make()->key('tab')->exporter(XptTabExporter::class)->action('/xpt/delim/tab'),
                ExportAction::make()->key('closure')->exporter(XptMemberExporter::class)->action('/xpt/delim/closure')->csvDelimiter(fn (): string => '|'),
                ExportAction::make()->key('bad-closure')->exporter(XptMemberExporter::class)->action('/xpt/delim/bad-closure')->csvDelimiter(fn (): string => '::'),
            ])
            ->toolbarActions([ExportBulkAction::make()->exporter(XptMemberExporter::class)->action('/xpt/delim/export-selected')->csvDelimiter('|')]));
    });

    it('writes the action\'s delimiter into the file and reads it back for the XLSX', function (): void {
        $this->actingAs($this->reader)->post('/xpt/delim/export?sort=name', ['columnMap' => xptColumnMap()])->assertRedirect();

        $export = Export::query()->sole();

        expect(xptCsv($export))->toBe("\u{FEFF}Name;\"Email address\";Team\nAda;ada@example.com;Red\nAlan;alan@example.com;Red\nGrace;grace@example.com;Blue\n")
            ->and(xptXlsxRows($export))->toBe([['Name', 'Email address', 'Team'], ['Ada', 'ada@example.com', 'Red'], ['Alan', 'alan@example.com', 'Red'], ['Grace', 'grace@example.com', 'Blue']]);
    });

    it('applies to an export bulk action, and to a closure', function (): void {
        $grace = (string) XptMember::query()->where('name', 'Grace')->value('id');

        $this->actingAs($this->reader)->post('/xpt/delim/export-selected', ['records' => [$grace], 'columnMap' => xptColumnMap()])->assertRedirect();
        $this->actingAs($this->reader)->post('/xpt/delim/closure?search=gr', ['columnMap' => xptColumnMap()])->assertRedirect();

        [$bulk, $closure] = Export::query()->orderBy('id')->get()->all();

        expect(xptCsv($bulk))->toBe("\u{FEFF}Name|\"Email address\"|Team\nGrace|grace@example.com|Blue\n")
            ->and(xptCsv($closure))->toBe("\u{FEFF}Name|\"Email address\"|Team\nGrace|grace@example.com|Blue\n")
            ->and(xptXlsxRows($bulk))->toBe([['Name', 'Email address', 'Team'], ['Grace', 'grace@example.com', 'Blue']]);
    });

    it('takes precedence over the exporter\'s own delimiter, which still applies when the action has none', function (): void {
        $this->actingAs($this->reader)->post('/xpt/delim/over-tab?search=gr', ['columnMap' => xptColumnMap()])->assertRedirect();
        $this->actingAs($this->reader)->post('/xpt/delim/tab?search=gr', ['columnMap' => xptColumnMap()])->assertRedirect();

        [$action, $exporter] = Export::query()->orderBy('id')->get()->all();

        expect(xptCsv($action))->toBe("\u{FEFF}Name;\"Email address\";Team\nGrace;grace@example.com;Blue\n")
            ->and(xptCsv($exporter))->toBe("\u{FEFF}Name\t\"Email address\"\tTeam\nGrace\tgrace@example.com\tBlue\n")
            ->and(xptXlsxRows($exporter))->toBe([['Name', 'Email address', 'Team'], ['Grace', 'grace@example.com', 'Blue']]);
    });

    it('refuses anything but a single character, naming the value', function (): void {
        expect(fn () => ExportAction::make()->csvDelimiter(';;'))
            ->toThrow(InvalidArgumentException::class, 'csvDelimiter() takes a single character such as ";", ";;" given.')
            ->and(fn () => ExportAction::make()->csvDelimiter(''))
            ->toThrow(InvalidArgumentException::class, 'csvDelimiter() takes a single character such as ";", "" given.')
            ->and(fn () => ExportBulkAction::make()->csvDelimiter(';;'))
            ->toThrow(InvalidArgumentException::class, 'csvDelimiter() takes a single character');

        expect(ExportAction::make()->csvDelimiter(';'))->toBeInstanceOf(ExportAction::class)
            ->and(ExportAction::make()->csvDelimiter(null))->toBeInstanceOf(ExportAction::class);
    });

    it('refuses a closure answer that is not a single character when the export starts, creating no export', function (): void {
        $this->withoutExceptionHandling();

        expect(fn () => $this->actingAs($this->reader)->post('/xpt/delim/bad-closure', ['columnMap' => xptColumnMap()]))
            ->toThrow(InvalidArgumentException::class, 'csvDelimiter() takes a single character such as ";", "::" given.')
            ->and(Export::query()->count())->toBe(0);

        $this->actingAs($this->reader)->post('/xpt/delim/closure', ['columnMap' => xptColumnMap()])->assertRedirect();

        expect(Export::query()->count())->toBe(1);
    });
});

it('wires an export action in the list page\'s header to the resource\'s route, exporting the table as the reader sees it (ADR-0160)', function (): void {
    XptHeaderMemberResource::routes('xpt-header-members');
    $this->actingAs($this->reader);

    $envelope = $this->get('/xpt-header-members', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $json = (string) json_encode($envelope, JSON_UNESCAPED_SLASHES);

    expect($json)->toContain('"action":"/xpt-header-members/export/export"')
        ->and(substr_count($json, '"key":"export"'))->toBe(1);

    $this->post('/xpt-header-members/export/export?search=Ada', ['columnMap' => xptColumnMap()])->assertRedirect();

    expect(Export::query()->sole()->total_rows)->toBe(1);
});
