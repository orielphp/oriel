<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\FusedGroup;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Support\FormState;

// v5's container relationship() on the app-called save seam. The container's fields are one
// record's, reached through a HasOne, a MorphOne or a BelongsTo of the form's record; the form
// fills them from that record and saves them back when the application (or a resource page)
// asks.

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

    /** @return BelongsTo<CrMember, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrMember::class, 'lead_id');
    }

    /** @return HasMany<CrMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(CrMember::class, 'cr_team_id');
    }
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

it('reads the record a save created as the relation\'s record, so a second save updates it rather than creating another', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);
    $form = Form::make('/m')->schema([Fieldset::make('Profile')->relationship('profile')->schema([TextInput::make('bio')])]);

    $form->saveRelationships($member, ['profile' => ['bio' => 'Engines']]);
    $form->saveRelationships($member, ['profile' => ['bio' => 'Looms']]);

    expect($member->profiles()->pluck('bio')->all())->toBe(['Looms']);
});

it('creates a HasOne record through a fused group, whose members are one related record\'s', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);
    $form = Form::make('/m')->schema([
        FusedGroup::make([TextInput::make('bio')->label('Bio')])->label('Profile')->relationship('profile'),
    ]);

    $name = $form->toNode()['children'][0]['children'][0]['props']['name'];

    $form->saveRelationships($member, ['profile' => ['bio' => 'Engines']]);

    expect($member->fresh()->profile->bio)->toBe('Engines')
        ->and($name)->toBe('profile.bio');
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

    // Clearing a BelongsTo dissociates: the member leaves the team, and the team and its other
    // member stay.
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

it('reshapes the fill, the create and the update through the three hooks, each on its own path', function (): void {
    $calls = [];
    $team = function () use (&$calls): Section {
        return Section::make('Team')
            ->relationship('team')
            ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => [...$data, 'name' => strtoupper((string) $data['name'])])
            ->mutateRelationshipDataBeforeCreateUsing(function (array $data) use (&$calls): array {
                $calls[] = 'create';

                return [...$data, 'name' => $data['name'].' (new)'];
            })
            ->mutateRelationshipDataBeforeSaveUsing(function (array $data) use (&$calls): array {
                $calls[] = 'save';

                return [...$data, 'name' => $data['name'].' (saved)'];
            })
            ->schema([TextInput::make('name')]);
    };

    $member = CrMember::query()->create(['name' => 'Ada']);
    Form::make('/m')->schema([$team()])->saveRelationships($member, ['team' => ['name' => 'Platform']]);

    expect(CrTeam::query()->sole()->name)->toBe('Platform (new)')
        ->and($calls)->toBe(['create']);

    Form::make('/m')->schema([$team()])->saveRelationships($member->fresh(), ['team' => ['name' => 'Core']]);

    $filled = Form::make('/m')->schema([$team()])->fillRelationships($member->fresh())->toNode();

    expect(CrTeam::query()->sole()->name)->toBe('Core (saved)')
        ->and($calls)->toBe(['create', 'save'])
        ->and($filled['children'][0]['children'][0]['props']['default'])->toBe('CORE (SAVED)');
});

it('writes a key the hook adds although no field draws it, and hands the hook the parent as its record', function (): void {
    Schema::table('cr_teams', function (Blueprint $table): void {
        $table->string('slug')->nullable();
    });
    $member = CrMember::query()->create(['name' => 'Ada']);
    $seen = null;

    Form::make('/m')->schema([
        Section::make('Team')
            ->relationship('team')
            ->mutateRelationshipDataBeforeCreateUsing(function (array $data, Model $record) use (&$seen): array {
                $seen = $record;

                return [...$data, 'slug' => 'platform'];
            })
            ->schema([TextInput::make('name')]),
    ])->saveRelationships($member, ['team' => ['name' => 'Platform', 'slug' => 'forged']]);

    // The posted slug no field draws is dropped; the hook's own slug is written.
    expect(CrTeam::query()->sole()->only(['name', 'slug']))->toBe(['name' => 'Platform', 'slug' => 'platform'])
        ->and($seen?->is($member))->toBeTrue();
});

it('runs the hooks of every container sharing a relation, in order', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);

    Form::make('/m')->schema([
        Section::make('Team')->relationship('team')
            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => [...$data, 'name' => $data['name'].' one'])
            ->schema([TextInput::make('name')]),
        Fieldset::make('More')->relationship('team')
            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => [...$data, 'name' => $data['name'].' two'])
            ->schema([TextInput::make('name')]),
    ])->saveRelationships($member, ['team' => ['name' => 'Platform']]);

    expect(CrTeam::query()->sole()->name)->toBe('Platform one two');
});

it('refuses a hook that returns something other than the data array, and writes nothing', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);

    expect(fn () => Form::make('/m')->schema([
        Section::make('Team')->relationship('team')
            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): ?array => null)
            ->schema([TextInput::make('name')]),
    ])->saveRelationships($member, ['team' => ['name' => 'Platform']]))
        ->toThrow(InvalidArgumentException::class, 'The mutateRelationshipDataBeforeCreateUsing() closure on Section must return the data array; it returned null.');

    expect(CrTeam::query()->count())->toBe(0);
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

it('reads a relation container\'s record once per request, however many passes ask for it', function (): void {
    CrMemberResource::routes('cr-members');
    $member = CrMember::query()->create(['name' => 'Ada', 'cr_team_id' => CrTeam::query()->create(['name' => 'Platform'])->getKey()]);
    $reads = ['cr_teams' => 0];

    DB::listen(function (QueryExecuted $query) use (&$reads): void {
        foreach (array_keys($reads) as $table) {
            if (str_contains($query->sql, "from \"{$table}\"")) {
                $reads[$table]++;
            }
        }
    });

    $this->get("/cr-members/{$member->getKey()}/edit", ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();

    expect($reads)->toBe(['cr_teams' => 1]);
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

it('lets a hidden container neither decide nor delete: the first VISIBLE one decides (v5 :83-85)', function (): void {
    Schema::table('cr_profiles', function (Blueprint $table): void {
        $table->string('nick')->nullable();
    });

    $form = fn (): Form => Form::make('/m')->schema([
        Select::make('advanced')->options(['yes' => 'Yes', 'no' => 'No']),
        Section::make('Bio')
            ->relationship('profile', fn (?array $state): bool => filled($state['bio'] ?? null))
            ->visible(fn (Get $get): bool => $get('advanced') === 'yes')
            ->schema([TextInput::make('bio')]),
        Section::make('Nick')->relationship('profile')->schema([TextInput::make('nick')]),
    ]);

    $member = CrMember::query()->create(['name' => 'Ada']);
    $member->profile()->create(['bio' => 'Keep me']);

    $form()->saveRelationships($member, ['advanced' => 'no', 'profile' => ['nick' => 'new']]);

    expect(CrProfile::query()->sole()->only(['bio', 'nick']))->toBe(['bio' => 'Keep me', 'nick' => 'new']);

    // Positive control: shown, the same first container's false condition deletes the member's own
    // record, as v5's does.
    $form()->saveRelationships($member, ['advanced' => 'yes', 'profile' => ['bio' => '', 'nick' => 'x']]);

    expect(CrProfile::query()->count())->toBe(0);
});

it('writes only the fields its visible containers draw, whatever else the validated state carries', function (): void {
    Schema::table('cr_teams', function (Blueprint $table): void {
        $table->string('secret')->default('orig');
        $table->string('slug')->default('orig');
    });

    $team = CrTeam::query()->create(['name' => 'Platform']);
    $member = CrMember::query()->create(['name' => 'Ada', 'cr_team_id' => $team->getKey()]);

    Form::make('/m')->schema([
        Section::make('Team')->relationship('team')->schema([
            TextInput::make('name'),
            TextInput::make('slug')->hidden(),
        ]),
    ])->saveRelationships($member, ['team' => ['name' => 'Core', 'secret' => 'PWNED', 'slug' => 'forged']]);

    expect($team->fresh()->only(['name', 'secret', 'slug']))->toBe(['name' => 'Core', 'secret' => 'orig', 'slug' => 'orig']);
});

it('resolves a relationship select inside the container against the related model, as v5 gives the child schema its model', function (): void {
    Schema::table('cr_teams', function (Blueprint $table): void {
        $table->foreignId('lead_id')->nullable();
    });

    CrMember::query()->create(['name' => 'Grace']);

    $node = Form::make('/m')->schema([
        Section::make('Team')->relationship('team')->schema([Select::make('lead_id')->relationship('lead', 'name')]),
    ])->model(CrMember::class)->toNode();

    expect(json_encode($node))->toContain('Grace');
});

it('names the fields in a relation Section\'s other slots under the relation too, in either order', function (): void {
    $after = Section::make('Team')->relationship('team')->schema([TextInput::make('name')])->footer([TextInput::make('code')]);
    $before = Section::make('Team')->footer([TextInput::make('code')])->schema([TextInput::make('name')])->relationship('team');

    expect(crNames($after->toNode()))->toContain('team.code')->not->toContain('code')
        ->and(crNames($before->toNode()))->toContain('team.code')->not->toContain('code');
});

it('leaves an action\'s modal fields inside the container to the action, which posts them to its own endpoint', function (): void {
    $node = Section::make('Team')->relationship('team')->schema([
        TextInput::make('name'),
        Action::make('Flag')->action('/teams/flag')->schema([TextInput::make('reason')]),
    ])->toNode();

    expect(crNames($node))->toContain('team.name')->toContain('reason')->not->toContain('team.reason');
});

it('refuses a relation named after one of the model\'s own methods before anything calls it', function (): void {
    $member = CrMember::query()->create(['name' => 'Ada']);

    expect(fn () => Section::make('X')->relationship('delete'))->toThrow(LogicException::class, "relationship('delete') names a method every model has");

    expect($member->fresh())->not->toBeNull();
});

// v5 nests an author's dotted name under the container's state path whatever it starts with, so
// a name starting with the relation must not read as already prefixed when schema() comes after
// relationship().
it('names an author-dotted field the same whichever of relationship() and schema() came last', function (): void {
    $schemaFirst = Section::make('Team')->schema([TextInput::make('team.x')])->relationship('team');
    $relationFirst = Section::make('Team')->relationship('team')->schema([TextInput::make('team.x')]);
    $renamed = Section::make('Team')->relationship('team')->schema([TextInput::make('team.x')])->relationship('crew');

    expect(crNames($schemaFirst->toNode()))->toBe(['team.team.x'])
        ->and(crNames($relationFirst->toNode()))->toBe(['team.team.x'])
        ->and(crNames($renamed->toNode()))->toBe(['crew.team.x']);
});

class CrTeamResource extends Resource
{
    protected static ?string $model = CrTeam::class;

    protected static ?string $slug = 'cr-teams';

    protected static ?string $storeRequest = CrTeamMemberRequest::class;

    protected static ?string $updateRequest = CrTeamMemberRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }

    public static function table(Table $table): Table
    {
        return $table->query(CrTeam::query())->columns([TextColumn::make('name')]);
    }
}

class CrTeamMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['required', 'string'], 'profile.bio' => ['nullable', 'string']];
    }
}

class CrMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $storeRequest = CrTeamMemberRequest::class;

    protected static ?string $updateRequest = CrTeamMemberRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name'),
            Section::make('Profile')->relationship('profile')->schema([TextInput::make('bio')]),
        ]);
    }
}

// A relation manager's create and edit are v5's CreateAction and EditAction over the manager's
// form(), and v5 saves that schema's relationships, so the manager's routes fill and save them.
it('creates, prefills and updates a relation container through a relation manager\'s form()', function (): void {
    CrTeamResource::routes('cr-teams');
    CrMembersRelationManager::routes(CrTeamResource::class);
    $team = CrTeam::query()->create(['name' => 'Platform']);

    $this->post("/cr-teams/{$team->getKey()}/members", ['name' => 'Olga', 'profile' => ['bio' => 'Hello']])->assertRedirect();

    $member = CrMember::query()->where('name', 'Olga')->sole();

    expect($member->cr_team_id)->toBe($team->getKey())
        ->and(CrProfile::query()->where('cr_member_id', $member->getKey())->sole()->bio)->toBe('Hello');

    $this->getJson("/cr-teams/{$team->getKey()}/members/{$member->getKey()}")
        ->assertOk()
        ->assertJsonFragment(['profile.bio' => 'Hello']);

    $this->put("/cr-teams/{$team->getKey()}/members/{$member->getKey()}", ['name' => 'Olga R.', 'profile' => ['bio' => 'Renamed']])->assertRedirect();

    expect($member->fresh()->name)->toBe('Olga R.')
        ->and(CrProfile::query()->sole()->bio)->toBe('Renamed');
});

class CrNameOnlyMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $storeRequest = CrTeamMemberRequest::class;

    protected static ?string $updateRequest = CrTeamMemberRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }
}

// A relation manager's store and update save only the relation containers its form() declares,
// so a modal drawing a container form() never declares would have its fields validated and
// written nowhere. Refused at build time, since the reader would otherwise be told the save
// succeeded.
it('refuses a modal posting to a relation manager a relation container its form() never declares', function (): void {
    CrTeamResource::routes('cr-teams');
    CrNameOnlyMembersRelationManager::routes(CrTeamResource::class);
    $team = CrTeam::query()->create(['name' => 'Platform']);

    $modal = Action::make('New member')
        ->action(CrNameOnlyMembersRelationManager::getUrl(CrTeamResource::class, 'store', $team))
        ->schema([
            TextInput::make('name'),
            Section::make('Profile')->relationship('profile')->schema([TextInput::make('bio')]),
        ]);

    expect(fn () => $modal->toNode())->toThrow(
        LogicException::class,
        'This modal posts profile.bio to CrNameOnlyMembersRelationManager\'s store route, which does not save it, so it would be written nowhere. The store and update routes save the relation fields CrNameOnlyMembersRelationManager::form() declares; declare it there, or post the modal to your own route and save it with Form::saveRelationships().',
    );
});

it('refuses an edit modal drawing a field inside a declared relation container that form() does not draw', function (): void {
    CrTeamResource::routes('cr-teams');
    CrMembersRelationManager::routes(CrTeamResource::class);
    $team = CrTeam::query()->create(['name' => 'Platform']);

    $modal = Action::make('Edit')
        ->action(CrMembersRelationManager::getUrl(CrTeamResource::class, 'update', $team))
        ->method('put')
        ->schema([
            Section::make('Profile')->relationship('profile')->schema([TextInput::make('bio'), TextInput::make('pronouns')]),
        ]);

    expect(fn () => $modal->toNode())->toThrow(LogicException::class, 'This modal posts profile.pronouns to CrMembersRelationManager\'s update route');
});

// The associate route saves the chosen record's key and nothing else, so a
// relation container there is written nowhere even when form() declares it.
it('refuses a relation container on a modal posting to one of the manager\'s other routes', function (): void {
    CrTeamResource::routes('cr-teams');
    CrMembersRelationManager::routes(CrTeamResource::class);
    $team = CrTeam::query()->create(['name' => 'Platform']);

    $modal = Action::make('Associate')
        ->action(CrMembersRelationManager::getUrl(CrTeamResource::class, 'associate', $team))
        ->schema([Section::make('Profile')->relationship('profile')->schema([TextInput::make('bio')])]);

    expect(fn () => $modal->toNode())->toThrow(LogicException::class, 'This modal posts profile.bio to CrMembersRelationManager\'s associate route, which does not save it');
});

// Positive controls: the same container declared by form(), and the same undeclared container
// posted to the application's own route, which saves it through the app-called seam, both draw.
it('draws a modal whose relation fields its manager\'s form() declares, and one posting to the application\'s own route', function (): void {
    CrTeamResource::routes('cr-teams');
    CrMembersRelationManager::routes(CrTeamResource::class);
    $team = CrTeam::query()->create(['name' => 'Platform']);
    $container = fn () => Section::make('Profile')->relationship('profile')->schema([TextInput::make('bio')]);

    $declared = Action::make('New member')
        ->action(CrMembersRelationManager::getUrl(CrTeamResource::class, 'store', $team))
        ->schema([TextInput::make('name'), $container()])
        ->toNode();
    Route::post('/my-members', fn () => null);
    $ownRoute = Action::make('New member')->action('/my-members')->schema([$container()])->toNode();

    expect($declared['children'][1]['children'][0]['props']['name'])->toBe('profile.bio')
        ->and($ownRoute['children'][0]['children'][0]['props']['name'])->toBe('profile.bio');
});

class CrOperationMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $storeRequest = CrTeamMemberRequest::class;

    protected static ?string $updateRequest = CrTeamMemberRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name'),
            Section::make('Profile')->relationship('profile')->visibleOn('create')->schema([TextInput::make('bio')]),
        ]);
    }
}

// v5's CreateAction and EditAction build their schema for create and edit, so the routes build
// form() under the operation they perform: a container shown only on create is saved by the
// store route rather than hidden and written nowhere.
it('saves a relation container its manager\'s form() shows only for the operation the route performs', function (): void {
    CrTeamResource::routes('cr-teams');
    CrOperationMembersRelationManager::routes(CrTeamResource::class);
    $team = CrTeam::query()->create(['name' => 'Platform']);

    $this->post("/cr-teams/{$team->getKey()}/members", ['name' => 'Olga', 'profile' => ['bio' => 'Hello']])->assertRedirect();

    $member = CrMember::query()->where('name', 'Olga')->sole();

    expect(CrProfile::query()->where('cr_member_id', $member->getKey())->value('bio'))->toBe('Hello');

    // On update the same container is hidden, so nothing is written through it.
    $this->put("/cr-teams/{$team->getKey()}/members/{$member->getKey()}", ['name' => 'Olga R.', 'profile' => ['bio' => 'Renamed']])->assertRedirect();

    expect($member->fresh()->name)->toBe('Olga R.')
        ->and(CrProfile::query()->where('cr_member_id', $member->getKey())->value('bio'))->toBe('Hello');
});

class CrSharedSchemaMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $storeRequest = CrTeamMemberRequest::class;

    protected static ?string $updateRequest = CrTeamMemberRequest::class;

    /** @return list<Component> */
    public static function fields(): array
    {
        return [
            TextInput::make('name'),
            Section::make('Profile')->relationship('profile')->hiddenOn('create')->schema([TextInput::make('bio')]),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public function form(Form $form): Form
    {
        return $form->schema(static::fields());
    }
}

// A container form() hides on create is not saved by the store route, while a modal with no
// operation still draws it, so the refusal judges form() under the route's operation or the save
// would be silent.
it('refuses a store modal drawing a container its manager\'s form() hides on create', function (): void {
    CrTeamResource::routes('cr-teams');
    CrSharedSchemaMembersRelationManager::routes(CrTeamResource::class);
    $team = CrTeam::query()->create(['name' => 'Platform']);

    $store = Action::make('New member')->action(CrSharedSchemaMembersRelationManager::getUrl(CrTeamResource::class, 'store', $team))->schema(CrSharedSchemaMembersRelationManager::fields());
    $update = Action::make('Edit')->action(CrSharedSchemaMembersRelationManager::getUrl(CrTeamResource::class, 'update', $team))->method('put')->schema(CrSharedSchemaMembersRelationManager::fields());

    expect(fn () => $store->toNode())->toThrow(LogicException::class, 'This modal posts profile.bio to CrSharedSchemaMembersRelationManager\'s store route, which does not save it')
        ->and($update->toNode()['children'][1]['children'][0]['props']['name'])->toBe('profile.bio');
});
