<?php

declare(strict_types=1);

use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Inertia\Middleware as InertiaMiddleware;
use Inertia\Ssr\Gateway;
use Inertia\Ssr\HttpGateway;
use Oriel\Oriel\Http\SkipUnchangedSessionWrite;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Support\DeferredRegion;
use Oriel\Oriel\Search\OrielSearch;

/**
 * A read that runs beside a write (a lazy region's follow-up beside a page submit) must not write
 * the session it loaded back over the write's: Laravel saves the whole session when a request
 * ends (ADR-0163 amendment). The write is simulated by writing the store mid-read, which is what a
 * concurrent request does from the read's point of view.
 */
final class SrrStore
{
    /** @var (Closure(): void)|null */
    public static ?Closure $duringRead = null;
}

class SrrPage extends Page
{
    protected function content(): array
    {
        return [Region::make('lazy')];
    }

    protected function regions(): array
    {
        return ['lazy' => DeferredRegion::make(function (): array {
            if (SrrStore::$duringRead !== null) {
                (SrrStore::$duringRead)();
            }

            return [Text::make('Loaded')];
        })];
    }
}

beforeEach(function (): void {
    SrrStore::$duringRead = null;
    Route::middleware('web')->group(fn () => Page::route('srr', SrrPage::class));
    Route::middleware(['web', SkipUnchangedSessionWrite::class])->get('srr-json', fn () => response()->json(['status' => session(Notification::FLASH_KEY)]));
});

/**
 * Starts a session the way a page visit leaves it, and returns its id.
 */
function srrEstablishedSession(): string
{
    $session = app('session')->driver();
    $session->start();
    $session->put('login_web_1', 1);
    $session->save();

    return $session->getId();
}

/**
 * The store's payload for the id, as the next request would load it.
 *
 * @return array<string, mixed>
 */
function srrStored(string $id): array
{
    /** @var array<string, mixed> */
    return unserialize(app('session')->driver()->getHandler()->read($id));
}

function srrRead(string $id): void
{
    test()->withCookie(config('session.cookie'), $id)->get('/srr', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Data' => Page::REGIONS_PROP.'.lazy',
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk();
}

it('leaves a write that lands during a follow-up read in the store', function (string $driver): void {
    config()->set('session.driver', $driver);
    $id = srrEstablishedSession();

    SrrStore::$duringRead = function () use ($id): void {
        $handler = app('session')->driver()->getHandler();
        $submitted = unserialize($handler->read($id));
        $submitted['errors'] = new ViewErrorBag;
        $submitted['_flash'] = ['old' => ['errors'], 'new' => []];
        $handler->write($id, serialize($submitted));
    };

    srrRead($id);

    expect(srrStored($id))->toHaveKey('errors')
        ->and(srrStored($id)['_flash']['old'])->toBe(['errors']);
// Keyed: Pest 4 calls a bare ['file', 'array'] as File::array() once the alias is loaded.
})->with(['file' => ['file'], 'array' => ['array']]);

it('still writes a background read that changed the session, keeping what was flashed pending', function (): void {
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();

    // Positive control: the read itself writes, so the session is saved as before.
    SrrStore::$duringRead = fn () => session()->put('seen', true);
    srrRead($id);
    expect(srrStored($id))->toHaveKey('seen');

    $session = app('session')->driver();
    $session->setId($id);
    $session->start();
    $session->flash('status', 'Saved');
    $session->save();
    srrRead($id);

    expect(srrStored($id))->toHaveKey('status')
        ->and(srrStored($id)['_flash']['old'])->toBe(['status']);
});

/**
 * Flashes what a failed submit or a non navigating write leaves for the visit after it, and saves
 * it the way the write's own request ends: aged once, pending for the next request.
 */
function srrFlashPending(string $id): void
{
    $session = app('session')->driver();
    $session->setId($id);
    $session->start();
    $session->flash('errors', (new ViewErrorBag)->put('default', new MessageBag(['title' => ['The title field is required.']])));
    $session->flash(Notification::FLASH_KEY, [['title' => 'Saved']]);
    $session->save();
}

/** @return array<string, string> */
function srrPartialHeaders(string $only): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Data' => $only,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ];
}

dataset('background reads', [
    'a deferred region the renderer marks' => fn (string $id): TestResponse => test()->withCookie(config('session.cookie'), $id)->get('/srr', [...srrPartialHeaders(Page::REGIONS_PROP.'.lazy'), SkipUnchangedSessionWrite::BACKGROUND_HEADER => '1']),
    'a deferred region a client that marks nothing loads' => fn (string $id): TestResponse => test()->withCookie(config('session.cookie'), $id)->get('/srr', srrPartialHeaders(Page::REGIONS_PROP.'.lazy')),
    'a scope reload the renderer marks' => fn (string $id): TestResponse => test()->withCookie(config('session.cookie'), $id)->get('/srr', [...srrPartialHeaders('envelope'), SkipUnchangedSessionWrite::BACKGROUND_HEADER => '1']),
    'a JSON read' => fn (string $id): TestResponse => test()->withCookie(config('session.cookie'), $id)->get('/srr-json', ['X-Requested-With' => 'XMLHttpRequest']),
]);

it('neither delivers nor ages a flash pending when a background read loads', function (Closure $read): void {
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();
    srrFlashPending($id);

    $answer = $read($id)->assertOk();

    expect($answer->json('props.oriel.notifications') ?? [])->toBe([])
        ->and($answer->json('status'))->toBeNull()
        ->and(srrStored($id))->toHaveKeys(['errors', Notification::FLASH_KEY]);

    // Positive control: the visit the write redirects to delivers it, and ages it as Laravel does.
    $visit = test()->withCookie(config('session.cookie'), $id)->get('/srr', srrPartialHeaders('envelope'))->assertOk();

    expect($visit->json('props.oriel.notifications'))->toBe([['title' => 'Saved']])
        ->and(srrStored($id))->not->toHaveKeys(['errors', Notification::FLASH_KEY]);
})->with('background reads');

it('never writes back a background read that ends after the visit that delivered the flash', function (): void {
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();
    srrFlashPending($id);

    // The redirected visit lands while the read runs: it delivers the errors and saves without them.
    SrrStore::$duringRead = function () use ($id): void {
        $handler = app('session')->driver()->getHandler();
        $visited = unserialize($handler->read($id));
        unset($visited['errors'], $visited[Notification::FLASH_KEY]);
        $visited['_flash'] = ['old' => [], 'new' => []];
        $visited['visited'] = true;
        $handler->write($id, serialize($visited));
    };

    srrRead($id);

    expect(srrStored($id))->toHaveKey('visited')
        ->and(srrStored($id))->not->toHaveKey('errors');
});

it('delivers and ages a pending flash on a reader visit the renderer marks as its own, even inside a deferred region', function (string $only): void {
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();
    srrFlashPending($id);

    $visit = test()->withCookie(config('session.cookie'), $id)->get('/srr', [...srrPartialHeaders($only), SkipUnchangedSessionWrite::BACKGROUND_HEADER => '0'])->assertOk();

    expect($visit->json('props.oriel.notifications'))->toBe([['title' => 'Saved']])
        ->and(srrStored($id))->not->toHaveKeys(['errors', Notification::FLASH_KEY]);
})->with([
    'a table state visit inside the deferred region' => Page::REGIONS_PROP.'.lazy',
    'a table state visit on the envelope' => 'envelope',
]);

it('saves a table state visit the reader made, so it extends the session', function (): void {
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();
    $path = config('session.files').'/'.$id;
    touch($path, time() - 3600);
    clearstatcache();

    test()->withCookie(config('session.cookie'), $id)->get('/srr', srrPartialHeaders('envelope'))->assertOk();
    clearstatcache();

    expect(filemtime($path))->toBeGreaterThan(time() - 60);
});

it('extends the stored session of a background read without rewriting it', function (string $driver): void {
    if ($driver === 'cache-array' && ! method_exists(CacheRepository::class, 'touch')) {
        test()->markTestSkipped('This Laravel has no Cache::touch(); the next test pins what a background read does to a cache session here.');
    }

    config()->set('session.driver', $driver);

    if ($driver === 'database') {
        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity');
        });
    }

    if ($driver === 'cache-array') {
        Session::extend('cache-array', fn (): CacheBasedSessionHandler => new CacheBasedSessionHandler(Cache::store('array'), (int) config('session.lifetime')));
    }

    $id = srrEstablishedSession();
    $lifetime = (int) config('session.lifetime');
    $stored = srrStored($id);

    // Most of the lifetime passes, a background read lands, and most of it passes again.
    if ($driver === 'file') {
        touch(config('session.files').'/'.$id, time() - ($lifetime - 1) * 60);
    } elseif ($driver === 'database') {
        DB::table('sessions')->where('id', $id)->update(['last_activity' => time() - ($lifetime - 1) * 60]);
    } else {
        test()->travel($lifetime - 1)->minutes();
    }

    clearstatcache();
    srrRead($id);
    clearstatcache();

    if ($driver === 'file') {
        expect(filemtime(config('session.files').'/'.$id))->toBeGreaterThan(time() - 60);
    } elseif ($driver === 'database') {
        expect(DB::table('sessions')->where('id', $id)->value('last_activity'))->toBeGreaterThan(time() - 60);
    } else {
        test()->travel($lifetime - 1)->minutes();
    }

    expect(srrStored($id))->toBe($stored);
})->with(['file', 'database', 'cache-array']);

it('neither extends nor rewrites a cache session on a background read where the cache cannot touch', function (): void {
    if (method_exists(CacheRepository::class, 'touch')) {
        test()->markTestSkipped('This Laravel has Cache::touch(); the test above pins the extension.');
    }

    config()->set('session.driver', 'cache-array');
    Session::extend('cache-array', fn (): CacheBasedSessionHandler => new CacheBasedSessionHandler(Cache::store('array'), (int) config('session.lifetime')));
    $id = srrEstablishedSession();
    $lifetime = (int) config('session.lifetime');
    $stored = srrStored($id);

    test()->travel($lifetime - 1)->minutes();
    srrRead($id);

    // Positive control: the session is still there, unchanged, after the read.
    expect(srrStored($id))->toBe($stored);

    // A touch or a rewrite would have restarted the lifetime; it expires when it was stored to.
    test()->travel(2)->minutes();

    expect(app('session')->driver()->getHandler()->read($id))->toBe('');
});

class SrrItem extends Model
{
    protected $table = 'srr_items';

    protected $guarded = [];

    public $timestamps = false;
}

class SrrItemPolicy
{
    public function viewAny(?object $user): bool
    {
        if (SrrStore::$duringRead !== null) {
            (SrrStore::$duringRead)();
        }

        return true;
    }
}

class SrrItemResource extends Oriel\Oriel\Resources\Resource
{
    protected static ?string $model = SrrItem::class;

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

it('leaves a write that lands during a scope reload on a resource page in the store', function (): void {
    Schema::create('srr_items', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Route::middleware('web')->group(fn () => SrrItemResource::routes());
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();

    Gate::policy(SrrItem::class, SrrItemPolicy::class);
    SrrStore::$duringRead = function () use ($id): void {
        $handler = app('session')->driver()->getHandler();
        $submitted = unserialize($handler->read($id));
        $submitted['errors'] = new ViewErrorBag;
        $submitted['_flash'] = ['old' => ['errors'], 'new' => []];
        $handler->write($id, serialize($submitted));
    };

    test()->withCookie(config('session.cookie'), $id)->get('/srr-items', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Data' => 'envelope',
        'X-Inertia-Partial-Component' => 'OrielPage',
        SkipUnchangedSessionWrite::BACKGROUND_HEADER => '1',
    ])->assertOk();

    expect(srrStored($id))->toHaveKey('errors');
});

it('keeps a flash pending when a background read that writes the session saves', function (): void {
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();
    srrFlashPending($id);
    SrrStore::$duringRead = fn () => session()->put('remembered', true);

    srrRead($id);

    expect(srrStored($id))->toHaveKeys(['remembered', 'errors', Notification::FLASH_KEY])
        ->and(srrStored($id)['_flash']['old'])->toEqualCanonicalizing(['errors', Notification::FLASH_KEY]);
});

it('saves a background read that moved the session to a new id', function (): void {
    config()->set('session.driver', 'file');
    Route::middleware(['web', SkipUnchangedSessionWrite::class])->get('srr-regenerate', function () {
        // migrate() changes the id and nothing else, as a guard moving an authenticated session does.
        session()->migrate(destroy: true);

        return response()->json(['id' => session()->getId()]);
    });
    $id = srrEstablishedSession();

    $new = test()->withCookie(config('session.cookie'), $id)->get('/srr-regenerate', ['X-Requested-With' => 'XMLHttpRequest'])->json('id');

    expect($new)->not->toBe($id)
        ->and(srrStored($new))->toHaveKey('login_web_1');
});

it('saves a background read whose stored session expired, so the token it hands out is kept', function (): void {
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();
    app('session')->driver()->getHandler()->destroy($id);
    // A fresh store, as the next request has, not the one the session above was written with.
    app('session')->forgetDrivers();

    srrRead($id);

    expect(srrStored($id))->toHaveKey('_token');
});

it('ages a pending flash on a write that claims to be a background read, as Laravel does', function (): void {
    config()->set('session.driver', 'file');
    Route::middleware(['web', SkipUnchangedSessionWrite::class])->post('srr-write', fn () => response()->json([]));
    $id = srrEstablishedSession();
    srrFlashPending($id);

    test()->withCookie(config('session.cookie'), $id)->post('/srr-write', [], ['X-Requested-With' => 'XMLHttpRequest', SkipUnchangedSessionWrite::BACKGROUND_HEADER => '1'])->assertOk();

    expect(srrStored($id))->not->toHaveKeys(['errors', Notification::FLASH_KEY]);
});

/** An application's Inertia middleware, which resolves the shared errors before the route runs. */
class SrrInertiaMiddleware extends InertiaMiddleware
{
    #[Override]
    public function version(Request $request): ?string
    {
        return null;
    }
}

it('answers a background read with no pending errors under an application\'s Inertia middleware', function (array $headers): void {
    config()->set('session.driver', 'file');
    app()->bind(Gateway::class, HttpGateway::class);
    Route::middleware(['web', SrrInertiaMiddleware::class])->group(fn () => Page::route('srr-app', SrrPage::class));
    $id = srrEstablishedSession();
    srrFlashPending($id);

    $answer = test()->withCookie(config('session.cookie'), $id)->get('/srr-app', $headers)->assertOk();

    expect((array) $answer->json('props.errors'))->toBe([]);

    // Positive control: the visit the write redirects to carries them.
    $visit = test()->withCookie(config('session.cookie'), $id)->get('/srr-app', srrPartialHeaders('envelope'))->assertOk();

    expect($visit->json('props.errors.title'))->toBe('The title field is required.');
})->with([
    'a deferred region Inertia loads' => [fn (): array => srrPartialHeaders(Page::REGIONS_PROP.'.lazy')],
    'a scope reload the renderer marks' => [fn (): array => [...srrPartialHeaders('envelope'), SkipUnchangedSessionWrite::BACKGROUND_HEADER => '1']],
]);

it('keeps a flash pending when a global search runs', function (): void {
    config()->set('session.driver', 'file');
    config()->set('oriel.search.resources', []);
    Route::middleware('web')->group(fn () => OrielSearch::routes());
    $id = srrEstablishedSession();
    srrFlashPending($id);

    test()->withCookie(config('session.cookie'), $id)->get('/oriel/search?search=a', ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->assertOk();

    expect(srrStored($id))->toHaveKeys(['errors', Notification::FLASH_KEY]);
});

it('holds the flash for a page registered with a plain Route::get, as Page::route() does', function (): void {
    Route::middleware('web')->get('srr-plain', SrrPage::class);
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();
    srrFlashPending($id);

    test()->withCookie(config('session.cookie'), $id)->get('/srr-plain', [...srrPartialHeaders(Page::REGIONS_PROP.'.lazy'), SkipUnchangedSessionWrite::BACKGROUND_HEADER => '1'])->assertOk();

    expect(srrStored($id))->toHaveKeys(['errors', Notification::FLASH_KEY]);

    $visit = test()->withCookie(config('session.cookie'), $id)->get('/srr-plain', srrPartialHeaders('envelope'))->assertOk();

    expect($visit->json('props.oriel.notifications'))->toBe([['title' => 'Saved']]);
});
