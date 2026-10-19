<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Oriel\Oriel\Exports\OrielExports;
use Oriel\Oriel\Imports\OrielImports;
use Oriel\Oriel\Schema\Components\Table;

class TrDeny
{
    public function handle(Request $request, Closure $next): never
    {
        abort(403);
    }
}

function trTable(): Table
{
    return Table::make('plain');
}

function trRoute(string $method, string $uri): Route
{
    foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
        if ($route->uri() === $uri && in_array($method, $route->methods(), true)) {
            return $route;
        }
    }

    throw new RuntimeException("No $method route at $uri.");
}

it('registers an import action\'s submit, file and example routes under one uri', function (): void {
    OrielImports::tableRoutes('/tr/import', fn () => trTable(), 'tr.import');

    $submit = trRoute('POST', 'tr/import/{action}');
    $upload = trRoute('POST', 'tr/import/{action}/upload');
    $example = trRoute('GET', 'tr/import/{action}/example');

    expect($submit->getName())->toBe('tr.import')
        ->and($upload->getName())->toBe('tr.import.upload')
        ->and($example->getName())->toBe('tr.import.example')
        ->and($submit->excludedMiddleware())->toContain(HandlePrecognitiveRequests::class)
        ->and($upload->excludedMiddleware())->not->toContain(HandlePrecognitiveRequests::class)
        ->and($example->excludedMiddleware())->not->toContain(HandlePrecognitiveRequests::class);
});

it('registers an export action\'s submit route under its uri', function (): void {
    OrielExports::tableRoutes('/tr/export/', fn () => trTable(), 'tr.export');

    $submit = trRoute('POST', 'tr/export/{action}');

    expect($submit->getName())->toBe('tr.export')
        ->and($submit->excludedMiddleware())->toContain(HandlePrecognitiveRequests::class);
});

it('applies middleware, where and defaults to every route of the group, and nothing to a sibling group', function (): void {
    OrielImports::tableRoutes('/tr/guarded', fn () => trTable())
        ->middleware(TrDeny::class)
        ->where('action', '[a-z]+')
        ->defaults('tenant', 'acme')
        ->withoutMiddleware('throttle');
    OrielImports::tableRoutes('/tr/open', fn () => trTable());

    $guarded = [
        trRoute('POST', 'tr/guarded/{action}'),
        trRoute('POST', 'tr/guarded/{action}/upload'),
        trRoute('GET', 'tr/guarded/{action}/example'),
    ];

    foreach ($guarded as $route) {
        expect($route->gatherMiddleware())->toContain(TrDeny::class)
            ->and($route->wheres)->toBe(['action' => '[a-z]+'])
            ->and($route->defaults)->toBe(['tenant' => 'acme'])
            ->and($route->excludedMiddleware())->toContain('throttle');
    }

    expect(trRoute('POST', 'tr/open/{action}/upload')->gatherMiddleware())->not->toContain(TrDeny::class)
        ->and(trRoute('POST', 'tr/open/{action}/upload')->wheres)->toBe([]);

    $this->post('/tr/guarded/import')->assertForbidden();
    $this->post('/tr/guarded/import/upload')->assertForbidden();
    $this->get('/tr/guarded/import/example')->assertForbidden();
});

it('hands the request to the table closure, so a route parameter reaches the table it builds', function (): void {
    $seen = [];
    $table = function (Request $request) use (&$seen): Table {
        $seen[] = $request->route('team');

        return trTable();
    };
    OrielImports::tableRoutes('/tr/teams/{team}/import', $table);
    OrielExports::tableRoutes('/tr/teams/{team}/export', $table);

    $this->get('/tr/teams/7/import/nope/example')->assertNotFound();
    $this->post('/tr/teams/8/import/nope')->assertNotFound();
    $this->post('/tr/teams/9/export/nope')->assertNotFound();

    expect($seen)->toBe(['7', '8', '9']);
});

it('answers 404 without building a table at a uri no group registered', function (): void {
    $built = false;
    OrielImports::tableRoutes('/tr/built/import', function () use (&$built): Table {
        $built = true;

        return trTable();
    });

    $this->get('/tr/elsewhere/import/nope/example')->assertNotFound();

    expect($built)->toBeFalse();

    $this->get('/tr/built/import/nope/example')->assertNotFound();

    expect($built)->toBeTrue();
});
