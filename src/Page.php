<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Concerns\WalksSerializedNodes;
use Oriel\Oriel\Schema\Envelope;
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
        return Envelope::make(
            Stack::make()->gap(6)->schema($this->content()),
            array_keys($this->regions()),
        );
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
