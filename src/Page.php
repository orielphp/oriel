<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Routing\PageRoutes;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Concerns\WalksSerializedNodes;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\Support\FormState;
use RuntimeException;

/**
 * ADR-0021: an invokable, single-action controller that owns the ceremony a
 * screen otherwise repeats: instantiate the schema, wrap it in
 * `Envelope::make`, and hand it to Inertia. An application extends this
 * class, authors its content as a flat sibling list, and binds it to a route
 * as a plain invokable controller (`Route::get('/users', UsersPage::class)`);
 * standard Laravel owns middleware and authorization on that route.
 */
abstract class Page
{
    use WalksSerializedNodes;

    /**
     * Filament v5 parity (`BasePage`): left unset, `getTitle()` falls back to
     * a headline of the class basename.
     */
    protected static ?string $title = null;

    private ?Request $requestInstance = null;

    /**
     * The reserved prop name regions travel under (ADR-0039 R1). Reserved
     * rather than merely conventional: `extraProps()` may not use it, because
     * a region's whole addressing scheme is the dotted path `regions.<name>`.
     */
    public const string REGIONS_PROP = 'regions';

    /**
     * The payload key a reactive re-evaluation travels under (ADR-0048 D1).
     *
     * Reserved, like REGIONS_PROP, and underscore-prefixed for the same reason the
     * row-level `_key` / `_url` pair is: it names a framework channel rather than
     * an application field, so it cannot collide with a form field of the same
     * name. A request carrying it is a re-evaluation; one that does not is an
     * ordinary visit, and the page behaves exactly as it did before this record.
     */
    public const string REACTIVE_KEY = '_oriel_reactive';

    /**
     * The path segment a page's re-evaluation endpoint hangs off (ADR-0048 D1).
     *
     * A SEPARATE URI rather than the page's own URI under POST, which was the
     * first design and does not survive contact with a real application: the
     * playground registers `GET oriel-form` for the page and `POST oriel-form`
     * for the submit, so a re-evaluation posted to the page URL would have been
     * handled by the form's own controller, which stores a record. Sharing a URI
     * across verbs is ordinary Laravel and Oriel does not get to forbid it.
     *
     * Underscore-prefixed for the same reason REACTIVE_KEY is: it marks a
     * framework path rather than an application one.
     */
    public const string REACTIVE_SEGMENT = '_oriel/reactive';

    /**
     * Registers a page: its own GET, plus the POST a reactive form's state goes to
     * for re-evaluation (ADR-0048 D1).
     *
     * BOTH routes point at the SAME Page class, which is what keeps ADR-0039's
     * objection to a dedicated route answered. What that record refused was an
     * endpoint that "re-derives auth, middleware, and request-reading concerns the
     * page already owns"; this re-derives none of them, because the page IS the
     * handler and reads the request through its own `request()`.
     *
     * It returns a REGISTRAR rather than the GET route, and that is a security
     * decision rather than an ergonomic one. Returning one route would let
     * `Page::route(...)->middleware('auth')` protect the page while leaving the
     * re-evaluation endpoint open, and that endpoint rebuilds the page's content,
     * so it would be a way to read a page you cannot visit. The registrar applies
     * every call to both, so the two stacks cannot diverge by omission.
     *
     * @param  class-string<Page>  $page
     */
    public static function route(string $uri, string $page, ?string $name = null): PageRoutes
    {
        $routes = new PageRoutes(
            RouteFacade::get($uri, $page),
            RouteFacade::post(rtrim($uri, '/').'/'.self::REACTIVE_SEGMENT, $page),
        );

        return $name === null ? $routes : $routes->name($name);
    }

    public function __invoke(Request $request): Response
    {
        $this->requestInstance = $request;

        $component = config('oriel.inertia.page_component', 'OrielPage');

        if (! is_string($component)) {
            throw new RuntimeException('The "oriel.inertia.page_component" config value must be a string.');
        }

        $extra = $this->extraProps();

        if (array_key_exists(self::REGIONS_PROP, $extra)) {
            throw new RuntimeException(sprintf(
                '%s::extraProps() declares the reserved "%s" prop. Regions are declared through regions(); rename the extra prop.',
                static::class,
                self::REGIONS_PROP,
            ));
        }

        return Inertia::render($component, [
            // A CLOSURE, not a built envelope (ADR-0039 R1). Inertia filters
            // before it resolves, so on an `only: ['regions.tasks']` visit this
            // closure never runs and content() is never built: no parent form,
            // no fill, none of its queries. That is the entire cost saving, and
            // it only holds because `envelope` is a SIBLING of `regions` rather
            // than its parent. An intermediate closure would be invoked to
            // reach a leaf beneath it and would then ship its whole subtree
            // (verified against inertia-laravel PropsResolver::resolveProps).
            'envelope' => fn (): Envelope => $this->envelope(),
            'title' => $this->getTitle(),
            ...$this->regionProps(),
            ...$extra,
        ]);
    }

    /**
     * The ADR-0021 envelope: `content()` wrapped in an implicit root
     * `Stack::make()->gap(6)`, the framework default that removes the outer
     * `Stack::make()->schema([...])` ceremony every page previously
     * repeated. Public so a parity test can assert the built tree without an
     * HTTP round trip, and because rebuilding a page's table server-side
     * (select-all-matching, ADR-0021 D7) is a real second consumer.
     *
     * The declared region names travel with it so serialization can check the
     * placeholders against them in both directions (ADR-0039 R2).
     */
    public function envelope(): Envelope
    {
        $content = $this->content();

        $this->prepareReactiveForms($content);

        return Envelope::make(
            Stack::make()->gap(6)->schema($content),
            array_keys($this->regions()),
        );
    }

    /**
     * Wires every form in the page's content for reactivity (ADR-0048 D1): the
     * re-evaluation endpoint is this page's own URL, and on a re-evaluation
     * request the posted state and the path that changed are handed to the form
     * so its conditions and hooks see them.
     *
     * Automatic rather than opt-in per form, because the two things a form needs
     * here are facts about the page rather than choices about the form: which URL
     * rebuilds this schema, and what state this request carries.
     *
     * But only for a form that has something to re-evaluate. Marking every form was
     * the first design and the full browser suite caught it: a `live(onBlur: true)`
     * field on a form with no conditions began doing a round trip on every blur,
     * which buys nothing and changed the timing two shipped demos assert. So the
     * form is asked first, and one with no closure condition and no hook serializes
     * exactly as it did before this record.
     *
     * @param  array<Component>  $content
     */
    private function prepareReactiveForms(array $content): void
    {
        // Reads the request instance directly rather than through request(),
        // which throws when the page was not invoked as a controller. envelope()
        // is documented as callable without an HTTP round trip (a parity test
        // asserts the built tree, and ADR-0021 D7 rebuilds a table server side),
        // and with no request there is neither a URL to re-evaluate against nor
        // state to re-evaluate with, so the honest answer is to wire nothing.
        // That also keeps this record additive for both of those callers.
        $request = $this->requestInstance;

        if ($request === null) {
            return;
        }

        // The endpoint is the page's URL plus the reactive segment. On a
        // re-evaluation the request is already AT that endpoint, so the segment is
        // stripped back off before it is re-emitted: otherwise each round trip
        // would append another copy and the second interaction would 404.
        $base = preg_replace('#/'.preg_quote(self::REACTIVE_SEGMENT, '#').'$#', '', $request->url()) ?? $request->url();
        $url = $base.'/'.self::REACTIVE_SEGMENT;

        $payload = $request->input(self::REACTIVE_KEY);
        $state = null;

        if (is_array($payload)) {
            $rawState = $payload['state'] ?? [];
            $updated = $payload['updated'] ?? null;

            $state = FormState::make(
                is_array($rawState) ? $rawState : [],
                is_string($updated) ? $updated : null,
            );
        }

        $verified = false;

        foreach ($content as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                if (! $descendant instanceof Form) {
                    continue;
                }

                if (! $descendant->needsReactiveEvaluation()) {
                    continue;
                }

                // Verified ONCE, and only when a form actually needs the
                // endpoint, so a page with no reactive field pays nothing.
                if (! $verified) {
                    self::assertReactiveEndpointIsRouted($url);
                    $verified = true;
                }

                $descendant->reactive($url);

                if ($state !== null) {
                    $descendant->state($state);
                }
            }
        }
    }

    /**
     * Refuses a reactive form whose re-evaluation endpoint nothing will answer.
     *
     * The URL is derived from the request by string arithmetic, so it is a
     * CLAIM about the route table rather than a reading of it, and until
     * 2026-08-07 nothing checked the claim: Resource::routes() registered its
     * page GETs bare while this method advertised the endpoint anyway, so every
     * resource create and edit form carrying a reactive trigger 404'd on the
     * reader's first interaction. Registering the twin fixes the case that
     * existed; this makes the next one impossible to ship silently, which is
     * the ADR-0039 guardRegionIdentity shape (a derived name is enforced where
     * it is derived, not documented and hoped for).
     *
     * Matching is done without binding: RouteCollection::match() would call
     * bind() on the matched route and mutate shared state during serialization.
     */
    private static function assertReactiveEndpointIsRouted(string $url): void
    {
        $probe = Request::create($url, 'POST');

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (in_array('POST', $route->methods(), true) && $route->matches($probe)) {
                return;
            }
        }

        throw new RuntimeException(sprintf(
            'A reactive form on this page posts state to %s, and no POST route answers it, so re-evaluation would 404 on the first interaction. Register the page through Page::route(), which pairs the GET with its %s twin, or register the twin beside your own route.',
            $url,
            self::REACTIVE_SEGMENT,
        ));
    }

    /**
     * The page's regions: a map of region name to a factory returning that
     * region's content, as the same flat sibling list `content()` returns
     * (ADR-0039 R1b).
     *
     * Declaring one is opt-in and empty by default, which is the additivity
     * proof: a page that declares none serializes byte-identically to before
     * this record, and emits no `regions` prop at all.
     *
     * The factory is deliberately separate from `content()`, where a matching
     * `Region::make($name)` placeholder marks the render position. One
     * declaration inside `content()` would read better and save nothing:
     * resolving any region would mean running `content()`, so the rest of the
     * page would be rebuilt on every region reload, which is the cost this
     * exists to avoid.
     *
     * @return array<string, callable(): array<Component>>
     */
    protected function regions(): array
    {
        return [];
    }

    /**
     * The `regions` prop, or nothing when the page declares no region.
     *
     * The outer value is a PLAIN ARRAY whose leaves are closures, and it has to
     * stay that way: Inertia recurses through plain arrays applying the partial
     * filter per key, so a sibling region's closure is skipped, but the moment a
     * level is itself a closure the filter stops applying beneath it.
     *
     * @return array<string, array<string, callable(): list<array<string, mixed>>>>
     */
    private function regionProps(): array
    {
        $regions = $this->regions();

        if ($regions === []) {
            return [];
        }

        $props = [];

        foreach (array_keys($regions) as $name) {
            Region::assertValidName($name);

            $props[$name] = fn (): array => $this->regionNodes($name);
        }

        return [self::REGIONS_PROP => $props];
    }

    /**
     * One region's serialized content. Visibility is applied here exactly as a
     * container applies it to its children (ADR-0017 D3): an invisible
     * component's subtree is never evaluated.
     *
     * @return list<array<string, mixed>>
     */
    private function regionNodes(string $name): array
    {
        $factory = $this->regions()[$name] ?? throw new RuntimeException(sprintf(
            '%s has no region named "%s".',
            static::class,
            $name,
        ));

        // Deliberately widened from the declared array<Component>: the value
        // comes from author code, so the element check below is a real runtime
        // guard rather than a tautology, and it earns a legible error instead of
        // a "call to isVisible() on string" further down.
        /** @var array<mixed> $components */
        $components = $factory();

        $nodes = [];

        foreach ($components as $component) {
            if (! $component instanceof Component) {
                throw new RuntimeException(sprintf(
                    'The "%s" region of %s must return a list of components, the same flat sibling list content() returns.',
                    $name,
                    static::class,
                ));
            }

            if ($component->isVisible()) {
                $nodes[] = $component->toNode();
            }
        }

        $this->guardRegionIdentity($name, $nodes);

        return $nodes;
    }

    /**
     * A region's name IS its table's query string identity (ADR-0039 R2), so
     * the two can never drift into a table whose state nests under one name
     * while its reloads address another.
     *
     * @param  list<array<string, mixed>>  $nodes
     */
    private function guardRegionIdentity(string $name, array $nodes): void
    {
        foreach ($nodes as $node) {
            foreach (self::propsOfType($node, 'table') as $props) {
                $identifier = $props['queryStringIdentifier'] ?? null;

                if (! is_string($identifier)) {
                    throw new RuntimeException(sprintf(
                        'The table in the "%s" region of %s declares no queryStringIdentifier(). A region reloads by name, so its table must carry that name as its state identity; set queryStringIdentifier(\'%s\').',
                        $name,
                        static::class,
                        $name,
                    ));
                }

                if ($identifier !== $name) {
                    throw new RuntimeException(sprintf(
                        'The table in the "%s" region of %s declares queryStringIdentifier("%s"). Its state would nest under one name while its reloads addressed another; the two must match.',
                        $name,
                        static::class,
                        $identifier,
                    ));
                }
            }
        }
    }

    /**
     * The page body as a flat sibling list, mirroring Filament v5's
     * `content(Schema $schema): Schema`: an ordered container of sibling
     * components with no forced single root. The base class supplies that
     * root (see envelope()); an author who needs a different one returns a
     * single-element list holding their own container.
     *
     * @return array<Component>
     */
    abstract protected function content(): array;

    public function getTitle(): string
    {
        return static::$title ?? Str::headline(class_basename(static::class));
    }

    /**
     * Extra props merged into the Inertia response beside `envelope` and
     * `title`. Empty by default; override for a one-off prop such as a
     * breadcrumb trail.
     *
     * @return array<string, mixed>
     */
    protected function extraProps(): array
    {
        return [];
    }

    /**
     * The request `__invoke` stashed. `content()` and other page code read
     * request state through this accessor rather than a method parameter,
     * matching Filament's `content(Schema $schema)` signature.
     */
    protected function request(): Request
    {
        return $this->requestInstance ?? throw new RuntimeException(sprintf(
            '%s::request() was called before the page was invoked as a controller.',
            static::class,
        ));
    }
}
