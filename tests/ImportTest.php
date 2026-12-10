<?php

declare(strict_types=1);

use Illuminate\Bus\PendingBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as AuthUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Imports\Exceptions\RowImportFailedException;
use Oriel\Oriel\Imports\ImportColumn;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Jobs\ImportCompletion;
use Oriel\Oriel\Imports\Jobs\ImportCsv;
use Oriel\Oriel\Imports\Models\FailedImportRow;
use Oriel\Oriel\Imports\Models\Import;
use Oriel\Oriel\Imports\OrielImports;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Uploads\Upload;
use PHPUnit\Framework\AssertionFailedError;

// Mirrors v5's import. The testing queue is synchronous, so a submit runs the whole batch.

class ImpUser extends AuthUser
{
    use Notifiable;

    protected $table = 'imp_users';

    protected $guarded = [];

    public $timestamps = false;
}

class ImpTeam extends Model
{
    protected $table = 'imp_teams';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasMany<ImpMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(ImpMember::class, 'team_id');
    }
}

class ImpTag extends Model
{
    protected $table = 'imp_tags';

    protected $guarded = [];

    public $timestamps = false;
}

class ImpMember extends Model
{
    use SoftDeletes;

    protected $table = 'imp_members';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<ImpTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(ImpTeam::class, 'team_id');
    }

    /** @return BelongsToMany<ImpTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ImpTag::class, 'imp_member_tag', 'member_id', 'tag_id');
    }
}

class ImpMemberImporter extends Importer
{
    protected static ?string $model = ImpMember::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->requiredMapping()->rules(['required'])->example('Ada'),
            ImportColumn::make('email')->label('Email address')->requiredMapping()->rules(['required', 'email'])->example('ada@example.com'),
            ImportColumn::make('score')->numeric()->rules(['nullable', 'numeric'])->examples(['10', '1e2']),
            ImportColumn::make('active')->boolean(),
            ImportColumn::make('team')->relationship(resolveUsing: 'name'),
            ImportColumn::make('tags')->relationship()->multiple(','),
            ImportColumn::make('secret')->sensitive(),
        ];
    }

    public function resolveRecord(): ImpMember
    {
        return ImpMember::query()->firstOrNew(['email' => $this->data['email'] ?? null]);
    }

    public function fillRecord(): void
    {
        parent::fillRecord();

        $this->record?->offsetUnset('secret');
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return "{$import->successful_rows} members imported.";
    }
}

class ImpCyrillicHeaderImporter extends ImpMemberImporter
{
    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->guess(['Имя'])->requiredMapping()->rules(['required']),
            ...array_slice(ImpMemberImporter::getColumns(), 1),
        ];
    }
}

class ImpNeutralizingImporter extends ImpMemberImporter
{
    protected static bool $shouldPreventFormulaInjection = true;
}

trait ImpAudits
{
    protected function afterSaveImpAudits(): void
    {
        ImpHookImporter::$calls[] = 'afterSaveImpAudits';
    }
}

class ImpHookImporter extends Importer
{
    use ImpAudits;

    protected static ?string $model = ImpMember::class;

    /** @var list<string> */
    public static array $calls = [];

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->requiredMapping()->rules(['required']),
            ImportColumn::make('email')->requiredMappingForNewRecordsOnly()->rules(['required']),
            ImportColumn::make('score')->numeric()->ignoreBlankState(),
        ];
    }

    public function resolveRecord(): ?ImpMember
    {
        return match ($this->data['name'] ?? null) {
            'Skip' => null,
            'Grace' => ImpMember::query()->firstWhere('name', 'Grace'),
            default => new ImpMember,
        };
    }

    protected function beforeValidate(): void
    {
        self::$calls[] = 'beforeValidate:'.($this->options['source'] ?? '');
    }

    protected function beforeCreate(): void
    {
        self::$calls[] = 'beforeCreate';

        if (($this->data['name'] ?? null) === 'Refused') {
            throw new RowImportFailedException('Refused by the importer.');
        }
    }

    protected function afterUpdate(): void
    {
        self::$calls[] = 'afterUpdate';
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return 'done';
    }
}

enum ImpStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
}

enum ImpShade
{
    case Light;
}

class ImpCastMember extends ImpMember
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => ImpStatus::class, 'roles' => 'array'];
    }
}

class ImpStatusImporter extends Importer
{
    protected static ?string $model = ImpCastMember::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->requiredMapping()->rules(['required']),
            ImportColumn::make('email')->requiredMapping()->rules(['required', 'email']),
            ImportColumn::make('status')->enum(ImpStatus::class),
            ImportColumn::make('roles')->multiple(',')->enum(ImpStatus::class),
        ];
    }

    public function resolveRecord(): ImpCastMember
    {
        return ImpCastMember::query()->firstOrNew(['email' => $this->data['email'] ?? null]);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return "{$import->successful_rows} members imported.";
    }
}

enum ImpLevel: int
{
    case One = 1;
    case Two = 2;
}

class ImpCheckedImporter extends Importer
{
    protected static ?string $model = ImpMember::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')->rules(['required']),
            ImportColumn::make('email')->rules(fn (): string => 'required|email'),
            ImportColumn::make('joined')->rules(['nullable', 'date'])->fillRecordUsing(fn (): null => null),
            ImportColumn::make('upload')->rules(['nullable', 'file'])->fillRecordUsing(fn (): null => null),
            ImportColumn::make('level')->enum(ImpLevel::class),
            ImportColumn::make('status')->multiple(' ')->nestedRecursiveRules(['in:active,paused']),
        ];
    }

    public function resolveRecord(): ImpMember
    {
        return new ImpMember;
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return 'done';
    }
}

class ImpMemberResource extends Resource
{
    protected static ?string $model = ImpMember::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }

    public static function table(Table $table): Table
    {
        return $table->query(ImpMember::query())->columns([TextColumn::make('name')])->headerActions([ImportAction::make()->importer(ImpMemberImporter::class)]);
    }
}

class ImpHeaderListMembers extends ListRecords
{
    protected function getHeaderActions(): array
    {
        return [ImportAction::make()->importer(ImpMemberImporter::class)];
    }
}

/** v5 places import in the list page's getHeaderActions() (ADR-0160). */
class ImpHeaderMemberResource extends Resource
{
    protected static ?string $model = ImpMember::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function getPages(): array
    {
        return ['index' => ImpHeaderListMembers::class];
    }

    public static function table(Table $table): Table
    {
        return $table->query(ImpMember::query())->columns([TextColumn::make('name')]);
    }
}

class ImpTeamMemberImporter extends Importer
{
    protected static ?string $model = ImpMember::class;

    public static function getColumns(): array
    {
        return [ImportColumn::make('name')->requiredMapping(), ImportColumn::make('email')->requiredMapping()];
    }

    public function resolveRecord(): ImpMember
    {
        return new ImpMember(['team_id' => $this->options['team']]);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return 'done';
    }
}

class ImpTeamResource extends Resource
{
    protected static ?string $model = ImpTeam::class;

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table->query(ImpTeam::query())->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

final class ImpMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [];
    }
}

class ImpTeamMembersRelationManager extends RelationManager
{
    /** The resource declares no edit page, so its writes need the opt-in (D8). */
    protected static bool $writableOnAnyPage = true;

    protected static string $relationship = 'members';

    protected static ?string $storeRequest = ImpMemberRequest::class;

    protected static ?string $updateRequest = ImpMemberRequest::class;

    public function table(Table $table): Table
    {
        $team = request()->route('record');

        return $table->columns([TextColumn::make('name')])->headerActions([
            ImportAction::make()
                ->importer(ImpTeamMemberImporter::class)
                ->action(static::getUrl(ImpTeamResource::class, 'import', ImpTeam::query()->findOrFail($team)))
                ->options(['team' => $team]),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form;
    }
}

class ImpKeyedImporter extends Importer
{
    protected static ?string $model = ImpMember::class;

    public static function getColumns(): array
    {
        return [ImportColumn::make('id'), ImportColumn::make('name')->rules(['required'])];
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return 'done';
    }
}

class ImpScopedKeyedImporter extends ImpKeyedImporter
{
    public static function modifyQuery(Builder $query): Builder
    {
        return $query->where('email', 'like', '%@example.com');
    }
}

function impTable(): Table
{
    return Table::make('members')
        ->query(ImpMember::query())
        ->columns([TextColumn::make('name')])
        ->headerActions([
            ImportAction::make()->importer(ImpMemberImporter::class)->action('/imp/import/import')->chunkSize(2),
            ImportAction::make()->key('neutral')->importer(ImpNeutralizingImporter::class)->action('/imp/import/neutral'),
            ImportAction::make()->key('capped')->importer(ImpMemberImporter::class)->action('/imp/import/capped')->maxRows(1),
            ImportAction::make()->key('hooks')->importer(ImpHookImporter::class)->action('/imp/import/hooks')->options(['source' => 'csv']),
            ActionGroup::make([ImportAction::make()->key('keyed')->importer(ImpKeyedImporter::class)->action('/imp/import/keyed')]),
            ImportAction::make()->key('hid')->importer(ImpMemberImporter::class)->action('/imp/import/hid')->hidden(),
            ImportAction::make()->key('dis')->importer(ImpMemberImporter::class)->action('/imp/import/dis')->disabled(),
            ImportAction::make()->key('refused')->importer(ImpMemberImporter::class)->action('/imp/import/refused')->authorize(fn (): bool => false),
            ImportAction::make()->key('told')->importer(ImpMemberImporter::class)->action('/imp/import/told')->authorize(fn (): bool => false)->authorizationMessage('Not allowed')->authorizationNotification(),
            ActionGroup::make([ImportAction::make()->key('grouped')->importer(ImpMemberImporter::class)->action('/imp/import/grouped')])->hidden(),
            ImportAction::make()->key('adm')->importer(ImpMemberImporter::class)->action('/imp/import/adm')->authGuard('admin'),
        ]);
}

class ImpPage extends Page
{
    protected function content(): array
    {
        return [impTable()];
    }
}

function impUpload(mixed $test, string $csv, string $action = 'import', string $name = 'members.csv'): string
{
    return $test->post("/imp/import/{$action}/upload", ['file' => UploadedFile::fake()->createWithContent($name, $csv)])
        ->assertOk()
        ->json('value');
}

const IMP_CSV = "Name,Email address,Score,Active,Team,Tags,Secret\nAda,ada@example.com,1e2,yes,Red,\"1,2\",s1\nGrace,not-an-email,3,no,Red,,s2\nAlan,alan@example.com,\"$1,234.50\",1,Blue,2,s3\n";

beforeEach(function (): void {
    Storage::fake('local');
    config()->set('filesystems.default', 'local');
    config()->set('auth.providers.users.model', ImpUser::class);
    config()->set('queue.batching.database', 'testing');

    Schema::create('imp_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('password')->nullable();
    });
    Schema::create('imp_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('imp_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('imp_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->float('score')->nullable();
        $table->boolean('active')->nullable();
        $table->foreignId('team_id')->nullable();
        $table->string('status')->nullable();
        $table->string('roles')->nullable();
        $table->string('level')->nullable();
        $table->softDeletes();
    });
    Schema::create('imp_member_tag', function (Blueprint $table): void {
        $table->foreignId('member_id');
        $table->foreignId('tag_id');
    });
    Schema::create('imports', function (Blueprint $table): void {
        $table->id();
        $table->timestamp('completed_at')->nullable();
        $table->string('file_name');
        $table->string('file_path');
        $table->string('importer');
        $table->unsignedInteger('processed_rows')->default(0);
        $table->unsignedInteger('total_rows');
        $table->unsignedInteger('successful_rows')->default(0);
        $table->foreignId('user_id');
        $table->timestamps();
    });
    Schema::create('failed_import_rows', function (Blueprint $table): void {
        $table->id();
        $table->json('data');
        $table->foreignId('import_id');
        $table->text('validation_error')->nullable();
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

    ImpTeam::create(['name' => 'Red']);
    ImpTeam::create(['name' => 'Blue']);
    ImpTag::create(['id' => 1, 'name' => 'a']);
    ImpTag::create(['id' => 2, 'name' => 'b']);

    $this->uploader = ImpUser::create(['name' => 'Uploader']);
    $this->other = ImpUser::create(['name' => 'Other']);

    Page::route('imp', ImpPage::class);
    OrielImports::tableRoutes('/imp/import', fn () => impTable());
    OrielImports::routes();
});

it('draws v5\'s modal: the file with its upload route, the example link, and no mapper until a file names headers', function (): void {
    $envelope = $this->get('/imp', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $import = nodeWithKey($envelope, ImportAction::KEY);
    $file = collect($import['children'])->firstWhere('props.name', 'file');

    expect($import['props']['label'])->toBe('Import imp members')
        ->and($import['props']['modal']['heading'])->toBe('Import Imp Members')
        ->and($import['props']['modal']['submitLabel'])->toBe('Import')
        ->and($import['props']['modal']['width'])->toBe('xl')
        ->and($import['props']['reactive'])->toEndWith('/imp/'.Page::REACTIVE_SEGMENT)
        ->and($file['props']['uploadUrl'])->toBe('/imp/import/import/upload')
        ->and($file['props']['live'])->toBeTrue()
        ->and($file['props']['maxSize'])->toBe(12288)
        ->and(json_encode($import, JSON_UNESCAPED_SLASHES))->toContain('/imp/import/import/example')
        ->and(wireNames($import))->toBe(['file']);
});

it('draws a select per column over the uploaded file\'s headers, started on v5\'s guesses', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, "Full name,EMAIL-ADDRESS,team\nAda,ada@example.com,Red\n");

    $scope = $this->post('/imp/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => ['file' => $token], 'updated' => 'file', 'action' => 'import']], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    $names = wireNames($scope);
    $json = (string) json_encode($scope);

    expect($names)->toContain('file', 'columnMap.name', 'columnMap.email', 'columnMap.team', 'columnMap.secret')
        ->and($scope['props']['reactiveWrites'])->toEqualCanonicalizing(['columnMap.email', 'columnMap.team'])
        ->and($json)->toContain('"Full name"')
        ->and($json)->toContain('EMAIL-ADDRESS');
});

it('refuses a file the endpoint cannot accept: the wrong kind, over the cap, or with repeated headers', function (): void {
    $this->actingAs($this->uploader);
    config()->set('oriel.imports.max_file_size', 1);

    $this->postJson('/imp/import/import/upload', ['file' => UploadedFile::fake()->createWithContent('members.pdf', "a,b\n1,2\n")])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->postJson('/imp/import/import/upload', ['file' => UploadedFile::fake()->createWithContent('members.csv', str_repeat("a,b\n", 600))])->assertUnprocessable()->assertJsonValidationErrors('file');

    config()->set('oriel.imports.max_file_size', 12288);

    $this->postJson('/imp/import/import/upload', ['file' => UploadedFile::fake()->createWithContent('members.csv', "Name,Name,Email\nA,B,c@d.e\n")])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file.0', 'The file must not contain duplicate column headers: Name.');
    $this->postJson('/imp/import/import/upload', ['file' => UploadedFile::fake()->createWithContent('members.csv', "Name,Email\nA,c@d.e\n")])->assertOk();
});

it('imports each row as the uploader, casting, validating and relating it, and records the refused ones', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, IMP_CSV);

    $this->post('/imp/import/import', ['file' => $token, 'columnMap' => ['name' => 'Name', 'email' => 'Email address', 'score' => 'Score', 'active' => 'Active', 'team' => 'Team', 'tags' => 'Tags', 'secret' => 'Secret']])
        ->assertRedirect();

    $import = Import::query()->sole();
    $ada = ImpMember::query()->where('email', 'ada@example.com')->sole();
    $alan = ImpMember::query()->where('email', 'alan@example.com')->sole();
    $failed = FailedImportRow::query()->sole();

    expect($import->total_rows)->toBe(3)
        ->and($import->successful_rows)->toBe(2)
        ->and($import->processed_rows)->toBe(3)
        ->and($import->completed_at)->not->toBeNull()
        ->and($import->user_id)->toBe($this->uploader->id)
        ->and($import->file_name)->toBe('members.csv')
        // "1e2" is the number it spells, cast as a numeric form field's state is.
        ->and($ada->score)->toBe(100.0)
        ->and($ada->active)->toBe(1)
        ->and($ada->team_id)->toBe(ImpTeam::query()->where('name', 'Red')->value('id'))
        ->and($ada->tags()->pluck('imp_tags.id')->all())->toBe([1, 2])
        // v5's clean-up of a currency amount.
        ->and($alan->score)->toBe(1234.5)
        ->and($failed->validation_error)->toBe('The email address field must be a valid email address.')
        ->and($failed->data)->not->toHaveKey('Secret')
        ->and($failed->data['Name'])->toBe('Grace')
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    $toast = Notification::flashed()[0];

    expect($toast['title'])->toBe('Import completed')
        ->and($toast['status'])->toBe('warning')
        ->and($toast['persistent'] ?? $toast['duration'] ?? null)->not->toBeNull()
        ->and($toast['body'])->toBe('2 members imported.')
        ->and(json_encode($toast))->toContain('failed-rows');
});

it('leaves a non-numeric cell as written for the rules to refuse, where v5 wrote 0', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, "Name,Email address,Score\nAda,ada@example.com,abc\n");

    $this->post('/imp/import/import', ['file' => $token, 'columnMap' => ['name' => 'Name', 'email' => 'Email address', 'score' => 'Score']])->assertRedirect();

    expect(ImpMember::query()->count())->toBe(0)
        ->and(FailedImportRow::query()->sole()->validation_error)->toBe('The score field must be a number.');
});

it('refuses a mapping to a header the file does not have, and a required column left unmapped', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, "Name,Email address\nAda,ada@example.com\n");

    $this->post('/imp/import/import', ['file' => $token, 'columnMap' => ['name' => 'Name', 'email' => 'Password']])
        ->assertSessionHasErrors(['columnMap.email' => 'The selected email address is invalid.']);
    $this->post('/imp/import/import', ['file' => $token, 'columnMap' => ['name' => 'Name', 'email' => '']])
        ->assertSessionHasErrors('columnMap.email');

    expect(Import::query()->count())->toBe(0);
});

it('guesses every column when no mapper was drawn, and refuses a file missing a required one', function (): void {
    $this->actingAs($this->uploader);

    $this->post('/imp/import/import', ['file' => impUpload($this, "full_name,email address\nAda,ada@example.com\n")])
        ->assertSessionHasErrors(['file' => 'The file has no column for Name.']);

    $this->post('/imp/import/import', ['file' => impUpload($this, "NAME,email-address,Team\nAda,ada@example.com,Blue\n")])->assertRedirect();

    expect(ImpMember::query()->sole()->only(['name', 'email']))->toBe(['name' => 'Ada', 'email' => 'ada@example.com'])
        ->and(ImpMember::query()->sole()->team_id)->toBe(ImpTeam::query()->where('name', 'Blue')->value('id'));
});

it('refuses a token another upload field minted, a forged one, and an expired one', function (): void {
    $this->actingAs($this->uploader);
    Storage::disk('local')->put('elsewhere/members.csv', "Name,Email address\nAda,ada@example.com\n");
    $foreign = Upload::receive(UploadedFile::fake()->createWithContent('members.csv', "Name,Email address\nAda,ada@example.com\n"), 'file')->value;

    $this->post('/imp/import/import', ['file' => $foreign])->assertSessionHasErrors('file');
    $this->post('/imp/import/import', ['file' => 'forged'])->assertSessionHasErrors('file');

    $token = impUpload($this, "Name,Email address\nAda,ada@example.com\n");
    $this->travel(2)->hours();

    $this->post('/imp/import/import', ['file' => $token])->assertSessionHasErrors('file');

    expect(Import::query()->count())->toBe(0);
});

it('answers a precognitive request by validating alone, importing nothing', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, "Name,Email address\nAda,ada@example.com\n");

    $this->post('/imp/import/import', ['file' => $token], ['Precognition' => 'true', 'Precognition-Validate-Only' => 'file'])
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');

    expect(Import::query()->count())->toBe(0)
        ->and(ImpMember::query()->count())->toBe(0);
});

it('refuses more rows than maxRows allows, as v5 does', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, "Name,Email address\nAda,ada@example.com\nAlan,alan@example.com\n", 'capped');

    $this->post('/imp/import/capped', ['file' => $token])->assertRedirect();

    expect(Import::query()->count())->toBe(0)
        ->and(Notification::flashed()[0]['title'])->toBe('Uploaded CSV file is too large');
});

it('deletes the parked upload of an import that maxRows refused, since no retry can use it', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, "Name,Email address\nAda,ada@example.com\nAlan,alan@example.com\n", 'capped');

    expect(Storage::disk('local')->allFiles())->toHaveCount(1);

    $this->post('/imp/import/capped', ['file' => $token])->assertRedirect();

    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuses an upload token minted by a sibling action on the same importer, and takes it on the action that minted it', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, "Name,Email address\nAda,ada@example.com\n", 'capped');

    $this->post('/imp/import/import', ['file' => $token])->assertSessionHasErrors('file');

    expect(Import::query()->count())->toBe(0);

    $this->post('/imp/import/capped', ['file' => $token])->assertRedirect();

    expect(Import::query()->count())->toBe(1);
});

it('refuses a token minted by an action of another table that shares its importer and key', function (): void {
    $this->actingAs($this->uploader);
    $lax = ImportAction::make()->importer(ImpMemberImporter::class)->action('/imp/lax');
    $strict = ImportAction::make()->importer(ImpMemberImporter::class)->action('/imp/strict');
    $file = UploadedFile::fake()->createWithContent('members.csv', "Name,Email address\nAda,ada@example.com\n");
    $token = $lax->receiveUpload(Request::create('/imp/lax/upload', 'POST', files: ['file' => $file]))->getData(true)['value'];

    expect(fn () => $strict->startImport(Request::create('/imp/strict', 'POST', ['file' => $token])))->toThrow(ValidationException::class)
        ->and(Import::query()->count())->toBe(0);
});

it('refuses a token minted by an action of the same url and importer under another key', function (): void {
    $this->actingAs($this->uploader);
    $mint = ImportAction::make()->importer(ImpMemberImporter::class)->key('first')->action('/imp/shared');
    $take = ImportAction::make()->importer(ImpMemberImporter::class)->key('second')->action('/imp/shared');
    $file = UploadedFile::fake()->createWithContent('members.csv', "Name,Email address\nAda,ada@example.com\n");
    $token = $mint->receiveUpload(Request::create('/imp/shared/upload', 'POST', files: ['file' => $file]))->getData(true)['value'];

    expect(fn () => $take->startImport(Request::create('/imp/shared', 'POST', ['file' => $token])))->toThrow(ValidationException::class)
        ->and(Import::query()->count())->toBe(0);
});

it('reads a file in another encoding, delimited by semicolons, as v5 does', function (): void {
    $this->actingAs($this->uploader);
    $token = impUpload($this, mb_convert_encoding("Name;Email address\nCafé;cafe@example.com\n", 'Windows-1252', 'UTF-8'));

    $this->post('/imp/import/import', ['file' => $token])->assertRedirect();

    expect(ImpMember::query()->sole()->name)->toBe('Café');
});

it('reads each supported encoding back to the text it was written from', function (array $names, string $encoding): void {
    $this->actingAs($this->uploader);
    $rows = implode('', array_map(static fn (string $name, int $i): string => "{$name},u{$i}@example.com\n", $names, array_keys($names)));
    $token = impUpload($this, mb_convert_encoding("Name,Email address\n{$rows}", $encoding, 'UTF-8'));

    $this->post('/imp/import/import', ['file' => $token])->assertRedirect();

    expect(ImpMember::query()->orderBy('id')->pluck('name')->all())->toBe($names);
})->with([
    'utf-8' => [['Café', '山田', 'Müller', 'Zürich', 'Größe'], 'UTF-8'],
    'windows-1252 smart quotes' => [['“Müller”', '‘café’', 'résumé – €5', 'señor…', 'São Paulo', 'Zürich'], 'Windows-1252'],
    'windows-1252 quote then accent' => [['“Élan”', '“Über”', 'Müller', 'Zürich'], 'Windows-1252'],
    'windows-1252 latin text' => [['Müller', 'Zürich', 'café', 'résumé', 'señor', 'São Paulo', 'Größe', 'Straße'], 'Windows-1252'],
    'iso-8859-1 latin text' => [['Müller', 'Zürich', 'café', 'résumé', 'señor', 'São Paulo', 'Größe', 'Straße'], 'ISO-8859-1'],
    'iso-8859-1 nordic' => [['Åkesson', 'Ærø', 'Östersund', 'Bjørn', 'Müller'], 'ISO-8859-1'],
    'shift jis' => [['山田太郎', '東京', 'ありがとう', 'カタカナ', '大阪'], 'SJIS-win'],
    'euc-kr' => [['김철수', '서울', '안녕하세요', '대한민국'], 'EUC-KR'],
]);

function impImportWith(mixed $test, ImportAction $action, string $csv): void
{
    $test->actingAs($test->uploader);

    $file = UploadedFile::fake()->createWithContent('members.csv', $csv);
    $token = $action->receiveUpload(Request::create('/imp/named/upload', 'POST', files: ['file' => $file]))->getData(true)['value'];

    $action->startImport(Request::create('/imp/named', 'POST', ['file' => $token]));
}

function impNamedAction(): ImportAction
{
    return ImportAction::make()->importer(ImpMemberImporter::class)->action('/imp/named');
}

it('reads the encoding the action names, one automatic detection cannot reach', function (array $names, string $encoding): void {
    $this->actingAs($this->uploader);
    $rows = implode('', array_map(static fn (string $name, int $i): string => "{$name},u{$i}@example.com\n", $names, array_keys($names)));

    impImportWith($this, impNamedAction()->csvEncoding($encoding), mb_convert_encoding("Name,Email address\n{$rows}", $encoding, 'UTF-8'));

    expect(ImpMember::query()->orderBy('id')->pluck('name')->all())->toBe($names);
})->with([
    'gb18030' => [['张伟', '王芳', '北京', '上海市', '你好世界'], 'GB18030'],
    'euc-jp' => [['山田太郎', '東京', 'ありがとう', 'カタカナ', '大阪'], 'EUC-JP'],
    'windows-1251' => [['Иванов', 'Петров', 'Москва', 'Привет'], 'Windows-1251'],
]);

it('reads the header in the named encoding too, so the mapper guesses from it', function (): void {
    $this->actingAs($this->uploader);
    $action = ImportAction::make()->importer(ImpCyrillicHeaderImporter::class)->action('/imp/named')->csvEncoding('Windows-1251');

    impImportWith($this, $action, mb_convert_encoding("Имя,Email address\nИванов,a@example.com\n", 'Windows-1251', 'UTF-8'));

    expect(ImpMember::query()->sole()->name)->toBe('Иванов');
});

it('takes the encoding from a closure, and falls back to detection for null from it or from the setter', function (): void {
    $this->actingAs($this->uploader);
    $gb = mb_convert_encoding("Name,Email address\n张伟,a@example.com\n", 'GB18030', 'UTF-8');
    $quotes = mb_convert_encoding("Name,Email address\n“Müller”,b@example.com\n", 'Windows-1252', 'UTF-8');

    impImportWith($this, impNamedAction()->csvEncoding(fn (): string => 'GB18030'), $gb);
    impImportWith($this, impNamedAction()->csvEncoding(fn (): ?string => null), $quotes);
    impImportWith($this, impNamedAction()->csvEncoding('Windows-1252')->csvEncoding(null), mb_convert_encoding("Name,Email address\n“Éa”,c@example.com\n", 'Windows-1252', 'UTF-8'));

    expect(ImpMember::query()->orderBy('id')->pluck('name')->all())->toBe(['张伟', '“Müller”', '“Éa”']);
});

it('refuses a name PHP does not list, and an alias, at the setter and when a closure resolves', function (): void {
    $this->actingAs($this->uploader);
    $csv = "Name,Email address\nAda,a@example.com\n";

    expect(fn () => ImportAction::make()->csvEncoding('CP1252'))->toThrow(InvalidArgumentException::class, 'csvEncoding() takes a name from mb_list_encodings() such as "Windows-1252", "CP1252" given.')
        ->and(fn () => ImportAction::make()->csvEncoding('nonsense'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => impImportWith($this, impNamedAction()->csvEncoding(fn (): string => 'CP1252'), $csv))->toThrow(InvalidArgumentException::class, '"CP1252" given')
        ->and(fn () => impImportWith($this, impNamedAction()->csvEncoding(fn (): int => 5), $csv))->toThrow(InvalidArgumentException::class, 'int given');
});

it('leaves a soft-deleted record untouched: resolution runs through the model\'s own scopes', function (): void {
    $this->actingAs($this->uploader);
    $trashed = ImpMember::create(['name' => 'Old Ada', 'email' => 'ada@example.com']);
    $trashed->delete();

    $this->post('/imp/import/import', ['file' => impUpload($this, "Name,Email address\nAda,ada@example.com\n")])->assertRedirect();

    expect(ImpMember::withTrashed()->find($trashed->id)->only(['name', 'deleted_at']))->toMatchArray(['name' => 'Old Ada'])
        ->and(ImpMember::withTrashed()->find($trashed->id)->trashed())->toBeTrue()
        ->and(ImpMember::query()->sole()->name)->toBe('Ada');
});

it('downloads the failed rows only for their uploader, compared as v5 compares the owner', function (): void {
    $this->actingAs($this->uploader);
    $this->post('/imp/import/import', ['file' => impUpload($this, "Name,Email address,Secret\nGrace,=HYPERLINK(1),s\n")])->assertRedirect();

    $import = Import::query()->sole();
    $url = URL::signedRoute(OrielImports::FAILED_ROWS_ROUTE, ['authGuard' => 'web', 'import' => $import->id], absolute: false);

    // A synchronous chunk job signs in as the uploader and forgets the guards after, as v5's does.
    $download = $this->actingAs($this->uploader)->get($url)->assertOk();

    expect($download->streamedContent())->toBe("\u{FEFF}Name,\"Email address\",error\nGrace,=HYPERLINK(1),\"The email address field must be a valid email address.\"\n");

    $this->actingAs($this->other)->get($url)->assertForbidden();

    auth()->logout();
    $this->get($url)->assertUnauthorized();
});

it('refuses another guard\'s user holding the uploader\'s id', function (): void {
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'admins']);
    config()->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => ImpAdmin::class]);
    Schema::create('imp_admins', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('password')->nullable();
    });
    $admin = ImpAdmin::create(['id' => $this->uploader->id, 'name' => 'Admin']);

    $this->actingAs($this->uploader);
    $this->post('/imp/import/import', ['file' => impUpload($this, "Name,Email address\nGrace,nope\n")])->assertRedirect();
    auth()->logout();

    $import = Import::query()->sole();
    $url = URL::signedRoute(OrielImports::FAILED_ROWS_ROUTE, ['authGuard' => 'admin', 'import' => $import->id], absolute: false);

    $this->actingAs($admin, 'admin')->get($url)->assertForbidden();
});

it('ignores the guard an unsigned failed rows link names, and serves the uploader on the default guard', function (): void {
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'admins']);
    config()->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => ImpAdmin::class]);

    $this->actingAs($this->uploader);
    $this->post('/imp/import/import', ['file' => impUpload($this, "Name,Email address\nGrace,nope\n")])->assertRedirect();

    $import = Import::query()->sole();
    $unsigned = route(OrielImports::FAILED_ROWS_ROUTE, ['authGuard' => 'admin', 'import' => $import->id], absolute: false);

    $this->actingAs($this->uploader)->get($unsigned)->assertOk();
    $this->actingAs($this->other)->get($unsigned)->assertForbidden();
});

it('neutralizes formula cells in the failed rows file when the importer asks, with the export column\'s rule', function (): void {
    $this->actingAs($this->uploader);
    $this->post('/imp/import/neutral', ['file' => impUpload($this, "Name,Email address\n-5,=HYPERLINK(1)\n", 'neutral')])->assertRedirect();

    $import = Import::query()->sole();
    $url = URL::signedRoute(OrielImports::FAILED_ROWS_ROUTE, ['authGuard' => 'web', 'import' => $import->id], absolute: false);

    expect($this->actingAs($this->uploader)->get($url)->streamedContent())->toContain("-5,'=HYPERLINK(1)");
});

it('notifies a queued import\'s uploader through the database, the failed rows link stored as data', function (): void {
    $import = new Import(['file_name' => 'members.csv', 'file_path' => 'x', 'importer' => ImpMemberImporter::class, 'total_rows' => 3, 'successful_rows' => 1]);
    $import->user()->associate($this->uploader);
    $import->save();

    new ImportCompletion($import, [], [], 'web')->onConnection('database')->handle();

    $data = DB::table('notifications')->sole()->data;

    expect(Notification::flashed())->toBe([])
        ->and($data)->toContain('"downloads"')
        ->and($data)->toContain('failed-rows')
        ->and(json_decode((string) $data, true)['actions'][0]['props'])->toMatchArray(['color' => 'danger', 'urlInNewTab' => true, 'markAsRead' => true])
        ->and($data)->toContain('1 members imported.');
});

it('serves v5\'s example file: the example headers over the examples', function (): void {
    $this->actingAs($this->uploader);

    expect($this->get('/imp/import/import/example')->assertOk()->streamedContent())
        ->toBe("\u{FEFF}name,email,score,active,team,tags,secret\nAda,ada@example.com,10,,,,\n,,1e2,,,,\n");
});

class ImpAdmin extends AuthUser
{
    protected $table = 'imp_admins';

    protected $guarded = [];

    public $timestamps = false;
}

it('wires a resource list\'s import to the three routes the resource registers', function (): void {
    ImpMemberResource::routes('imp-members');
    $this->actingAs($this->uploader);

    $import = nodeWithKey($this->get('/imp-members', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'), ImportAction::KEY);
    $file = collect($import['children'])->firstWhere('props.name', 'file');

    expect($import['props']['action'])->toBe('/imp-members/import/import')
        ->and($file['props']['uploadUrl'])->toBe('/imp-members/import/import/upload')
        ->and(json_encode($import, JSON_UNESCAPED_SLASHES))->toContain('/imp-members/import/import/example')
        ->and(route('imp-members.import', ['action' => 'import'], absolute: false))->toBe('/imp-members/import/import');

    $token = $this->post('/imp-members/import/import/upload', ['file' => UploadedFile::fake()->createWithContent('m.csv', "Name,Email address\nAda,ada@example.com\n")])->assertOk()->json('value');

    $this->post('/imp-members/import/import', ['file' => $token])->assertRedirect();
    $this->actingAs($this->uploader)->get('/imp-members/import/import/example')->assertOk();

    expect(ImpMember::query()->sole()->email)->toBe('ada@example.com');
});

it('runs the importer\'s hooks, skips a row it resolves to nothing, and fails one it refuses', function (): void {
    ImpHookImporter::$calls = [];
    ImpMember::create(['name' => 'Grace', 'email' => 'grace@example.com', 'score' => 7]);
    $this->actingAs($this->uploader);

    $this->post('/imp/import/hooks', ['file' => impUpload($this, "name,score\nAda,\nSkip,1\nGrace,\nRefused,2\n", 'hooks')])->assertRedirect();

    $import = Import::query()->sole();

    expect(FailedImportRow::query()->pluck('validation_error')->all())->toBe([
        // email maps to nothing, which a new record may not do, and an existing one may.
        'The email column was not mapped to a column in the file, but it is required for creating new records.',
        'The email column was not mapped to a column in the file, but it is required for creating new records.',
    ])
        // A blank score is ignored, so Grace keeps hers; as in v5, the skipped row counts as
        // imported.
        ->and(ImpMember::query()->where('name', 'Grace')->value('score'))->toEqual(7)
        ->and($import->successful_rows)->toBe(2)
        ->and(ImpHookImporter::$calls)->toBe(['beforeValidate:csv', 'afterSaveImpAudits', 'afterUpdate']);
});

it('fails a row with the message a hook throws', function (): void {
    ImpHookImporter::$calls = [];
    $this->actingAs($this->uploader);

    $this->post('/imp/import/hooks', ['file' => impUpload($this, "name,email\nRefused,r@example.com\nAda,ada@example.com\n", 'hooks')])->assertRedirect();

    expect(FailedImportRow::query()->sole()->validation_error)->toBe('Refused by the importer.')
        ->and(ImpMember::query()->pluck('name')->all())->toBe(['Ada']);
});

it('belongs to the uploader through a MorphTo when the application asks, and still refuses another model holding the same id', function (): void {
    Import::polymorphicUserRelationship();
    Schema::table('imports', function (Blueprint $table): void {
        $table->string('user_type')->nullable();
    });
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'admins']);
    config()->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => ImpAdmin::class]);
    Schema::create('imp_admins', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('password')->nullable();
    });
    $admin = ImpAdmin::create(['id' => $this->uploader->id, 'name' => 'Admin']);

    try {
        $this->actingAs($this->uploader)->post('/imp/import/import', ['file' => impUpload($this, "Name,Email address\nGrace,nope\n")])->assertRedirect();

        $import = Import::query()->sole();
        $url = static fn (string $guard): string => URL::signedRoute(OrielImports::FAILED_ROWS_ROUTE, ['authGuard' => $guard, 'import' => $import->id], absolute: false);

        expect($import->user_type)->toBe(ImpUser::class)
            ->and($import->user)->toBeInstanceOf(ImpUser::class);

        $this->actingAs($this->uploader)->get($url('web'))->assertOk();
        auth()->forgetGuards();
        $this->actingAs($admin, 'admin')->get($url('admin'))->assertForbidden();
    } finally {
        Import::polymorphicUserRelationship(false);
    }
});

it('imports into a relation manager\'s parent through the manager\'s own routes', function (): void {
    Route::get('/imp-teams/{record}/edit', fn (): string => '')->name('imp-teams.edit');
    ImpTeamMembersRelationManager::routes(ImpTeamResource::class);
    $blue = ImpTeam::query()->where('name', 'Blue')->sole();
    $this->actingAs($this->uploader);

    $base = ImpTeamMembersRelationManager::getUrl(ImpTeamResource::class, 'import', $blue);
    $token = $this->post($base.'/upload', ['file' => UploadedFile::fake()->createWithContent('m.csv', "Name,Email\nAda,ada@example.com\n")])->assertOk()->json('value');

    $this->post($base, ['file' => $token])->assertRedirect();
    $this->actingAs($this->uploader)->get($base.'/example')->assertOk();

    expect($base)->toBe("/imp-teams/{$blue->id}/members/import/import")
        ->and(ImpMember::query()->sole()->only(['name', 'team_id']))->toBe(['name' => 'Ada', 'team_id' => $blue->id]);
});

it('finds a record by its key with v5\'s default resolution, skipping a trashed one and failing a row with no key', function (): void {
    $this->actingAs($this->uploader);
    $ada = ImpMember::create(['name' => 'Ada', 'email' => 'ada@example.com']);
    $old = ImpMember::create(['name' => 'Old', 'email' => 'old@example.com']);
    $old->delete();

    // The action sits in a group, and is found there by its key.
    $this->post('/imp/import/keyed', ['file' => impUpload($this, "id,name\n{$ada->id},Ada Lovelace\n{$old->id},Revived\n", 'keyed')])->assertRedirect();

    expect($ada->fresh()->name)->toBe('Ada Lovelace')
        ->and(ImpMember::withTrashed()->find($old->id)->name)->toBe('Old')
        ->and(ImpMember::withTrashed()->find($old->id)->trashed())->toBeTrue();

    $this->actingAs($this->uploader)->post('/imp/import/keyed', ['file' => impUpload($this, "name\nNobody\n", 'keyed')])->assertRedirect();

    expect(FailedImportRow::query()->sole()->validation_error)->toBe('The row has no id to find its record by.');
});

it('finds a record through the importer\'s modifyQuery(), so a row outside it is skipped and one inside it is updated', function (): void {
    $inside = ImpMember::create(['name' => 'Inside', 'email' => 'in@example.com']);
    $outside = ImpMember::create(['name' => 'Outside', 'email' => 'out@elsewhere.test']);

    $scoped = ImpScopedKeyedImporter::test(['id' => 'id', 'name' => 'name']);

    $scoped->import(['id' => $outside->id, 'name' => 'Overwritten'])->assertSkipped();

    expect($outside->fresh()->name)->toBe('Outside');

    $scoped->import(['id' => $inside->id, 'name' => 'Renamed'])->assertImported();

    expect($inside->fresh()->name)->toBe('Renamed');
});

it('keeps an orWhere in modifyQuery() inside the scope, so it cannot select a record the row never named', function (): void {
    $inside = ImpMember::create(['name' => 'Inside', 'email' => 'in@example.com']);
    $outside = ImpMember::create(['name' => 'Outside', 'email' => 'out@elsewhere.test']);

    $importer = new class(new Import, ['id' => 'id'], []) extends ImpKeyedImporter
    {
        public static function modifyQuery(Builder $query): Builder
        {
            return $query->where('email', 'like', '%@example.com')->orWhere('name', 'Nobody');
        }
    };

    $importer->__invoke(['id' => $outside->id, 'name' => 'Overwritten']);

    expect($inside->fresh()->name)->toBe('Inside')
        ->and($outside->fresh()->name)->toBe('Outside');
});

it('leaves the default resolution unscoped when an importer declares no modifyQuery(), as v5 does', function (): void {
    $outside = ImpMember::create(['name' => 'Outside', 'email' => 'out@elsewhere.test']);

    ImpKeyedImporter::test(['id' => 'id', 'name' => 'name'])->import(['id' => $outside->id, 'name' => 'Overwritten'])->assertImported();

    expect($outside->fresh()->name)->toBe('Overwritten');
});

it('wires an import action added after the table\'s import url resolver', function (): void {
    $table = Table::make('late')->query(ImpMember::query())->columns([TextColumn::make('name')])
        ->importUrlUsing(static fn (string $action): string => "/late/import/{$action}")
        ->headerActions([ImportAction::make()->importer(ImpMemberImporter::class)]);

    $import = nodeWithKey($table->toNode(), ImportAction::KEY);

    expect($import['props']['action'])->toBe('/late/import/import')
        ->and(collect($import['children'])->firstWhere('props.name', 'file')['props']['uploadUrl'])->toBe('/late/import/import/upload');
});

it('answers none of its routes for an import action that is hidden, disabled, refused by authorize() or in a hidden group, the refusal with 403', function (): void {
    $this->actingAs($this->uploader);
    $csv = UploadedFile::fake()->createWithContent('m.csv', "Name,Email address\nAda,ada@example.com\n");
    $token = impUpload($this, "Name,Email address\nAda,ada@example.com\n");

    foreach (['hid', 'dis', 'grouped'] as $action) {
        $this->post("/imp/import/{$action}/upload", ['file' => $csv])->assertNotFound();
        $this->post("/imp/import/{$action}", ['file' => $token])->assertNotFound();
        $this->get("/imp/import/{$action}/example")->assertNotFound();
    }

    // D10: authorize() refuses with 403, hidden or drawn under authorizationNotification() alike.
    foreach (['refused', 'told'] as $action) {
        $this->post("/imp/import/{$action}/upload", ['file' => $csv])->assertForbidden();
        $this->post("/imp/import/{$action}", ['file' => $token])->assertForbidden();
        $this->get("/imp/import/{$action}/example")->assertForbidden();
    }

    // The positive control: the visible action takes the same token.
    $this->post('/imp/import/import', ['file' => $token])->assertRedirect();

    expect(ImpMember::query()->count())->toBe(1);
});

it('refuses an import made under a guard whose user is not the import\'s user model, unless the relationship is polymorphic', function (): void {
    config()->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'admins']);
    config()->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => ImpAdmin::class]);
    Schema::create('imp_admins', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('password')->nullable();
    });
    $admin = ImpAdmin::create(['id' => $this->uploader->id, 'name' => 'Admin']);

    $this->actingAs($admin, 'admin');
    $token = impUpload($this, "Name,Email address\nAda,ada@example.com\n", 'adm');

    $this->withoutExceptionHandling();

    expect(fn () => $this->post('/imp/import/adm', ['file' => $token]))->toThrow(LogicException::class, 'polymorphicUserRelationship()');
    expect(Import::query()->count())->toBe(0);
});

it('refuses a file named .csv whose content is not text', function (): void {
    $this->actingAs($this->uploader);

    // A real upload, whose type is read from its bytes; a fake reports the type of its name.
    $real = static function (string $content): UploadedFile {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'members.csv', null, null, true);
    };

    $this->postJson('/imp/import/import/upload', ['file' => $real("<html><body><script>alert(1)</script></body></html>\n")])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    // The positive control: a text file of the same name passes.
    $this->postJson('/imp/import/import/upload', ['file' => $real("Name,Email address\nAda,ada@example.com\n")])->assertOk();
});

it('completes a file with a header and no rows, and tells its uploader', function (): void {
    $this->actingAs($this->uploader);

    $this->post('/imp/import/import', ['file' => impUpload($this, "Name,Email address\n")])->assertRedirect();

    $import = Import::query()->sole();

    expect($import->total_rows)->toBe(0)
        ->and($import->completed_at)->not->toBeNull()
        ->and(Notification::flashed()[0]['title'] ?? null)->toBe('Import completed');
});

it('leaves a number too large to represent as written, for the rules to judge', function (): void {
    $column = ImportColumn::make('score')->numeric();

    expect($column->castState('1e999'))->toBe('1e999')
        ->and($column->castState('1e2'))->toBe(100.0);
});

// v5's Importer::test(): one row through the whole pipeline, hooks and save included. Every
// assertion is shown failing where it should, since an assertion helper that cannot fail tests
// nothing.
describe('Importer::test()', function (): void {
    it('imports a row for real and says so, where the skip assertion fails', function (): void {
        $row = ImpHookImporter::test()->import(['name' => 'New', 'email' => 'new@example.com']);

        $row->assertImported()->assertHasNoErrors()->assertHasNoRowFailure();

        expect($row->getRecord())->toBeInstanceOf(ImpMember::class)
            ->and($row->getRecord()?->exists)->toBeTrue()
            ->and(ImpMember::query()->where('email', 'new@example.com')->count())->toBe(1)
            ->and(fn () => $row->assertSkipped())->toThrow(AssertionFailedError::class, 'Expected the row to be skipped, but it was imported.');
    });

    it('reports a row resolveRecord() skipped, where the import assertion fails', function (): void {
        $row = ImpHookImporter::test()->import(['name' => 'Skip', 'email' => 'skip@example.com']);

        $row->assertSkipped();

        expect($row->getRecord())->toBeNull()
            ->and(ImpMember::query()->count())->toBe(0)
            ->and(fn () => $row->assertImported())->toThrow(AssertionFailedError::class, 'Expected the row to be imported, but it was skipped.');
    });

    it('reports a row a hook refused, with its message', function (): void {
        $row = ImpHookImporter::test()->import(['name' => 'Refused', 'email' => 'refused@example.com']);

        $row->assertHasRowFailure()->assertHasRowFailure('Refused by the importer.');

        expect(fn () => $row->assertHasRowFailure('Something else.'))->toThrow(AssertionFailedError::class, 'row failure message does not match')
            ->and(fn () => $row->assertHasNoRowFailure())->toThrow(AssertionFailedError::class, 'Importer has a row failure: [Refused by the importer.]')
            ->and(fn () => $row->assertImported())->toThrow(AssertionFailedError::class)
            ->and(fn () => ImpHookImporter::test()->import(['name' => 'Fine', 'email' => 'fine@example.com'])->assertHasRowFailure())
            ->toThrow(AssertionFailedError::class, 'Importer has no row failure.');
    });

    it('reports a row the rules refused, by key, by rule and by message', function (): void {
        $row = ImpMemberImporter::test()->import(['name' => 'Ada', 'email' => 'not-an-email']);

        $row->assertHasErrors()
            ->assertHasErrors('email')
            ->assertHasErrors(['email' => 'email'])
            ->assertHasErrors(['email' => 'The email address field must be a valid email address.'])
            ->assertHasErrors(['email' => fn (array $rules, array $messages): bool => $rules === ['email']])
            ->assertOnlyHasErrors(['email'])
            ->assertHasNoErrors('name')
            ->assertHasNoErrors(['email' => 'required']);

        expect($row->errors()->keys())->toBe(['email'])
            ->and(array_keys($row->failedRules()['email']))->toBe(['Email'])
            ->and($row->getRecord()?->exists)->toBeFalse()
            ->and(fn () => $row->assertHasNoErrors())->toThrow(AssertionFailedError::class, 'Importer has validation errors')
            ->and(fn () => $row->assertHasErrors('name'))->toThrow(AssertionFailedError::class, 'missing a validation error for [name]')
            ->and(fn () => $row->assertHasErrors(['email' => 'required']))->toThrow(AssertionFailedError::class, 'no failed rule or message [required]')
            ->and(fn () => $row->assertHasNoErrors(['email' => 'email']))->toThrow(AssertionFailedError::class, 'has a [email] validation error for [email]')
            ->and(fn () => $row->assertOnlyHasErrors(['name']))->toThrow(AssertionFailedError::class)
            ->and(fn () => $row->assertImported())->toThrow(AssertionFailedError::class);
    });

    it('forgets the last row\'s outcome on the next one', function (): void {
        $importer = ImpMemberImporter::test();

        $importer->import(['name' => 'Ada', 'email' => 'not-an-email'])->assertHasErrors('email');
        $importer->import(['name' => 'Ada', 'email' => 'ada@example.com'])->assertImported();
    });

    it('maps columns to the headers a map names, and hands options to the hooks', function (): void {
        ImpHookImporter::$calls = [];
        ImpMember::create(['name' => 'Grace', 'email' => 'grace@example.com']);

        ImpHookImporter::test(['name' => 'Full name', 'email' => 'Mail'], ['source' => 'unit'])
            ->import(['Full name' => 'Grace', 'Mail' => 'grace@example.org'])
            ->assertImported();

        expect(ImpHookImporter::$calls)->toBe(['beforeValidate:unit', 'afterSaveImpAudits', 'afterUpdate'])
            ->and(ImpMember::query()->sole()->email)->toBe('grace@example.org');
    });

    it('builds the importer from the Import it is given', function (): void {
        $import = new Import(['file_name' => 'members.csv']);

        $row = ImpMemberImporter::test(import: $import)->import(['name' => 'Ada', 'email' => 'ada@example.com']);

        expect($import->importer)->toBe(ImpMemberImporter::class)
            ->and($import->getColumnMap())->toHaveKeys(['name', 'email', 'score'])
            ->and($row->getRecord()?->getAttribute('name'))->toBe('Ada');
    });
});

// v5's ImportFake swaps an injectable dispatcher. Oriel's action dispatches through Laravel's Bus,
// so Bus::fake() already asserts it and there is nothing to mirror.
it('dispatches through the Bus, which Bus::fake() asserts with no importer running', function (): void {
    Bus::fake();
    $this->actingAs($this->uploader);
    $token = impUpload($this, IMP_CSV);

    $this->post('/imp/import/import', ['file' => $token, 'columnMap' => ['name' => 'Name', 'email' => 'Email address']])->assertRedirect();

    Bus::assertBatched(fn (PendingBatch $batch): bool => $batch->jobs->isNotEmpty() && $batch->jobs->every(fn (object $job): bool => $job instanceof ImportCsv));
    expect(ImpMember::query()->count())->toBe(0);
});

// v5's ImportColumn::enum(): a backed enum validates the cell and supplies its examples, and the
// cell is written as read, for the model's own cast to turn into a case.
describe('ImportColumn::enum()', function (): void {
    it('appends a nullable enum rule to a single column, after its own rules', function (): void {
        $rules = ImportColumn::make('status')->rules(['required'])->enum(ImpStatus::class)->getDataValidationRules();

        expect($rules[0])->toBe('required')
            ->and($rules[1])->toBe('nullable')
            ->and($rules[2])->toBeInstanceOf(Enum::class)
            ->and(ImportColumn::make('status')->rules(['required'])->getDataValidationRules())->toBe(['required'])
            ->and(ImportColumn::make('status')->getNestedRecursiveDataValidationRules())->toBe([]);
    });

    it('moves the rule to each item of a multiple column', function (): void {
        $column = ImportColumn::make('roles')->multiple(',')->enum(ImpStatus::class);

        expect($column->getDataValidationRules())->toBe([])
            ->and($column->getNestedRecursiveDataValidationRules())->toHaveCount(1)
            ->and($column->getNestedRecursiveDataValidationRules()[0])->toBeInstanceOf(Enum::class);
    });

    it('offers the enum\'s values as examples until examples() says otherwise', function (): void {
        expect(ImportColumn::make('status')->enum(ImpStatus::class)->getExamples())->toBe(['active', 'paused'])
            ->and(ImportColumn::make('status')->enum(ImpStatus::class)->examples(['paused'])->getExamples())->toBe(['paused'])
            ->and(ImportColumn::make('status')->enum(ImpStatus::class)->example('active')->getExample())->toBe('active')
            ->and(ImportColumn::make('status')->enum(ImpStatus::class)->examples([])->getExamples())->toBe([])
            ->and(ImportColumn::make('status')->getExamples())->toBe([]);
    });

    it('evaluates a closure enum but offers no examples from it', function (): void {
        $column = ImportColumn::make('status')->enum(fn (): string => ImpStatus::class);

        expect($column->getExamples())->toBe([])
            ->and($column->getDataValidationRules()[1])->toBeInstanceOf(Enum::class);
    });

    it('refuses an enum without backing values, and a class that is no enum', function (): void {
        expect(fn () => ImportColumn::make('shade')->enum(ImpShade::class)->getDataValidationRules())
            ->toThrow(InvalidArgumentException::class, 'ImportColumn [shade]: enum() takes a backed enum, and [ImpShade] is not one.')
            ->and(fn () => ImportColumn::make('shade')->enum(ImpMember::class)->getExamples())
            ->toThrow(InvalidArgumentException::class, 'is not one')
            ->and(ImportColumn::make('shade')->enum(null)->getDataValidationRules())->toBe([]);
    });

    it('writes a valid case as read and refuses one the enum lacks, before the model\'s cast throws', function (): void {
        $good = ImpStatusImporter::test()->import(['name' => 'Ada', 'email' => 'ada@example.com', 'status' => 'active', 'roles' => 'active,paused']);

        $good->assertImported();

        $ada = ImpCastMember::query()->where('email', 'ada@example.com')->sole();

        expect($ada->status)->toBe(ImpStatus::Active)
            ->and($ada->roles)->toBe(['active', 'paused'])
            ->and(DB::table('imp_members')->where('email', 'ada@example.com')->value('status'))->toBe('active');

        ImpStatusImporter::test()
            ->import(['name' => 'Grace', 'email' => 'grace@example.com', 'status' => 'archived'])
            ->assertHasErrors(['status' => Enum::class])
            ->assertHasErrors(['status' => 'The selected status is invalid.'])
            ->assertOnlyHasErrors(['status']);

        ImpStatusImporter::test()
            ->import(['name' => 'Alan', 'email' => 'alan@example.com', 'roles' => 'active,nope'])
            ->assertOnlyHasErrors(['roles.1']);

        expect(ImpCastMember::query()->pluck('email')->all())->toBe(['ada@example.com']);
    });

    it('leaves a blank cell alone, as a required rule would not', function (): void {
        ImpStatusImporter::test()->import(['name' => 'Ada', 'email' => 'ada@example.com', 'status' => ''])->assertImported();

        expect(ImpCastMember::query()->sole()->status)->toBeNull();
    });

    it('imports the good rows of a file and keeps the refused one with the enum\'s message', function (): void {
        $this->actingAs($this->uploader);
        $table = Table::make('members')->query(ImpMember::query())->columns([TextColumn::make('name')])
            ->headerActions([ImportAction::make()->importer(ImpStatusImporter::class)->action('/imp-status/import/import')]);
        Route::post('/imp-status/import/{action}', fn (Request $request, string $action) => $table->import($action, $request));
        Route::post('/imp-status/import/{action}/upload', fn (Request $request, string $action) => $table->receiveImportUpload($action, $request));
        Route::get('/imp-status/import/{action}/example', fn (string $action) => $table->importExample($action));

        $token = $this->post('/imp-status/import/import/upload', ['file' => UploadedFile::fake()->createWithContent('members.csv', "Name,Email,Status\nAda,ada@example.com,active\nGrace,grace@example.com,archived\nAlan,alan@example.com,\n")])
            ->assertOk()
            ->json('value');

        $this->post('/imp-status/import/import', ['file' => $token, 'columnMap' => ['name' => 'Name', 'email' => 'Email', 'status' => 'Status']])->assertRedirect();

        expect(ImpCastMember::query()->orderBy('name')->get()->map(fn (ImpCastMember $member): ?ImpStatus => $member->status)->all())->toBe([ImpStatus::Active, null])
            ->and(FailedImportRow::query()->sole()->validation_error)->toBe('The selected status is invalid.')
            ->and(Import::query()->sole()->successful_rows)->toBe(2);

        $example = $this->get('/imp-status/import/import/example')->assertOk()->streamedContent();

        expect(str_replace("\u{FEFF}", '', $example))->toBe("name,email,status,roles\n,,active,active\n,,paused,paused\n");
    });
});

describe('the import review', function (): void {
    it('matches a rule whose name is also a facade alias, date and file among them', function (): void {
        ImpCheckedImporter::test()
            ->import(['name' => 'Ada', 'email' => 'ada@example.com', 'joined' => 'not-a-date'])
            ->assertHasErrors(['joined' => 'date'])
            ->assertHasNoErrors(['joined' => 'required']);

        ImpCheckedImporter::test()
            ->import(['name' => 'Ada', 'email' => 'ada@example.com', 'upload' => 'not-a-file'])
            ->assertHasErrors(['upload' => 'file']);
    });

    it('refuses an int-backed case written any way but its own digits, which v5 lets land', function (): void {
        foreach (['1.5', '2.9', '1.0', '01', '+1', '1e0'] as $cell) {
            ImpCheckedImporter::test()
                ->import(['name' => 'Ada', 'email' => 'ada@example.com', 'level' => $cell])
                ->assertHasErrors(['level' => 'The selected level is invalid.']);
        }

        $refused = ImpCheckedImporter::test()->import(['name' => 'Ada', 'email' => 'ada@example.com', 'level' => 'abc']);

        expect($refused->errors()->get('level'))->toBe(['The selected level is invalid.']);

        ImpCheckedImporter::test()->import(['name' => 'Ada', 'email' => 'ada@example.com', 'level' => '2'])->assertImported();

        expect(ImpMember::query()->sole()->getAttribute('level'))->toBe('2');
    });

    it('splits on a whitespace separator and validates every item, rather than skipping the rules', function (): void {
        expect(ImportColumn::make('status')->multiple(' ')->isMultiple())->toBeTrue()
            ->and(ImportColumn::make('status')->multiple(' ')->castState('active paused'))->toBe(['active', 'paused'])
            ->and(ImportColumn::make('status')->multiple('')->isMultiple())->toBeFalse();

        ImpCheckedImporter::test()
            ->import(['name' => 'Ada', 'email' => 'ada@example.com', 'status' => 'active nope'])
            ->assertOnlyHasErrors(['status.1']);
    });

    it('validates a rules() closure that returns a rule string', function (): void {
        ImpCheckedImporter::test()
            ->import(['name' => 'Ada', 'email' => 'not-an-email'])
            ->assertHasErrors(['email' => 'email']);

        expect(fn () => ImportColumn::make('email')->rules(fn (): int => 1)->getDataValidationRules())
            ->toThrow(InvalidArgumentException::class, 'ImportColumn [email]: rules() resolves to a list of rules or a rule string');
    });

    it('lets example(null) and examples(null) suppress an enum\'s values, as v5 does', function (): void {
        expect(ImportColumn::make('status')->enum(ImpStatus::class)->example(null)->getExamples())->toBe([])
            ->and(ImportColumn::make('status')->enum(ImpStatus::class)->examples(null)->getExamples())->toBe([])
            ->and(ImportColumn::make('status')->example('x')->getExamples())->toBe(['x']);
    });
});

it('wires an import action in the list page\'s header to the routes the resource registers, as v5 places it (ADR-0160)', function (): void {
    ImpHeaderMemberResource::routes('imp-header-members');
    $this->actingAs($this->uploader);

    $envelope = $this->get('/imp-header-members', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $import = nodeWithKey($envelope, ImportAction::KEY);

    expect($import['props']['action'])->toBe('/imp-header-members/import/import')
        ->and(substr_count((string) json_encode($envelope), '"key":"import"'))->toBe(1);

    $token = $this->post('/imp-header-members/import/import/upload', ['file' => UploadedFile::fake()->createWithContent('m.csv', "Name,Email address\nAda,ada@example.com\n")])->assertOk()->json('value');

    $this->post('/imp-header-members/import/import', ['file' => $token])->assertRedirect();
    $this->get('/imp-header-members/import/import/example')->assertOk();

    expect(ImpMember::query()->sole()->email)->toBe('ada@example.com');
});
