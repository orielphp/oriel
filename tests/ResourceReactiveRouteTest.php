<?php

declare(strict_types=1);

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * The re-evaluation endpoint on a Resource's own pages.
 *
 * `Page::route()` pairs a page's GET with the POST its reactive forms send state to, and documents
 * that pairing as a security decision. `Page::prepareReactiveForms()` derives the endpoint from
 * the request URL by string arithmetic and never asks whether it is routed, so
 * `Resource::routes()` must register the same pairing, or a Resource create or edit form carrying
 * any reactive trigger advertises a URL that 404s on the first interaction.
 */
class ReactiveRouteProject extends Model
{
    protected $table = 'reactive_route_projects';

    protected $guarded = [];

    public $timestamps = false;
}

class ReactiveRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['kind' => ['required']];
    }
}

class ReactiveRouteResource extends Resource
{
    protected static ?string $model = ReactiveRouteProject::class;

    protected static ?string $storeRequest = ReactiveRouteRequest::class;

    protected static ?string $updateRequest = ReactiveRouteRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Select::make('kind')
                ->options(['a' => 'A', 'b' => 'B'])
                ->live(),
            Select::make('tags')->options(['x' => 'X', 'y' => 'Y'])->multiple(),
            TextInput::make('detail')
                ->visible(static fn ($get): bool => $get('kind') === 'a'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(ReactiveRouteProject::query())
            ->columns([TextColumn::make('name')]);
    }
}

/** A resource whose form carries no reactive trigger at all. */
class InertRouteResource extends ReactiveRouteResource
{
    public static function form(Form $form): Form
    {
        return $form->schema([TextInput::make('name')]);
    }
}

beforeEach(function (): void {
    Schema::create('reactive_route_projects', function (Blueprint $t): void {
        $t->id();
        $t->string('name')->nullable();
        $t->string('kind')->nullable();
    });
});

/**
 * The behaviour under test is what the client does with the URL it was handed, so these assert the
 * request reaching a real route, not only that the envelope carries a string.
 */
it('registers the re-evaluation endpoint beside a resource create page', function (): void {
    ReactiveRouteResource::routes('reactive-projects');

    $envelope = $this
        ->get('/reactive-projects/create', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])
        ->assertOk()
        ->json('props.envelope');

    $advertised = json_decode(
        json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        associative: true,
        flags: JSON_THROW_ON_ERROR,
    );

    $url = $advertised['schema']['children'][1]['props']['reactive'] ?? null;

    expect($url)->toBeString()->toContain(Page::REACTIVE_SEGMENT);

    // The advertised URL resolves, and re-evaluation actually runs: `detail`
    // is hidden at kind=b and revealed at kind=a.
    $path = parse_url($url, PHP_URL_PATH);

    $reevaluated = $this->post($path, [
        Page::REACTIVE_KEY => ['state' => ['kind' => 'a'], 'updated' => 'kind', Page::REACTIVE_FORM_KEY => $advertised['schema']['children'][1]['props']['action']],
    ], ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']);

    $reevaluated->assertOk();

    expect(json_encode($reevaluated->json('props.envelope'), JSON_THROW_ON_ERROR))
        ->toContain('detail');
});

it('registers the re-evaluation endpoint beside a resource edit page', function (): void {
    ReactiveRouteResource::routes('reactive-projects');

    $record = ReactiveRouteProject::create(['name' => 'one', 'kind' => 'b']);

    $envelope = $this
        ->get("/reactive-projects/{$record->getKey()}/edit", ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])
        ->assertOk()
        ->json('props.envelope');

    $url = json_decode(
        json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        associative: true,
        flags: JSON_THROW_ON_ERROR,
    )['schema']['children'][1]['props']['reactive'] ?? null;

    expect($url)->toBeString();

    $this->post(parse_url($url, PHP_URL_PATH), [
        Page::REACTIVE_KEY => ['state' => ['kind' => 'a'], 'updated' => 'kind', Page::REACTIVE_FORM_KEY => $envelope['schema']['children'][1]['props']['action']],
    ], ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk();
});

function postReactiveState(object $test, array $state, string $updated, array $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']): TestResponse
{
    ReactiveRouteResource::routes('reactive-projects');

    $envelope = $test->get('/reactive-projects/create', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.envelope');
    $form = $envelope['schema']['children'][1]['props'];

    return $test->post(parse_url($form['reactive'], PHP_URL_PATH), [
        Page::REACTIVE_KEY => ['state' => $state, 'updated' => $updated, Page::REACTIVE_FORM_KEY => $form['action']],
    ], $headers);
}

it('answers 422 for a list posted to a single select, and still takes one for a multiple select', function (): void {
    postReactiveState($this, ['kind' => ['a', 'b']], 'kind', ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('kind');
    postReactiveState($this, ['kind' => ['a', 'b']], 'kind')->assertRedirect()->assertSessionHasErrors('kind');
    postReactiveState($this, ['tags' => ['x', 'y']], 'tags')->assertOk();
});

/**
 * The positive control the doctrine asks for: the pairing must not fire where
 * there is nothing to re-evaluate, or "the route exists" would pass by
 * registering an endpoint for every page unconditionally.
 */
it('does not mark a form reactive when no field carries a trigger', function (): void {
    InertRouteResource::routes('inert-projects');

    $envelope = $this
        ->get('/inert-projects/create', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])
        ->assertOk()
        ->json('props.envelope');

    expect(json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))
        ->not->toContain(Page::REACTIVE_SEGMENT);
});

it('refuses at serialization when a reactive form has no routed endpoint', function (): void {
    // The resource's own routes exist (the create page needs its named store route to build the
    // form's action), and this page is registered by hand at a second URI without the paired POST,
    // the shape any registration path could introduce.
    ReactiveRouteResource::routes('reactive-projects');

    Route::get('/unpaired', CreateRecord::class)
        ->defaults('resource', ReactiveRouteResource::class);

    $this->withoutExceptionHandling()
        ->get('/unpaired', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']);
})->throws(RuntimeException::class, Page::REACTIVE_SEGMENT);
