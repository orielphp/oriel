<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Stack;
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
    /**
     * Filament v5 parity (`BasePage`): left unset, `getTitle()` falls back to
     * a headline of the class basename.
     */
    protected static ?string $title = null;

    private ?Request $requestInstance = null;

    public function __invoke(Request $request): Response
    {
        $this->requestInstance = $request;

        $component = config('oriel.inertia.page_component', 'OrielPage');

        if (! is_string($component)) {
            throw new RuntimeException('The "oriel.inertia.page_component" config value must be a string.');
        }

        return Inertia::render($component, [
            'envelope' => $this->envelope(),
            'title' => $this->getTitle(),
            ...$this->extraProps(),
        ]);
    }

    /**
     * The ADR-0021 envelope: `content()` wrapped in an implicit root
     * `Stack::make()->gap(6)`, the framework default that removes the outer
     * `Stack::make()->schema([...])` ceremony every page previously
     * repeated. Public so a parity test can assert the built tree without an
     * HTTP round trip, and because rebuilding a page's table server-side
     * (select-all-matching, ADR-0021 D7) is a real second consumer.
     */
    public function envelope(): Envelope
    {
        return Envelope::make(
            Stack::make()->gap(6)->schema($this->content())
        );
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
