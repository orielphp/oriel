<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Inertia\Inertia;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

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
        return [Region::make('lazy')->deferred()];
    }

    protected function regions(): array
    {
        return ['lazy' => function (): array {
            if (SrrStore::$duringRead !== null) {
                (SrrStore::$duringRead)();
            }

            return [Text::make('Loaded')];
        }];
    }
}

beforeEach(function (): void {
    SrrStore::$duringRead = null;
    Route::middleware('web')->group(fn () => Page::route('srr', SrrPage::class));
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
})->with(['file', 'array']);

it('still writes a read that changed the session, and a read that found something flashed', function (): void {
    config()->set('session.driver', 'file');
    $id = srrEstablishedSession();

    // Positive control: the read itself writes, so the session is saved as before.
    SrrStore::$duringRead = fn () => session()->put('seen', true);
    srrRead($id);
    expect(srrStored($id))->toHaveKey('seen');

    // A flash present when the read starts is aged by it, as every Laravel request does.
    $session = app('session')->driver();
    $session->flash('status', 'Saved');
    $session->save();
    SrrStore::$duringRead = null;
    srrRead($id);
    srrRead($id);
    expect(srrStored($id))->not->toHaveKey('status');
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

it('leaves a write that lands during a read on a resource page in the store', function (): void {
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
    ])->assertOk();

    expect(srrStored($id))->toHaveKey('errors');
});
