<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Http\Request;
use Oriel\Oriel\Resources\Resource;
use RuntimeException;

/**
 * The generic page classes resolve their resource from the "resource" route default
 * Resource::routes() stamps on every route. The request is a parameter rather than Page::request()
 * because the mutation handlers (store, update, destroy) are invoked as plain controller methods,
 * not through Page::__invoke. Every page method asks for its resource first, so a nested
 * resource's parent boundary is entered here, before anything of the child is read.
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

        $resource::enterParentBoundary();

        return $resource;
    }
}
