<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one gate on every route `Resource::routes()` and a relation manager's `routes()` register for
 * a resource: the resource model's `viewAny`, asked after the parent boundary, as v5's
 * `authorizeResourceAccess()` asks it on mount and on every later request to each resource page
 * (ADR-0155).
 */
final class AuthorizeResourceAccess
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var class-string<\Oriel\Oriel\Resources\Resource> $resource */
        $resource = $request->route('resource');

        $resource::enterParentBoundary();

        PolicyCheck::authorize('viewAny', $resource::getModel());

        return $next($request);
    }
}
