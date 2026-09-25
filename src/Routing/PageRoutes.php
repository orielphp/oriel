<?php

declare(strict_types=1);

namespace Oriel\Oriel\Routing;

use Illuminate\Routing\Route;

/**
 * A page's two routes: its GET and the POST a reactive form's state goes to for re-evaluation. It
 * exists so the two cannot be configured apart: returning the GET route would let
 * `->middleware('auth')` protect the page and leave the endpoint, which rebuilds the page's
 * content, open. Every method forwards to both.
 *
 * The name is the one asymmetry: the GET takes the author's name, the URL an application links to,
 * and the POST takes it suffixed, so it stays addressable without colliding with the page's own
 * `route()` calls.
 */
final readonly class PageRoutes
{
    public function __construct(
        public Route $page,
        public Route $reactive,
    ) {}

    /**
     * @param  array<string>|string  $middleware
     */
    public function middleware(array|string $middleware): self
    {
        $this->page->middleware($middleware);
        $this->reactive->middleware($middleware);

        return $this;
    }

    public function name(string $name): self
    {
        $this->page->name($name);
        $this->reactive->name($name.'.oriel-reactive');

        return $this;
    }

    /**
     * @param  array<string, string>|string  $name
     */
    public function where(array|string $name, ?string $expression = null): self
    {
        $this->page->where($name, $expression);
        $this->reactive->where($name, $expression);

        return $this;
    }

    /**
     * @param  array<string, mixed>|string  $key
     */
    public function defaults(array|string $key, mixed $value = null): self
    {
        foreach (is_array($key) ? $key : [$key => $value] as $name => $default) {
            $this->page->defaults($name, $default);
            $this->reactive->defaults($name, $default);
        }

        return $this;
    }

    /**
     * @param  array<string>|string  $middleware
     */
    public function withoutMiddleware(array|string $middleware): self
    {
        $this->page->withoutMiddleware($middleware);
        $this->reactive->withoutMiddleware($middleware);

        return $this;
    }
}
