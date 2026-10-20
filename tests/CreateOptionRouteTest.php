<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Results\CreatedOption;
use Oriel\Oriel\Results\OptionResult;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

// createOptionUsing() on a resource form: the resource's create-option route validates the modal
// with its fields' rules, asks the related model's create policy, creates the option and flashes
// it to the select that asked.

class CoTeam extends Model
{
    protected $table = 'co_teams';

    protected $guarded = [];

    public $timestamps = false;
}

class CoUser extends Model
{
    protected $table = 'co_users';

    protected $guarded = [];

    public $timestamps = false;

    /** @return BelongsTo<CoTeam, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(CoTeam::class, 'team_id');
    }
}

class CoTeamPolicy
{
    public static bool $allows = true;

    public function create(?object $user): bool
    {
        return self::$allows;
    }
}

class CoUserResource extends Resource
{
    protected static ?string $model = CoUser::class;

    protected static ?string $slug = 'co-users';

    public static function form(Form $form): Form
    {
        $teamForm = [TextInput::make('name')->required()->maxLength(20)];

        return $form->schema([
            Select::make('team_id')->relationship('team', 'name')->createOptionForm($teamForm),
            Select::make('closure_team')->options(fn (): array => CoTeam::query()->pluck('name', 'id')->all())
                ->createOptionForm($teamForm)
                ->createOptionUsing(fn (array $data): int => CoTeam::query()->create(['name' => strtoupper($data['name'])])->getKey()),
            Select::make('hidden_team')->relationship('team', 'name')->createOptionForm($teamForm)->hidden(),
            Select::make('own_url')->relationship('team', 'name')->createOptionForm($teamForm)->createOptionUrl('/teams'),
        ]);
    }

    /** @return array<string, class-string> */
    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }

    public static function table(Table $table): Table
    {
        return $table->query(CoUser::query())->columns([TextColumn::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('co_teams', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Schema::create('co_users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->foreignId('team_id')->nullable();
    });

    CoTeamPolicy::$allows = true;
    Gate::policy(CoTeam::class, CoTeamPolicy::class);

    CoUserResource::routes();
});

afterEach(function (): void {
    Schema::dropIfExists('co_users');
    Schema::dropIfExists('co_teams');
});

function coPost(string $field, array $data): TestResponse
{
    return test()->post("/co-users/options/{$field}", [...$data, OptionResult::TOKEN_KEY => 'tok-abcdef12']);
}

it('creates a relationship select\'s option through the relation\'s model and flashes it to the select', function (): void {
    coPost('team_id', ['name' => 'Platform'])->assertRedirect();

    $team = CoTeam::query()->sole();

    expect($team->name)->toBe('Platform')
        ->and(CreatedOption::flashed())->toBe([['token' => 'tok-abcdef12', 'value' => $team->getKey(), 'label' => 'Platform']]);
});

it('creates through createOptionUsing(), labelled from the select\'s own options', function (): void {
    coPost('closure_team', ['name' => 'design'])->assertRedirect();

    expect(CreatedOption::flashed()[0]['label'])->toBe('DESIGN')
        ->and(CoTeam::query()->sole()->name)->toBe('DESIGN');
});

it('validates the modal with its fields\' rules and creates nothing on a failure', function (): void {
    coPost('team_id', ['name' => str_repeat('x', 21)])->assertSessionHasErrors('name');
    coPost('team_id', [])->assertSessionHasErrors('name');

    expect(CoTeam::query()->count())->toBe(0);
});

it('refuses a reader the related model\'s create policy refuses, and creates nothing', function (): void {
    CoTeamPolicy::$allows = false;

    coPost('team_id', ['name' => 'Platform'])->assertForbidden();

    expect(CoTeam::query()->count())->toBe(0);
});

it('answers a hidden select, a select with its own url and an unknown field with 404', function (string $field): void {
    coPost($field, ['name' => 'Platform'])->assertNotFound();

    expect(CoTeam::query()->count())->toBe(0);
})->with(['hidden_team', 'own_url', 'nope']);

it('points the select at the route when the resource prepares its form, and leaves its own url alone', function (): void {
    $form = CoUserResource::requestForm();
    $selects = collect($form->toNode()['children'])->keyBy(fn (array $node): string => $node['props']['name']);

    expect($selects['team_id']['props']['createOption']['url'])->toBe('/co-users/options/team_id')
        ->and($selects['closure_team']['props']['createOption']['url'])->toBe('/co-users/options/closure_team')
        ->and($selects['own_url']['props']['createOption']['url'])->toBe('/teams');
});

it('refuses createOptionUsing() outside a resource form, and beside createOptionUrl()', function (): void {
    $select = fn (): Select => Select::make('team')->options([])->createOptionForm([TextInput::make('name')])->createOptionUsing(fn (): int => 1);

    expect(fn () => $select()->toNode())
        ->toThrow(InvalidArgumentException::class, 'The select "team" declares createOptionUsing() outside a resource form; the closure needs the resource\'s create-option route to serve it, or use createOptionUrl() with your own route.')
        ->and(fn () => $select()->createOptionUrl('/teams')->toNode())
        ->toThrow(InvalidArgumentException::class, 'The select "team" declares both createOptionUsing() and createOptionUrl(). The url\'s route creates the option, so the closure would never run. Drop one.')
        // Positive control: the route's url is what it needs.
        ->and($select()->routeCreateOptionsTo('/co-users/options/team')->toNode()['props']['createOption']['url'])->toBe('/co-users/options/team');
});

it('answers a live field\'s precognitive check without creating anything', function (): void {
    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'name', 'Accept' => 'application/json'];

    test()->postJson('/co-users/options/team_id', ['name' => str_repeat('x', 21)], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
    test()->postJson('/co-users/options/team_id', ['name' => 'Platform'], $headers)->assertNoContent()->assertHeader('Precognition-Success', 'true');

    expect(CoTeam::query()->count())->toBe(0);
});
