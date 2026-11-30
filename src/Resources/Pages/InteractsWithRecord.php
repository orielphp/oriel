<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use RuntimeException;
use WeakMap;

/**
 * The record a view or edit page acts on, resolved from the raw {record} route parameter through
 * the resource's resolveRecord() (findOrFail, so a missing record 404s like implicit binding).
 * getRecord() is how a header widget reaches the record.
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
     * title case model label, as v5's.
     */
    public function getRecordTitle(): string
    {
        $resource = $this->resource($this->request());

        return $resource::hasRecordTitle()
            ? $resource::getRecordTitle($this->getRecord())
            : $resource::getTitleCaseModelLabel();
    }

    /** v5's (`Resources/Pages/Concerns/InteractsWithRecord.php:156-159`): an action outside a table is titled by the page's record. */
    public function getDefaultActionRecordTitle(Action $action): ?string
    {
        return $this->getRecordTitle();
    }

    /** v5's (`Resources/Pages/Concerns/InteractsWithRecord.php:161-167`): a delete of the record leaves for the list. */
    public function getDefaultActionSuccessRedirectUrl(Action $action): ?string
    {
        return $action instanceof DeleteAction || $action instanceof ForceDeleteAction
            ? $this->resource($this->request())::getUrl('index')
            : null;
    }

    /**
     * @return array{record: Model, resource: class-string<resource>}
     */
    #[\Override]
    public function getSubNavigationParameters(): array
    {
        return ['record' => $this->getRecord(), 'resource' => $this->resource($this->request())];
    }

    /**
     * This record page's url for the record, when the resource declares it under a name and the
     * reader may open it.
     *
     * @param  array<string, mixed>  $parameters
     * @param  Closure(class-string<resource>, Model): bool  $allows
     */
    protected static function recordPageUrl(array $parameters, Closure $allows): ?string
    {
        $resource = $parameters['resource'] ?? null;
        $record = $parameters['record'] ?? null;

        if (! is_string($resource) || ! is_subclass_of($resource, Resource::class) || ! $record instanceof Model || ! static::shouldRegisterNavigation()) {
            return null;
        }

        $name = array_search(static::class, $resource::getPages(), true);

        return is_string($name) && $allows($resource, $record) ? $resource::routeUrl($name, ['record' => $record]) : null;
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
