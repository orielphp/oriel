<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Resources\AuthorizeResourceAccess;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The resource gate takes its resource as a middleware parameter as well as from the route's
 * "resource" default, so an application's own route beside a resource needs one call, and a
 * route group can carry it (a group cannot carry defaults).
 */
class GpProject extends Model
{
    protected $table = 'gp_projects';

    protected $guarded = [];

    public $timestamps = false;
}

class GpOther extends Model
{
    protected $table = 'gp_others';

    protected $guarded = [];

    public $timestamps = false;
}

class GpPolicy
{
    public static bool $allows = true;

    public function viewAny(?object $user): bool
    {
        return static::$allows;
    }
}

class GpProjectResource extends Resource
{
    protected static ?string $model = GpProject::class;

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }
}

class GpOtherResource extends GpProjectResource
{
    protected static ?string $model = GpOther::class;
}

function gpGate(string $resource = GpProjectResource::class): string
{
    return AuthorizeResourceAccess::class.':'.$resource;
}

beforeEach(function (): void {
    Gate::policy(GpProject::class, GpPolicy::class);
    GpPolicy::$allows = false;
});

it('refuses the route its parameter names and lets it through when viewAny allows', function (): void {
    Route::get('/gp-upload', static fn (): string => 'ok')->middleware(gpGate());

    $this->get('/gp-upload')->assertForbidden();

    GpPolicy::$allows = true;

    $this->get('/gp-upload')->assertOk()->assertSee('ok');
});

it('leaves a route that carries no gate open, which the resource\'s canAccess does not cover', function (): void {
    Route::get('/gp-ungated', static fn (): string => 'ok');

    $this->get('/gp-ungated')->assertOk();
});

it('gates a whole route group through the parameter', function (): void {
    Route::middleware([gpGate()])->group(static function (): void {
        Route::get('/gp-one', static fn (): string => 'one');
        Route::post('/gp-two', static fn (): string => 'two');
    });

    $this->get('/gp-one')->assertForbidden();
    $this->post('/gp-two')->assertForbidden();

    GpPolicy::$allows = true;

    $this->get('/gp-one')->assertOk();
    $this->post('/gp-two')->assertOk();
});

it('keeps the two call form working unchanged', function (): void {
    Route::get('/gp-old', static fn (): string => 'ok')->middleware(AuthorizeResourceAccess::class)->defaults('resource', GpProjectResource::class);

    $this->get('/gp-old')->assertForbidden();

    GpPolicy::$allows = true;

    $this->get('/gp-old')->assertOk();
});

it('accepts a parameter and a default that name the same resource', function (): void {
    Route::get('/gp-both', static fn (): string => 'ok')->middleware(gpGate())->defaults('resource', GpProjectResource::class);

    $this->get('/gp-both')->assertForbidden();

    GpPolicy::$allows = true;

    $this->get('/gp-both')->assertOk();
});

it('refuses loudly at request time when the parameter and the default name two resources', function (): void {
    GpPolicy::$allows = true;
    Route::get('/gp-clash', static fn (): string => 'ok')->name('gp.clash')->middleware(gpGate())->defaults('resource', GpOtherResource::class);
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/gp-clash'))
        ->toThrow(LogicException::class, 'gp.clash')
        ->and(fn () => $this->get('/gp-clash'))->toThrow(LogicException::class, GpOtherResource::class);
});

it('names the route when the parameter is not a resource class', function (string $parameter): void {
    Route::get('/gp-bad', static fn (): string => 'ok')->name('gp.bad')->middleware(AuthorizeResourceAccess::class.':'.$parameter);
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/gp-bad'))->toThrow(InvalidArgumentException::class, 'gp.bad');
})->with(['a model' => GpProject::class, 'a missing class' => 'App\\Nothing\\Here', 'a word' => 'projects']);

it('names the route when it carries neither a parameter nor a resource default', function (): void {
    Route::get('/gp-none', static fn (): string => 'ok')->name('gp.none')->middleware(AuthorizeResourceAccess::class);
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/gp-none'))->toThrow(LogicException::class, 'gp.none');
});

it('survives route:cache, whose file writes the class name\'s backslashes out and back', function (): void {
    Route::get('/gp-cached', static fn (): string => 'ok')->middleware(gpGate());

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $route->prepareForSerialization();
    }

    $cached = eval('return '.var_export(Route::getRoutes()->compile(), true).';');
    app('router')->setCompiledRoutes($cached);

    expect(Route::getRoutes())->toBeInstanceOf(CompiledRouteCollection::class);

    $this->get('/gp-cached')->assertForbidden();

    GpPolicy::$allows = true;

    $this->get('/gp-cached')->assertOk();
});
