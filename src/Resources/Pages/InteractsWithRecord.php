<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Components\RecordNavigation;
use RuntimeException;
use WeakMap;

/**
 * The record a view or edit page acts on, resolved from the raw {record} route parameter through
 * the resource's resolveRecord() (findOrFail, so a missing record 404s like implicit binding).
 * getRecord() is v5's `InteractsWithRecord::getRecord()`, which is how a header widget reaches the
 * record.
 */
trait InteractsWithRecord
{
    /**
     * Keyed by the request, never held on the page alone: Laravel keeps one controller instance
     * per route (`Route::getController()`), so a record cached on the page would be served to
     * every later request on that route in the same application, which is every feature test and
     * Pest's in-process browser server.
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
     * What the page calls its record: the resource's record title when it declares one, else the
     * model label the page titles have always carried. v5 falls back to the title-cased label
     * here; Oriel's lowercase one is ADR-0029's shipped wording and is left as it is.
     */
    public function getRecordTitle(): string
    {
        $resource = $this->resource($this->request());

        return $resource::hasRecordTitle()
            ? $resource::getRecordTitle($this->getRecord())
            : $resource::getModelLabel();
    }

    /**
     * Previous and next record in the list table's filtered, ordered set, each opening this page
     * for its neighbour. Place it in content().
     */
    protected function recordNavigation(): RecordNavigation
    {
        $resource = $this->resource($this->request());
        $page = $this instanceof EditRecord ? 'edit' : 'view';

        return RecordNavigation::make()
            ->table($resource::getTable())
            ->record($this->getRecord())
            ->url(static fn (string $key): string => $resource::getUrl($page, ['record' => $key]));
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

        $record = $resource::resolveRecord($key);

        $resource::assertWithinParent($record);

        return $record;
    }
}
