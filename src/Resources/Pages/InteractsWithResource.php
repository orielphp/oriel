<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Http\Request;
use Oriel\Oriel\Resources\Resource;
use RuntimeException;

/**
 * ADR-0029: the generic shipped page classes resolve which resource they act
 * for from the "resource" route default Resource::routes() stamps on every
 * route. The request is a parameter rather than the Page::request() accessor
 * because the mutation handlers (store/update/destroy) are invoked as plain
 * controller methods, not through Page::__invoke.
 */
trait InteractsWithResource
{
    /**
     * @return class-string<resource>
     */
    protected function resource(Request $request): string
    {
        $resource = $request->route('resource');

        if (! is_string($resource) || ! is_subclass_of($resource, Resource::class)) {
            throw new RuntimeException(sprintf(
                '%s expects a "resource" route default naming a %s subclass; register the route through YourResource::routes().',
                static::class,
                Resource::class,
            ));
        }

        return $resource;
    }
}
