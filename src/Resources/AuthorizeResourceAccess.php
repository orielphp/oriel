<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one gate on every route `Resource::routes()` and a relation manager's `routes()` register for
 * a resource: the resource model's `viewAny`, asked after the parent boundary, as v5's
 * `authorizeResourceAccess()` asks it on mount and on every later request to each resource page
 * (ADR-0155).
 *
 * An application's own route beside a resource takes the same gate with the resource as the
 * parameter, `AuthorizeResourceAccess::class.':'.ProjectResource::class`, which a route group can
 * carry. The route's "resource" default, which the resource's own routes set, still works; a route
 * that names two different resources is a configuration error and throws.
 */
final class AuthorizeResourceAccess
{
    /**
     * @param  Closure(Request): Response  $next
     * @param  class-string<\Oriel\Oriel\Resources\Resource>|null  $parameter
     */
    public function handle(Request $request, Closure $next, ?string $parameter = null): Response
    {
        $route = $request->route();
        $name = $route?->getName() ?? $request->path();
        $default = $request->route('resource');

        if ($parameter !== null && ! (class_exists($parameter) && is_subclass_of($parameter, Resource::class))) {
            throw new InvalidArgumentException(sprintf('Route "%s" gives %s the parameter "%s", which is not a Resource class.', $name, self::class, $parameter));
        }

        if ($parameter !== null && is_string($default) && $default !== $parameter) {
            throw new LogicException(sprintf('Route "%s" gives %s the resource %s as its parameter and %s as its "resource" default; name one.', $name, self::class, $parameter, $default));
        }

        /** @var class-string<\Oriel\Oriel\Resources\Resource> $resource */
        $resource = $parameter ?? $default ?? throw new LogicException(sprintf('Route "%s" has %s but names no resource: pass it as the parameter or set the "resource" default.', $name, self::class));

        $resource::enterParentBoundary();

        PolicyCheck::authorize('viewAny', $resource::getModel());

        return $next($request);
    }
}
