<?php

declare(strict_types=1);

namespace Oriel\Oriel\Routing;

use Illuminate\Routing\Route;

/**
 * The routes a feature answers, configured together as PageRoutes does a page's two: middleware
 * applied to one route and not its siblings would protect the submit and leave the upload open.
 *
 * `name()` is the one asymmetry: the first route takes the author's name and each sibling takes it
 * suffixed with its own key.
 */
final readonly class RouteGroup
{
    /**
     * @param  array<string, Route>  $routes  The suffix each route's name takes, empty for the bare name.
     */
    public function __construct(private array $routes) {}

    /**
     * @param  array<string>|string  $middleware
     */
    public function middleware(array|string $middleware): self
    {
        foreach ($this->routes as $route) {
            $route->middleware($middleware);
        }

        return $this;
    }

    public function name(string $name): self
    {
        foreach ($this->routes as $suffix => $route) {
            $route->name($suffix === '' ? $name : $name.'.'.$suffix);
        }

        return $this;
    }

    /**
     * @param  array<string, string>|string  $name
     */
    public function where(array|string $name, ?string $expression = null): self
    {
        foreach ($this->routes as $route) {
            $route->where($name, $expression);
        }

        return $this;
    }

    /**
     * @param  array<string, mixed>|string  $key
     */
    public function defaults(array|string $key, mixed $value = null): self
    {
        foreach (is_array($key) ? $key : [$key => $value] as $name => $default) {
            foreach ($this->routes as $route) {
                $route->defaults($name, $default);
            }
        }

        return $this;
    }

    /**
     * @param  array<string>|string  $middleware
     */
    public function withoutMiddleware(array|string $middleware): self
    {
        foreach ($this->routes as $route) {
            $route->withoutMiddleware($middleware);
        }

        return $this;
    }
}
