<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Resources\Resource;
use RuntimeException;

/**
 * The record a view or edit page acts on, resolved from the raw {record}
 * route parameter through the resource's resolveRecord() (findOrFail, so a
 * missing record 404s exactly like implicit binding). getRecord() is v5's
 * `InteractsWithRecord::getRecord()`, which is how a header widget reaches
 * the record (ADR-0100 D1).
 */
trait InteractsWithRecord
{
    private ?Model $record = null;

    public function getRecord(): Model
    {
        return $this->record ??= $this->record($this->resource($this->request()), $this->request());
    }

    /**
     * The mutation handlers are plain controller methods, so they pass their
     * own request rather than reaching for Page::request().
     *
     * @param  class-string<resource>  $resource
     */
    protected function record(string $resource, Request $request): Model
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
