<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Oriel;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Search\SearchRegistry;
use Oriel\Oriel\Tests\Fixtures\SearchResources\DiscoveredGadgetResource;

/*
 * What a package registers from its service provider (ADR-0180 amendment): resources and pages for
 * the navigation and global search, merged with discovery, the cache and the explicit lists at read
 * time, and translation namespaces that fall back from a region to its language.
 */

class PkInvoice extends Model
{
    protected $table = 'pk_invoices';
}

class PkInvoiceResource extends Resource
{
    protected static ?string $model = PkInvoice::class;

    protected static ?string $slug = 'pk-invoices';

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('number')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}

class PkHiddenResource extends PkInvoiceResource
{
    protected static ?string $slug = 'pk-hidden';

    protected static bool $shouldRegisterNavigation = false;
}

class PkSummaryPage extends Page
{
    protected static ?string $title = 'Package summary';

    protected function content(): array
    {
        return [Text::make('summary')];
    }
}

class PkPlainPage extends Page
{
    protected static ?string $navigationLabel = 'Plain';

    protected function content(): array
    {
        return [Text::make('plain')];
    }
}

/** @return list<string> */
function pkLabels(): array
{
    $payload = OrielNavigation::share()['orielNavigation']();

    return array_merge(...array_map(fn (array $group): array => array_column($group['items'], 'label'), $payload['groups']));
}

beforeEach(function (): void {
    $this->cachePath = sys_get_temp_dir().'/oriel-pk-'.bin2hex(random_bytes(6));
    config()->set('oriel.cache_path', $this->cachePath);
    config()->set('oriel.search.resources', []);
    config()->set('oriel.navigation.pages', []);
    config()->set('oriel.search.path', __DIR__.'/Fixtures/NoResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\NoResources');
    Oriel::flush();
});

afterEach(function (): void {
    File::deleteDirectory($this->cachePath);
    Oriel::flush();
});

it('merges a registered resource with discovery', function (): void {
    config()->set('oriel.search.path', __DIR__.'/Fixtures/SearchResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\SearchResources');
    SearchRegistry::flush();

    Oriel::resources([PkInvoiceResource::class]);

    expect(SearchRegistry::resources())->toBe([DiscoveredGadgetResource::class, PkInvoiceResource::class]);
});

it('merges a registered resource with an explicit oriel.search.resources list, without doubling one in both', function (): void {
    config()->set('oriel.search.resources', [PkHiddenResource::class]);
    Oriel::resources([PkInvoiceResource::class, PkHiddenResource::class, PkInvoiceResource::class]);

    expect(SearchRegistry::resources())->toBe([PkHiddenResource::class, PkInvoiceResource::class]);
});

it('refuses a registered class that is not a resource, naming the registration', function (): void {
    Oriel::resources([stdClass::class]);

    expect(fn () => SearchRegistry::resources())->toThrow(InvalidArgumentException::class, 'Oriel::resources()');
});

it('forgets every registration with flush', function (): void {
    Oriel::resources([PkInvoiceResource::class]);
    Oriel::flush();

    expect(SearchRegistry::resources())->toBe([]);
});

it('lists a registered resource in the navigation, behind the gates discovery applies', function (): void {
    PkInvoiceResource::routes();
    PkHiddenResource::routes();
    Route::getRoutes()->refreshNameLookups();
    Oriel::resources([PkInvoiceResource::class, PkHiddenResource::class]);

    // Both resources share a model, so one label means the hidden one was gated out.
    expect(pkLabels())->toBe([PkInvoiceResource::getNavigationLabel()]);
});

it('throws for a registered resource whose routes were never registered', function (): void {
    Oriel::resources([PkInvoiceResource::class]);

    expect(fn () => pkLabels())->toThrow(InvalidArgumentException::class, 'Oriel::resources()');
});

it('keeps a registered resource with the cache written, stale and cleared, never doubled', function (): void {
    config()->set('oriel.search.path', __DIR__.'/Fixtures/SearchResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\SearchResources');
    $gadget = DiscoveredGadgetResource::class;

    // Cache written before the package registers: the file is a stale view of the scan.
    SearchRegistry::flush();
    Artisan::call('oriel:cache-components');
    Oriel::resources([PkInvoiceResource::class]);

    expect((require $this->cachePath.'/components.php')['resources'])->toBe([$gadget])
        ->and(SearchRegistry::resources())->toBe([$gadget, PkInvoiceResource::class]);

    // Cache written after: the registration is not in the file, and is neither dropped nor doubled.
    SearchRegistry::flush();
    Artisan::call('oriel:cache-components');
    SearchRegistry::flush();

    expect(file_exists($this->cachePath.'/components.php'))->toBeTrue()
        ->and(SearchRegistry::resources())->toBe([$gadget, PkInvoiceResource::class]);

    // Registered resource that the cached scan also holds: once.
    Oriel::resources([$gadget]);

    expect(SearchRegistry::resources())->toBe([$gadget, PkInvoiceResource::class]);

    Artisan::call('oriel:clear-cached-components');
    SearchRegistry::flush();

    expect(file_exists($this->cachePath.'/components.php'))->toBeFalse()
        ->and(SearchRegistry::resources())->toBe([$gadget, PkInvoiceResource::class]);
});

it('adds a registered page to the navigation beside an explicit oriel.navigation.pages list', function (): void {
    Page::route('pk-plain', PkPlainPage::class);
    Page::route('pk-summary', PkSummaryPage::class);
    Route::getRoutes()->refreshNameLookups();
    config()->set('oriel.navigation.pages', [PkPlainPage::class]);
    OrielNavigation::flush();

    expect(pkLabels())->toBe(['Plain']);

    Oriel::pages([PkSummaryPage::class, PkPlainPage::class]);

    expect(pkLabels())->toBe(['Package summary', 'Plain']);
});

it('lists a registered page that declares no navigation static when the routed scan is in use', function (): void {
    Page::route('pk-summary', PkSummaryPage::class);
    Route::getRoutes()->refreshNameLookups();
    OrielNavigation::flush();

    expect(pkLabels())->toBe([]);

    Oriel::pages([PkSummaryPage::class]);

    expect(pkLabels())->toBe(['Package summary']);
});

it('keeps a registered page with the cache written, since the cache holds only the route scan', function (): void {
    Page::route('pk-plain', PkPlainPage::class);
    Page::route('pk-summary', PkSummaryPage::class);
    Route::getRoutes()->refreshNameLookups();
    OrielNavigation::flush();
    Artisan::call('oriel:cache-components');
    OrielNavigation::flush();
    Oriel::pages([PkSummaryPage::class]);

    expect(pkLabels())->toBe(['Package summary', 'Plain']);
});

it('throws for a registered page no route binds, and for a class that is not a page', function (): void {
    Oriel::pages([PkSummaryPage::class]);

    expect(fn () => pkLabels())->toThrow(InvalidArgumentException::class, 'Oriel::pages()');

    Oriel::flush();
    Oriel::pages([stdClass::class]);

    expect(fn () => pkLabels())->toThrow(InvalidArgumentException::class, 'Oriel::pages()');
});

it('gives a registered translation namespace the region to language fallback', function (): void {
    // The application's own fallback locale would answer first, so point it at nothing.
    app('translator')->setFallback('xx');
    app('translator')->addNamespace('pkfallback', __DIR__.'/Fixtures/Package/lang');
    app('translator')->addNamespace('pkplain', __DIR__.'/Fixtures/Package/lang');

    expect(trans('pkfallback::messages.hello', [], 'en_GB'))->toBe('pkfallback::messages.hello');

    Oriel::translations('pkfallback');

    // A fresh translator state: the first load of a namespace and group is remembered per locale.
    app('translator')->setLoaded([]);

    expect(trans('pkfallback::messages.hello', [], 'en_GB'))->toBe('Hello from the package')
        ->and(trans('pkfallback::messages.hello', [], 'de_AT'))->toBe('pkfallback::messages.hello')
        ->and(trans('pkplain::messages.hello', [], 'en_GB'))->toBe('pkplain::messages.hello');
});
