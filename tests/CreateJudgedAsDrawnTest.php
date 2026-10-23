<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

// A create page and a manager's store judge their relation containers and relationship fields as
// the create was drawn, with no record; an edit and an update judge them against the record.

class CjdProject extends Model
{
    protected $table = 'cjd_projects';

    protected $guarded = [];

    public $timestamps = false;

    /** @return HasOne<CjdBrief, $this> */
    public function brief(): HasOne
    {
        return $this->hasOne(CjdBrief::class, 'project_id');
    }

    /** @return BelongsToMany<CjdTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(CjdTag::class, 'cjd_project_tag', 'project_id', 'tag_id');
    }

    /** @return HasMany<CjdProject, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(CjdProject::class, 'parent_id');
    }
}

class CjdBrief extends Model
{
    protected $table = 'cjd_briefs';

    protected $guarded = [];

    public $timestamps = false;
}

class CjdTag extends Model
{
    protected $table = 'cjd_tags';

    protected $guarded = [];

    public $timestamps = false;
}

/**
 * Drawn only while the form has no record: hidden, or disabled, once it has one.
 *
 * @return list<mixed>
 */
function cjdSchema(string $gate): array
{
    $section = Section::make('Brief')->relationship('brief')->schema([TextInput::make('summary')]);
    $tags = CheckboxList::make('tags')->relationship(titleAttribute: 'name');
    $withoutRecord = fn (?Model $record): bool => $record === null;
    $withRecord = fn (?Model $record): bool => $record !== null;

    return [TextInput::make('name')->required(), ...match ($gate) {
        'container visible' => [$section->visible($withoutRecord), $tags],
        'field visible' => [$section, $tags->visible($withoutRecord)],
        'field disabled' => [$section, $tags->disabled($withRecord)],
    }];
}

class CjdRequest extends SchemaFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return CjdProjectResource::requestForm();
    }
}

class CjdProjectResource extends Resource
{
    protected static ?string $model = CjdProject::class;

    protected static ?string $storeRequest = CjdRequest::class;

    protected static ?string $updateRequest = CjdRequest::class;

    public static string $gate = 'container visible';

    public static function form(Form $form): Form
    {
        return $form->schema(cjdSchema(self::$gate));
    }

    public static function table(Table $table): Table
    {
        return $table->query(CjdProject::query())->columns([TextColumn::make('name')]);
    }
}

class CjdOwnerResource extends Resource
{
    protected static ?string $model = CjdProject::class;

    protected static ?string $slug = 'cjd-owners';

    protected static ?string $updateRequest = CjdChildRequest::class;

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'edit' => EditRecord::class];
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class CjdChildRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required'], 'brief' => ['array'], 'brief.summary' => ['nullable'], 'tags' => ['array'], 'tags.*' => ['integer']];
    }
}

class CjdChildrenManager extends RelationManager
{
    protected static string $relationship = 'children';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $storeRequest = CjdChildRequest::class;

    protected static ?string $updateRequest = CjdChildRequest::class;

    public static string $gate = 'container visible';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema(cjdSchema(self::$gate));
    }
}

beforeEach(function (): void {
    Schema::create('cjd_projects', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('parent_id')->nullable();
        $table->string('name');
    });
    Schema::create('cjd_briefs', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('project_id');
        $table->string('summary')->nullable();
    });
    Schema::create('cjd_tags', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('cjd_project_tag', function (Blueprint $table): void {
        $table->foreignId('project_id');
        $table->foreignId('tag_id');
    });
});

/** @return array{brief: string|null, tags: list<string>} */
function cjdSaved(CjdProject $project): array
{
    /** @var list<string> $tags */
    $tags = $project->tags()->orderBy('name')->pluck('name')->all();

    return ['brief' => $project->brief()->value('summary'), 'tags' => $tags];
}

/** @return array{0: CjdProject, 1: CjdTag, 2: CjdTag} an existing record holding Kept and Old */
function cjdSeed(?CjdProject $parent = null): array
{
    $old = CjdTag::query()->create(['name' => 'Old']);
    $new = CjdTag::query()->create(['name' => 'New']);
    $existing = CjdProject::query()->create(['name' => 'Existing', 'parent_id' => $parent?->id]);
    $existing->brief()->create(['summary' => 'Kept']);
    $existing->tags()->attach($old);

    return [$existing, $old, $new];
}

it('writes a create page\'s relation container and relationship field as the page drew them, with no record, and judges an edit against its record', function (string $gate): void {
    CjdProjectResource::$gate = $gate;
    CjdProjectResource::routes('cjd');
    [$existing, , $new] = cjdSeed();

    $this->post('/cjd', ['name' => 'Fresh', 'brief' => ['summary' => 'Honest'], 'tags' => [$new->id]])->assertSessionHasNoErrors();

    expect(cjdSaved(CjdProject::query()->where('name', 'Fresh')->sole()))->toBe(['brief' => 'Honest', 'tags' => ['New']]);

    // The edit sees its record, so the gated one is not offered and keeps what the record holds.
    $this->flushSession()->put("/cjd/{$existing->id}", ['name' => 'Renamed', 'brief' => ['summary' => 'Changed'], 'tags' => [$new->id]])->assertSessionHasNoErrors();

    expect(cjdSaved($existing))->toBe(match ($gate) {
        'container visible' => ['brief' => 'Kept', 'tags' => ['New']],
        default => ['brief' => 'Changed', 'tags' => ['Old']],
    });
})->with(['container visible', 'field visible', 'field disabled']);

it('writes a manager store\'s relation container and relationship field as the modal drew them, with no record, and judges an update against its child', function (string $gate): void {
    CjdChildrenManager::$gate = $gate;
    CjdOwnerResource::routes();
    CjdChildrenManager::routes(CjdOwnerResource::class);
    $owner = CjdProject::query()->create(['name' => 'Owner']);
    [$existing, , $new] = cjdSeed($owner);

    $this->post(CjdChildrenManager::getUrl(CjdOwnerResource::class, 'store', $owner), ['name' => 'Fresh', 'brief' => ['summary' => 'Honest'], 'tags' => [$new->id]])
        ->assertSessionHasNoErrors();

    expect(cjdSaved(CjdProject::query()->where('name', 'Fresh')->sole()))->toBe(['brief' => 'Honest', 'tags' => ['New']]);

    // The update sees its child, so the gated one is not offered and keeps what the child holds.
    $this->flushSession()->put(str_replace('{key}', (string) $existing->id, CjdChildrenManager::getUrl(CjdOwnerResource::class, 'update', $owner)), ['name' => 'Renamed', 'brief' => ['summary' => 'Changed'], 'tags' => [$new->id]])
        ->assertSessionHasNoErrors();

    expect(cjdSaved($existing))->toBe(match ($gate) {
        'container visible' => ['brief' => 'Kept', 'tags' => ['New']],
        default => ['brief' => 'Changed', 'tags' => ['Old']],
    });
})->with(['container visible', 'field visible', 'field disabled']);
