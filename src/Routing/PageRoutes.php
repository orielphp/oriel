<?php

declare(strict_types=1);

namespace Oriel\Oriel\Routing;

use Illuminate\Routing\Route;

/**
 * A page's three routes: its GET, the POST a reactive form's state goes to for re-evaluation, and
 * the GET an async select's search goes to. It exists so they cannot be configured apart:
 * returning the GET route would let `->middleware('auth')` protect the page and leave the two
 * endpoints, which rebuild the page's content, open. Every method forwards to all three.
 *
 * The name is the one asymmetry: the page takes the author's name, the URL an application links
 * to, and each endpoint takes it suffixed, so it stays addressable without colliding with the
 * page's own `route()` calls.
 */
final readonly class PageRoutes
{
    public function __construct(
        public Route $page,
        public Route $reactive,
        public Route $options,
    ) {}

    /** @return list<Route> */
    private function all(): array
    {
        return [$this->page, $this->reactive, $this->options];
    }

    /**
     * @param  array<string>|string  $middleware
     */
    public function middleware(array|string $middleware): self
    {
        foreach ($this->all() as $route) {
            $route->middleware($middleware);
        }

        return $this;
    }

    public function name(string $name): self
    {
        $this->page->name($name);
        $this->reactive->name($name.'.oriel-reactive');
        $this->options->name($name.'.oriel-options');

        return $this;
    }

    /**
     * @param  array<string, string>|string  $name
     */
    public function where(array|string $name, ?string $expression = null): self
    {
        foreach ($this->all() as $route) {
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
            foreach ($this->all() as $route) {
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
        foreach ($this->all() as $route) {
            $route->withoutMiddleware($middleware);
        }

        return $this;
    }
}
