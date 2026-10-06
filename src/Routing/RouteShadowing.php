<?php

declare(strict_types=1);

namespace Oriel\Oriel\Routing;

use Illuminate\Support\Facades\Route;
use LogicException;

/**
 * Laravel keeps two routes whose URIs differ only in parameter names and answers every request with
 * the first registered, so a manager and a nested resource on one relationship slug would silently
 * swap each other's hooks, requests and policies. Refused at registration instead.
 */
final class RouteShadowing
{
    public static function assertFree(string $method, string $uri, string $registering, string $owner): void
    {
        $shape = self::shape($uri);

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array($method, $route->methods(), true) && self::shape($route->uri()) === $shape && ! self::ownedBy($route, $owner)) {
                throw new LogicException(sprintf('%s would register %s /%s, which an existing route (%s) already answers: the two differ only in parameter names, so one would shadow the other. Give them different slugs or prefixes.', $registering, $method, ltrim($uri, '/'), $route->getName() ?? $route->uri()));
            }
        }
    }

    private static function ownedBy(\Illuminate\Routing\Route $route, string $owner): bool
    {
        return in_array($owner, [$route->defaults['relationManager'] ?? null, $route->defaults['resource'] ?? null], true);
    }

    private static function shape(string $uri): string
    {
        return trim((string) preg_replace('/\{[^}]+\}/', '{}', $uri), '/');
    }
}
