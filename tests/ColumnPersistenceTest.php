<?php

declare(strict_types=1);

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

final class CpStore
{
    /** @var array<string, mixed>|null */
    public static ?array $stored = null;

    /** @var list<array<string, mixed>> */
    public static array $saved = [];
}

function cpTable(string $id = 'members'): Table
{
    return Table::make($id)
        ->columns([
            TextColumn::make('name'),
            TextColumn::make('email')->toggleable(),
            TextColumn::make('plan')->toggleable(),
        ])
        ->reorderableColumns()
        ->persistColumnsUsing(
            fn (): ?array => CpStore::$stored,
            function (array $columns): void {
                CpStore::$saved[] = $columns;
            },
        )
        ->records([['_key' => '1', 'name' => 'Ada', 'email' => 'ada@example.com', 'plan' => 'Pro']]);
}

class CpPage extends Page
{
    protected function content(): array
    {
        return [Section::make('Members')->schema([cpTable()])];
    }
}

class CpPlainPage extends Page
{
    protected function content(): array
    {
        return [cpTable()];
    }
}

class CpRegionPage extends Page
{
    protected function content(): array
    {
        return [Region::make('crew')];
    }

    protected function regions(): array
    {
        return ['crew' => fn (): array => [cpTable()->queryStringIdentifier('crew')]];
    }
}

class CpTwinPage extends Page
{
    protected function content(): array
    {
        return [cpTable(), cpTable()];
    }
}

beforeEach(function (): void {
    CpStore::$stored = null;
    CpStore::$saved = [];

    Page::route('cp', CpPage::class)->name('cp');
    Page::route('cp-twin', CpTwinPage::class);
    Page::route('cp-region', CpRegionPage::class);
    Route::get('cp-plain', CpPlainPage::class);
});

/** @return array<string, mixed> */
function cpManager(mixed $test, string $uri = '/cp'): array
{
    $page = $test->get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json();

    return $page['props']['envelope']['schema']['children'][0]['children'][0]['props']['columnManager'];
}

it('names the page\'s columns endpoint and sends no state while the load closure has none', function (): void {
    expect(cpManager($this)['persist'])->toBe(['url' => '/cp/'.Page::COLUMNS_SEGMENT.'/members']);
});

it('sends the stored state through the same bound a save passes, dropping a key that names no column', function (): void {
    CpStore::$stored = ['order' => ['plan', 'gone', 'name', 'email'], 'hidden' => ['email', 'name']];

    expect(cpManager($this)['persist']['state'])->toBe(['order' => ['plan', 'name', 'email'], 'hidden' => ['email']]);
});

it('hands a posted state to the save closure, bounded, and answers no content', function (): void {
    $this->postJson('/cp/'.Page::COLUMNS_SEGMENT.'/members', ['columns' => ['order' => ['email', 'name', 'plan', 'forged'], 'hidden' => ['plan', 'name']]])
        ->assertNoContent();

    expect(CpStore::$saved)->toBe([['order' => ['email', 'name', 'plan'], 'hidden' => ['plan']]]);
});

it('answers 404 for a table the page does not draw, and writes nothing', function (): void {
    $this->postJson('/cp/'.Page::COLUMNS_SEGMENT.'/strangers', ['columns' => ['order' => [], 'hidden' => []]])->assertNotFound();

    expect(CpStore::$saved)->toBe([]);
});

it('names the endpoint after the page\'s own route name', function (): void {
    Route::getRoutes()->refreshNameLookups();

    expect(Route::has('cp.oriel-columns'))->toBeTrue()
        ->and(Route::has('cp.oriel-options'))->toBeTrue();
});

it('refuses a persisting table on a page whose columns endpoint is not routed', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/cp-plain', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']))
        ->toThrow(LogicException::class, 'no page endpoint serves it');
});

it('refuses two persisting tables one id in one scope', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/cp-twin', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']))
        ->toThrow(LogicException::class, 'answer to the id "members"');
});

it('refuses persistColumnsUsing() on a table with no column manager', function (): void {
    $table = Table::make('plain')
        ->columns([TextColumn::make('name')])
        ->persistColumnsUsing(fn (): null => null, fn (): null => null)
        ->records([]);

    expect(fn () => $table->toNode())->toThrow(InvalidArgumentException::class, 'has no column manager');
});

it('names a region table\'s endpoint by its region, and saves through it but not through the page\'s content', function (): void {
    $page = $this->get('/cp-region', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json();

    expect($page['props']['regions']['crew'][0]['props']['columnManager']['persist']['url'])->toBe('/cp-region/'.Page::COLUMNS_SEGMENT.'/members/crew');

    $posted = ['columns' => ['order' => ['plan', 'name', 'email'], 'hidden' => []]];

    $this->postJson('/cp-region/'.Page::COLUMNS_SEGMENT.'/members', $posted)->assertNotFound();
    $this->postJson('/cp-region/'.Page::COLUMNS_SEGMENT.'/members/crew', $posted)->assertNoContent();

    expect(CpStore::$saved)->toBe([['order' => ['plan', 'name', 'email'], 'hidden' => []]]);
});

/*
 * Both Pest layers run inside Laravel's CSRF exemption, so this re-enables the middleware the
 * installed framework's web group really runs (Laravel 13's PreventRequestForgery, Laravel 12's
 * ValidateCsrfToken). It proves the endpoint's requirement; the renderer's compliance stays live.
 */
function cpEnforceCsrf(): void
{
    $middleware = class_exists(PreventRequestForgery::class) ? PreventRequestForgery::class : ValidateCsrfToken::class;

    app()->bind($middleware, fn ($app) => $middleware === PreventRequestForgery::class
        ? new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        }
        : new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
}

it('refuses a column save that carries no CSRF token once the middleware is really running, and accepts the token the renderer sends', function (): void {
    Route::middleware('web')->group(fn () => Page::route('cp-web', CpPage::class));
    cpEnforceCsrf();

    $posted = ['columns' => ['order' => ['plan', 'name', 'email'], 'hidden' => []]];

    $this->postJson('/cp-web/'.Page::COLUMNS_SEGMENT.'/members', $posted)->assertStatus(419);

    expect(CpStore::$saved)->toBe([]);

    $this->startSession();
    $encrypter = app('encrypter');
    $this->withHeader('X-XSRF-TOKEN', $encrypter->encrypt(CookieValuePrefix::create('XSRF-TOKEN', $encrypter->getKey()).session()->token(), false));

    $this->postJson('/cp-web/'.Page::COLUMNS_SEGMENT.'/members', $posted)->assertNoContent();

    expect(CpStore::$saved)->toBe([['order' => ['plan', 'name', 'email'], 'hidden' => []]]);
});

it('answers a column save with Laravel\'s own response, so host middleware that sets a header on it runs', function (): void {
    // A host middleware that sets a header on whatever the route answered.
    Route::aliasMiddleware('cp-header', fn ($request, Closure $next) => $next($request)->header('X-UA-Compatible', 'IE=edge'));
    Page::route('cp-header', CpPage::class)->middleware('cp-header');

    $this->postJson('/cp-header/'.Page::COLUMNS_SEGMENT.'/members', ['columns' => ['order' => ['plan', 'name', 'email'], 'hidden' => []]])
        ->assertNoContent()
        ->assertHeader('X-UA-Compatible', 'IE=edge');
});

class CpRefusingPage extends CpPage
{
    public static bool $authorized = true;

    protected function authorizeAccess(): void
    {
        abort_unless(self::$authorized, 403);
    }
}

it('refuses a column save to a reader the page\'s authorizeAccess() refuses, as its visit does', function (): void {
    Page::route('cp-refusing', CpRefusingPage::class);
    $posted = ['columns' => ['order' => ['plan', 'name', 'email'], 'hidden' => []]];

    CpRefusingPage::$authorized = false;
    $this->postJson('/cp-refusing/'.Page::COLUMNS_SEGMENT.'/members', $posted)->assertForbidden();

    expect(CpStore::$saved)->toBe([]);

    // The positive control: the reader the page allows saves.
    CpRefusingPage::$authorized = true;
    $this->postJson('/cp-refusing/'.Page::COLUMNS_SEGMENT.'/members', $posted)->assertNoContent();

    expect(CpStore::$saved)->toBe([['order' => ['plan', 'name', 'email'], 'hidden' => []]]);
});
