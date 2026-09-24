<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Resources\Resource;
use RuntimeException;
use WeakMap;

/**
 * The record a view or edit page acts on, resolved from the raw {record}
 * route parameter through the resource's resolveRecord() (findOrFail, so a
 * missing record 404s exactly like implicit binding). getRecord() is v5's
 * `InteractsWithRecord::getRecord()`, which is how a header widget reaches
 * the record (ADR-0100 D1).
 */
trait InteractsWithRecord
{
    /**
     * Keyed by the REQUEST, never held on the page alone: Laravel keeps one
     * controller instance per route (`Route::getController()`), so a record
     * cached on the page would be served to every later request on that route
     * in the same application, which is every feature test and Pest's
     * in-process browser server (found by the ADR-0100 D1 adversarial review).
     *
     * @var WeakMap<Request, Model>|null
     */
    private ?WeakMap $records = null;

    public function getRecord(): Model
    {
        $request = $this->request();
        $this->records ??= new WeakMap;

        return $this->records[$request] ??= $this->resolveRouteRecord($this->resource($request), $request);
    }

    /**
     * The mutation handlers are plain controller methods, so they pass their
     * own request rather than reaching for Page::request().
     *
     * @param  class-string<resource>  $resource
     */
    protected function resolveRouteRecord(string $resource, Request $request): Model
    {
        // A URL segment is always a string; nothing else binds {record}
        // because the base Page __invoke consumes no route parameters.
        $key = $request->route('record');

        if (! is_string($key)) {
            throw new RuntimeException(sprintf(
                '%s expects a {record} route parameter; register the route through YourResource::routes().',
                static::class,
            ));
        }

        return $resource::resolveRecord($key);
    }
}
