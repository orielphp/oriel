<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Oriel;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Search\OrielSearch;
use Oriel\Oriel\Search\SearchRegistry;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Testing\SchemaAssertions;
use Oriel\Oriel\Tests\Fixtures\Package\PackageInvoice;
use Oriel\Oriel\Tests\Fixtures\Package\PackageInvoiceResource;
use Oriel\Oriel\Tests\Fixtures\Package\PackageServiceProvider;
use Oriel\Oriel\Tests\Fixtures\Package\PackageStat;

/*
 * A fixture package outside the application's paths: its provider registers a resource with
 * routes, a page, a render hook, a default and a translation namespace, and the application does
 * nothing beyond calling the package's routes and registering the provider (ADR-0180 amendment).
 */

class PkgAppPage extends Page
{
    protected function content(): array
    {
        return [Text::make('app page')];
    }
}

beforeEach(function (): void {
    Schema::create('pkg_invoices', function (Blueprint $table): void {
        $table->id();
        $table->string('number');
    });
    PackageInvoice::insert([['number' => 'INV-100'], ['number' => 'INV-200']]);

    // The application's own config knows nothing of the package.
    config()->set('oriel.search.path', __DIR__.'/Fixtures/NoResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\NoResources');
    config()->set('oriel.search.resources', []);
    config()->set('oriel.navigation.pages', []);
    Oriel::flush();
    OrielView::flushRenderHooks();
    app('translator')->setFallback('xx');

    PackageServiceProvider::$hookedPage = PkgAppPage::class;
    Route::middleware('web')->group(function (): void {
        Page::route('pkg-app', PkgAppPage::class);
        PackageServiceProvider::routes();
        OrielSearch::routes();
    });
    Route::getRoutes()->refreshNameLookups();
    app()->register(PackageServiceProvider::class);
});

afterEach(function (): void {
    Oriel::flush();
    OrielView::flushRenderHooks();
});

it('lists the package resource and page in the navigation payload', function (): void {
    $payload = OrielNavigation::share()['orielNavigation']();
    $items = array_merge(...array_column($payload['groups'], 'items'));
    $urls = array_column($items, 'url', 'label');

    expect($urls)->toHaveKey(PackageInvoiceResource::getNavigationLabel(), '/pkg-invoices')
        ->and($urls)->toHaveKey('Invoice summary', '/pkg-summary');
});

it('finds a package resource in global search', function (): void {
    expect(SearchRegistry::searchable())->toBe([PackageInvoiceResource::class]);

    $response = $this->getJson(route(OrielSearch::ROUTE_NAME, ['search' => 'INV-100']));

    expect($response->assertOk()->json('groups.0.results.0.title'))->toBe('INV-100');
});

it('draws the package hook on a page of the application, in the translated string', function (): void {
    app()->setLocale('en_GB');

    $response = $this->get('/pkg-app', ['X-Inertia' => 'true']);

    SchemaAssertions::assertSchemaSeeText($response, 'Invoices are overdue');
});

it('applies the package default to its own node type', function (): void {
    app()->setLocale('en_GB');

    expect(PackageStat::make()->toNode()['props']['label'])->toBe('Revenue');
});

it('falls back from a region to the package language lines', function (): void {
    expect(trans('pkgfix::messages.hello', [], 'en_GB'))->toBe('Hello from the package')
        ->and(trans('pkgfix::messages.hello', [], 'de_AT'))->toBe('pkgfix::messages.hello');
});
