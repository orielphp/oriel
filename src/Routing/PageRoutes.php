<?php

declare(strict_types=1);

namespace Oriel\Oriel\Routing;

use Illuminate\Routing\Route;

/**
 * The pair of routes a page needs since ADR-0048: its own GET, and the POST a
 * reactive form's state goes to for re-evaluation.
 *
 * It exists so that the two cannot be configured apart. `Page::route()` could have
 * returned the GET route and let Laravel's own fluent API take over, but then
 * `Page::route(...)->middleware('auth')` would have protected the page and left
 * the re-evaluation endpoint open, and that endpoint rebuilds the page's content:
 * it would have been a way to read a page you are not allowed to visit. Every
 * method here forwards to BOTH routes, so a middleware stack is a property of the
 * page rather than of whichever route the author happened to be holding.
 *
 * The name is the one asymmetry, and deliberately so: the GET route takes the
 * author's name, because that is the URL an application generates and links to,
 * and the POST takes it suffixed, because a name it can be referred to by is
 * occasionally useful and a collision with the page's own name would break every
 * existing `route()` call.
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
