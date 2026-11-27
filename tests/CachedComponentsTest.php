<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Search\SearchRegistry;
use Oriel\Oriel\Tests\Fixtures\SearchResources\DiscoveredGadgetResource;

/*
 * v5's `filament:cache-components`: the resource directory scan and the route scan that discovery
 * runs on every request are read from one file once `oriel:cache-components` (run by `optimize`)
 * has written it, and discovered afresh once `oriel:clear-cached-components` (run by
 * `optimize:clear`) has deleted it.
 */
class CcReportsPage extends Page
{
    protected static ?string $navigationIcon = 'chart';

    protected function content(): array
    {
        return [Text::make('Reports')];
    }
}

/** @return list<string> */
function ccPageUrls(): array
{
    $payload = OrielNavigation::share()['orielNavigation']();

    return array_merge(...array_map(fn (array $group): array => array_column($group['items'], 'url'), $payload['groups']));
}

function ccForget(): void
{
    SearchRegistry::flush();
    OrielNavigation::flush();
}

beforeEach(function (): void {
    $this->cachePath = sys_get_temp_dir().'/oriel-cc-'.bin2hex(random_bytes(6));
    config()->set('oriel.cache_path', $this->cachePath);
    config()->set('oriel.search.resources', []);
    config()->set('oriel.navigation.pages', []);
    config()->set('oriel.search.path', __DIR__.'/Fixtures/SearchResources');
    config()->set('oriel.search.namespace', 'Oriel\\Oriel\\Tests\\Fixtures\\SearchResources');
    ccForget();
});

afterEach(function (): void {
    File::deleteDirectory($this->cachePath);
    ccForget();
});

it('discovers resources and routed pages with no cache, so a new one appears without a command', function (): void {
    Page::route('cc-reports', CcReportsPage::class);
    Route::getRoutes()->refreshNameLookups();

    expect(SearchRegistry::resources())->toBe([DiscoveredGadgetResource::class])
        ->and(ccPageUrls())->toContain('/cc-reports')
        ->and(file_exists($this->cachePath.'/components.php'))->toBeFalse();
});

it('reads the resources and the routed pages from the cache instead of scanning', function (): void {
    File::ensureDirectoryExists($this->cachePath);
    File::put($this->cachePath.'/components.php', '<?php return '.var_export([
        'resources' => [],
        'pages' => [CcReportsPage::class => '/cached-reports'],
    ], true).';');

    // Neither is what a scan finds: the directory holds a resource and no route binds the page.
    expect(SearchRegistry::resources())->toBe([])
        ->and(ccPageUrls())->toBe(['/cached-reports']);
});

it('writes what discovery finds with oriel:cache-components and forgets it with oriel:clear-cached-components', function (): void {
    Page::route('cc-reports', CcReportsPage::class);
    Route::getRoutes()->refreshNameLookups();

    expect(Artisan::call('oriel:cache-components'))->toBe(0);

    $cached = require $this->cachePath.'/components.php';

    expect($cached['resources'])->toBe([DiscoveredGadgetResource::class])
        ->and($cached['pages'])->toHaveKey(CcReportsPage::class, '/cc-reports');

    // Read back on the next request, so a route added after caching is not seen until the cache
    // is rebuilt, as v5's cached components are.
    ccForget();
    Page::route('cc-later', CcReportsPage::class);

    expect(SearchRegistry::resources())->toBe([DiscoveredGadgetResource::class])
        ->and(ccPageUrls())->toContain('/cc-reports');

    expect(Artisan::call('oriel:clear-cached-components'))->toBe(0)
        ->and(file_exists($this->cachePath.'/components.php'))->toBeFalse();
});

it('rebuilds the cache with optimize and deletes it with optimize:clear', function (): void {
    expect(ServiceProvider::$optimizeCommands)->toHaveKey('oriel', 'oriel:cache-components')
        ->and(ServiceProvider::$optimizeClearCommands)->toHaveKey('oriel', 'oriel:clear-cached-components');
});

it('serves what optimize cached until optimize runs again, and scans once optimize:clear has run', function (): void {
    $directory = $this->cachePath.'/resources';
    File::ensureDirectoryExists($directory);
    config()->set('oriel.search.path', $directory);
    config()->set('oriel.search.namespace', 'OrielCcLater');
    $onlyOriel = ['--except' => 'config,cache,compiled,events,routes,views'];

    Artisan::call('optimize', ['--except' => 'config,events,routes,views']);
    ccForget();

    File::put($directory.'/LaterResource.php', '<?php namespace OrielCcLater; class LaterResource extends \Oriel\Oriel\Tests\Fixtures\SearchResources\DiscoveredGadgetResource {}');
    require_once $directory.'/LaterResource.php';
    Page::route('cc-later', CcReportsPage::class);
    Route::getRoutes()->refreshNameLookups();

    expect(SearchRegistry::resources())->toBe([])
        ->and(ccPageUrls())->not->toContain('/cc-later');

    Artisan::call('optimize', ['--except' => 'config,events,routes,views']);
    ccForget();

    expect(SearchRegistry::resources())->toBe(['OrielCcLater\\LaterResource'])
        ->and(ccPageUrls())->toContain('/cc-later');

    Artisan::call('optimize:clear', $onlyOriel);
    ccForget();

    expect(file_exists($this->cachePath.'/components.php'))->toBeFalse();
});
