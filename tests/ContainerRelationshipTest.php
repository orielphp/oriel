<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Support\FormState;

// ADR-0104: v5's container relationship() on ADR-0067's app-called seam. The
// container's fields are one record's, reached through a HasOne, a MorphOne or
// a BelongsTo of the form's record; the form fills them from that record and
// saves them back when the application (or a resource page) asks.

class CrMember extends Model
{
    protected $table = 'cr_members';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<CrTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(CrTeam::class, 'cr_team_id');
    }

    /** @return HasOne<CrProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(CrProfile::class, 'cr_member_id');
    }

    /** @return MorphOne<CrNote, $this> */
    public function note(): MorphOne
    {
        return $this->morphOne(CrNote::class, 'notable');
    }

    /** @return MorphTo<Model, $this> */
    public function sponsor(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<CrProfile, $this> */
    public function profiles(): HasMany
    {
        return $this->hasMany(CrProfile::class, 'cr_member_id');
    }
}

class CrTeam extends Model
{
    protected $table = 'cr_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class CrProfile extends Model
{
    protected $table = 'cr_profiles';

    protected $guarded = [];

    public $timestamps = false;
}

class CrNote extends Model
{
    protected $table = 'cr_notes';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('cr_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('cr_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('cr_team_id')->nullable();
        $table->nullableMorphs('sponsor');
    });
    Schema::create('cr_profiles', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('cr_member_id');
        $table->string('bio');
    });
    Schema::create('cr_notes', function (Blueprint $table): void {
        $table->id();
        $table->morphs('notable');
        $table->string('body');
    });
});

function crForm(?Closure $condition = null): Form
{
    return Form::make('/members/1')->schema([
        TextInput::make('name')->required(),
        Section::make('Team')
            ->relationship('team', $condition ?? true)
            ->schema([
                Grid::make(2)->schema([TextInput::make('name')->label('Team name')->required()]),
            ]),
        Fieldset::make('Profile')->relationship('profile')->schema([TextInput::make('bio')]),
    ]);
}

/**
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function crNames(array $node): array
{
    $names = [];

    array_walk_recursive($node, function (mixed $value, string|int $key) use (&$names): void {
        if ($key === 'name' && is_string($value)) {
            $names[] = $value;
        }
    });

    return $names;
}

it('names the fields inside after the relation, and adds nothing else to the wire', function (): void {
    $node = crForm()->toNode();

    expect(crNames($node))->toBe(['name', 'team.name', 'profile.bio'])
        ->and(array_keys($node['children'][1]['props']))->toBe(['heading']);
});

it('names the same fields whichever of relationship() and schema() came last', function (): void {
    $schemaFirst = Section::make('Team')->schema([TextInput::make('name')])->relationship('team');
    $renamed = Section::make('Team')->relationship('group')->schema([TextInput::make('name')])->relationship('team');

    expect(crNames($schemaFirst->toNode()))->toBe(['team.name'])
        ->and(crNames($renamed->toNode()))->toBe(['team.name']);
});

it('fills the fields from the related record, and leaves them at their defaults when there is none', function (): void {
    $team = CrTeam::query()->create(['name' => 'Platform']);
    $member = CrMember::query()->create(['name' => 'Ada', 'cr_team_id' => $team->getKey()]);

    $filled = crForm()->fill($member->attributesToArray())->fillRelationships($member)->toNode();
    $empty = crForm()->fillRelationships(CrMember::query()->create(['name' => 'Grace']))->toNode();

    expect($filled['children'][0]['props']['default'])->toBe('Ada')
        ->and($filled['children'][1]['children'][0]['children'][0]['props']['default'])->toBe('Platform')
        ->and($empty['children'][1]['children'][0]['children'][0]['props'])->not->toHaveKey('default');
});

it('validates the nested body the renderer posts against the fields\' own rules', function (): void {
    $form = crForm();
    $request = Request::create('/members/1', 'PUT', ['name' => 'Ada', 'team' => ['name' => '']]);

    $validator = Validator::make($request->all(), $form->getValidationRules($request));

    // Why the renderer nests: the same value under a FLAT dotted key is escaped
    // by the validator and never reaches the rule, so a filled field fails.
    $flat = Request::create('/members/1', 'PUT', ['name' => 'Ada', 'team.name' => 'Core']);
    $nested = Request::create('/members/1', 'PUT', ['name' => 'Ada', 'team' => ['name' => 'Core']]);

    expect($validator->errors()->keys())->toBe(['team.name'])
        ->and(Validator::make($flat->all(), crForm()->getValidationRules($flat))->errors()->keys())->toBe(['team.name'])
        ->and(Validator::make($nested->all(), crForm()->getValidationRules($nested))->passes())->toBeTrue();
});

it('updates a BelongsTo record the parent already has', function (): void {
    $team = CrTeam::query()->create(['name' => 'Platform']);
    $member = CrMember::query()->create(['name' => 'Ada', 'cr_team_id' => $team->getKey()]);

    crForm()->saveRelationships($member, ['name' => 'Ada', 'team' => ['name' => 'Core'], 'profile' => ['bio' => 'Engines']]);

    expect($team->fresh()->name)->toBe('Core')
        ->and(CrTeam::query()->count())->toBe(1)
        ->and($member->fresh()->profile->bio)->toBe('Engines');
});

it('creates a BelongsTo record the inverted way: the related record, then the parent carrying it', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);

    crForm()->saveRelationships($member, ['team' => ['name' => 'Platform']]);

    $team = CrTeam::query()->sole();

    expect($member->fresh()->cr_team_id)->toBe($team->getKey())
        ->and($team->name)->toBe('Platform');
});

it('creates a HasOne and a MorphOne record through the relation', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);
    $form = Form::make('/m')->schema([
        Fieldset::make('Profile')->relationship('profile')->schema([TextInput::make('bio')]),
        Flex::make([TextInput::make('body')])->relationship('note'),
    ]);

    $form->saveRelationships($member, ['profile' => ['bio' => 'Engines'], 'note' => ['body' => 'First']]);

    expect($member->fresh()->profile->bio)->toBe('Engines')
        ->and($member->fresh()->note->body)->toBe('First');
});

it('deletes a HasOne record when its condition turns false, and only dissociates a shared BelongsTo one', function (): void {
    $team = CrTeam::query()->create(['name' => 'Platform']);
    $member = CrMember::query()->create(['name' => 'Ada', 'cr_team_id' => $team->getKey()]);
    $colleague = CrMember::query()->create(['name' => 'Grace', 'cr_team_id' => $team->getKey()]);
    CrProfile::query()->create(['cr_member_id' => $member->getKey(), 'bio' => 'Engines']);

    $filled = fn (?array $state): bool => filled($state['name'] ?? $state['bio'] ?? null);
    $form = Form::make('/m')->schema([
        Section::make('Team')->relationship('team', $filled)->schema([TextInput::make('name')]),
        Fieldset::make('Profile')->relationship('profile', $filled)->schema([TextInput::make('bio')]),
    ]);

    $form->saveRelationships($member, ['team' => ['name' => ''], 'profile' => ['bio' => '']]);

    // The maintainer's verdict ("Dissociate BelongsTo (Recommended)"): the
    // member leaves the team, the team and its other member stay.
    expect($member->fresh()->cr_team_id)->toBeNull()
        ->and($team->fresh())->not->toBeNull()
        ->and($colleague->fresh()->cr_team_id)->toBe($team->getKey())
        // A HasOne's record is the parent's own, so v5's delete stands.
        ->and(CrProfile::query()->count())->toBe(0);
});

it('writes nothing for a container the submit did not carry', function (): void {
    $team = CrTeam::query()->create(['name' => 'Platform']);
    $member = CrMember::query()->create(['name' => 'Ada', 'cr_team_id' => $team->getKey()]);

    // A condition that would delete if asked: a hidden container is never asked.
    crForm(fn (): bool => false)->saveRelationships($member, ['name' => 'Ada']);

    expect($member->fresh()->cr_team_id)->toBe($team->getKey());
});

it('saves once for two containers sharing a relation, the first one\'s declaration deciding', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);
    $form = Form::make('/m')->schema([
        Section::make('Team')->relationship('team')->schema([TextInput::make('name')]),
        Section::make('More')->relationship('team')->schema([TextInput::make('slug')->label('Slug')]),
    ]);

    Schema::table('cr_teams', function (Blueprint $table): void {
        $table->string('slug')->nullable();
    });

    $form->saveRelationships($member, ['team' => ['name' => 'Platform', 'slug' => 'platform']]);

    expect(CrTeam::query()->count())->toBe(1)
        ->and(CrTeam::query()->sole()->only(['name', 'slug']))->toBe(['name' => 'Platform', 'slug' => 'platform']);
});

it('updates a MorphTo record, and creates one only with the related model it names', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);
    $bare = Form::make('/m')->schema([Section::make('Sponsor')->relationship('sponsor')->schema([TextInput::make('name')])]);
    $named = Form::make('/m')->schema([Section::make('Sponsor')->relationship('sponsor', relatedModel: CrTeam::class)->schema([TextInput::make('name')])]);

    $bare->saveRelationships($member, ['sponsor' => ['name' => 'Platform']]);

    expect(CrTeam::query()->count())->toBe(0);

    $named->saveRelationships($member, ['sponsor' => ['name' => 'Platform']]);

    expect($member->fresh()->sponsor)->toBeInstanceOf(CrTeam::class)
        ->and($member->fresh()->sponsor->name)->toBe('Platform');

    // With a record to update, the bare declaration updates it.
    $bare->saveRelationships($member->fresh(), ['sponsor' => ['name' => 'Core']]);

    expect(CrTeam::query()->sole()->name)->toBe('Core');
});

it('strips the relation paths from the state the parent is saved with', function (): void {
    expect(crForm()->withoutRelationships(['name' => 'Ada', 'team' => ['name' => 'Core'], 'profile' => ['bio' => 'x']]))
        ->toBe(['name' => 'Ada']);
});

it('resolves a relative $get inside the container against the relation', function (): void {
    $form = Form::make('/m')->reactive('/m/_oriel/reactive')->schema([
        Section::make('Team')->relationship('team')->schema([
            TextInput::make('name')->live(),
            TextInput::make('slug')->visible(fn (Get $get): bool => $get('name') === 'Platform'),
        ]),
    ]);

    $form->state(FormState::make(['team.name' => 'Platform'], 'team.name'));

    expect(crNames($form->toNode()))->toBe(['team.name', 'team.slug']);
});

it('resolves a relative $get from an unnamed component inside the container against the relation too', function (): void {
    $form = Form::make('/m')->reactive('/m/_oriel/reactive')->schema([
        TextInput::make('name')->live(),
        // Outside: the member's name, at the root.
        Text::make('The member has no name.')->visible(fn (Get $get): bool => blank($get('name'))),
        Section::make('Team')->relationship('team')->schema([
            TextInput::make('name')->live(),
            // Inside, and unnamed: the TEAM's name, as v5's statePath scopes it.
            Grid::make(1)->schema([Text::make('The team has no name.')->visible(fn (Get $get): bool => blank($get('name')))]),
        ]),
    ]);

    $form->state(FormState::make(['name' => 'Ada', 'team.name' => ''], 'team.name'));

    $texts = [];
    $node = $form->toNode();
    array_walk_recursive($node, function (mixed $value, string|int $key) use (&$texts): void {
        if ($key === 'content' && is_string($value)) {
            $texts[] = $value;
        }
    });

    expect($texts)->toBe(['The team has no name.']);
});

it('refuses a relation that is not singular, a relation that is missing, a nested one, and a repeater inside', function (Closure $build, string $message): void {
    expect($build)->toThrow(LogicException::class, $message);
})->with([
    'a HasMany' => [fn () => Form::make('/m')->schema([Section::make('P')->relationship('profiles')->schema([TextInput::make('bio')])])->saveRelationships(CrMember::query()->create(['name' => 'Ada']), ['profiles' => ['bio' => 'x']]), 'needs a HasOne, MorphOne or BelongsTo'],
    'a missing relation' => [fn () => Form::make('/m')->schema([Section::make('P')->relationship('nothing')->schema([TextInput::make('bio')])])->saveRelationships(CrMember::query()->create(['name' => 'Ada']), ['nothing' => ['bio' => 'x']]), 'names a relation that does not exist'],
    'a nested relationship' => [fn () => Section::make('A')->relationship('team')->schema([Fieldset::make('B')->relationship('profile')->schema([TextInput::make('bio')])]), 'sits inside one with relationship'],
    'a repeater inside' => [fn () => Section::make('A')->relationship('team')->schema([Repeater::make('rows')->schema([TextInput::make('x')])]), 'Its items are their own state'],
    'the form itself' => [fn () => Form::make('/m')->relationship('team'), 'the page\'s submit root'],
]);

// ---------------------------------------------------------------------------
// A resource page, which owns its write, fills and saves them for the app
// ---------------------------------------------------------------------------

class CrMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string'], 'team' => ['array'], 'team.name' => ['required', 'string']];
    }
}

class CrMemberResource extends Resource
{
    protected static ?string $model = CrMember::class;

    protected static ?string $storeRequest = CrMemberRequest::class;

    protected static ?string $updateRequest = CrMemberRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name'),
            Section::make('Team')->relationship('team')->schema([TextInput::make('name')->label('Team name')]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(CrMember::query())->columns([TextColumn::make('name')]);
    }
}

it('fills a resource edit form\'s relation container from the record', function (): void {
    CrMemberResource::routes('cr-members');
    $member = CrMember::query()->create(['name' => 'Ada', 'cr_team_id' => CrTeam::query()->create(['name' => 'Platform'])->getKey()]);

    $form = $this->get("/cr-members/{$member->getKey()}/edit", ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])
        ->assertOk()
        ->json('props.envelope.schema.children.1');

    expect($form['children'][1]['children'][0]['props'])->toMatchArray(['name' => 'team.name', 'default' => 'Platform']);
});

it('saves a resource\'s relation container after the record, keeping its state off the record', function (): void {
    CrMemberResource::routes('cr-members');
    $team = CrTeam::query()->create(['name' => 'Platform']);
    $member = CrMember::query()->create(['name' => 'Ada', 'cr_team_id' => $team->getKey()]);

    $this->put("/cr-members/{$member->getKey()}", ['name' => 'Ada L.', 'team' => ['name' => 'Core']])->assertRedirect();

    expect($member->fresh()->name)->toBe('Ada L.')
        ->and($team->fresh()->name)->toBe('Core');
});

it('creates a resource record and then its BelongsTo record, the parent carrying it', function (): void {
    CrMemberResource::routes('cr-members');

    $this->post('/cr-members', ['name' => 'Grace', 'team' => ['name' => 'Compilers']])->assertRedirect();

    $member = CrMember::query()->where('name', 'Grace')->sole();

    expect($member->team?->name)->toBe('Compilers');
});
