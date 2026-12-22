<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Closure;
use Illuminate\Auth\Access\Response as AuthorizationResponse;
use Illuminate\Contracts\Http\Kernel as KernelContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\OptionalProp;
use Inertia\Rescuable;
use Inertia\Response;
use Inertia\Support\Header;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Actions\ActionStatus;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Clusters\Cluster;
use Oriel\Oriel\Http\Precognition;
use Oriel\Oriel\Http\PreloadFamilies;
use Oriel\Oriel\Http\SkipUnchangedSessionWrite;
use Oriel\Oriel\Navigation\Concerns\HasNavigation;
use Oriel\Oriel\Navigation\NavigationGroup;
use Oriel\Oriel\Navigation\NavigationItem;
use Oriel\Oriel\Navigation\OrielNavigation;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Pages\ReactivePayload;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Routing\PageRoutes;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Concerns\WalksSerializedNodes;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Entries\Entry;
use Oriel\Oriel\Schema\Enums\DeferTrigger;
use Oriel\Oriel\Schema\Enums\TableRegion;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\Support\DeferredRegion;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\OptionsRequest;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use Oriel\Oriel\Support\OrielView;
use Oriel\Oriel\Support\PanelsRenderHook;
use Oriel\Oriel\Support\PersistedTableState;
use Oriel\Oriel\Support\TablesRenderHook;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use WeakMap;

/**
 * An invokable, single-action controller owning the ceremony a screen otherwise repeats: build the
 * schema, wrap it in `Envelope::make`, hand it to Inertia. An application authors its content as a
 * flat sibling list and binds the class to a route (`Route::get('/users', UsersPage::class)`);
 * Laravel owns middleware and authorization on that route.
 */
abstract class Page implements HasMiddleware
{
    use HasNavigation;
    use ResolvesChrome;
    use WalksSerializedNodes;

    /**
     * Left unset, `getTitle()` falls back to a headline of the class basename without its `Page`
     * suffix, so `UsersPage` reads "Users".
     */
    protected static ?string $title = null;

    /** v5's `$maxContentWidth`: this page's content width in the shell, else the shell's own (7xl by default). */
    protected Width|string|null $maxContentWidth = null;

    private ?Request $requestInstance = null;

    private bool $visiting = false;

    /** @var WeakMap<Request, array<string, mixed>>|null */
    private ?WeakMap $builtThisRequest = null;

    /** The Inertia component this page renders, which is what a partial reload names. */
    private ?string $pageComponent = null;

    /** Whether this page's options endpoint is routed, asked once per request. */
    private ?bool $optionsRouted = null;

    private ?bool $callRouted = null;

    /**
     * Reserved: `extraProps()` may not use it, because a region is addressed by the dotted path
     * `regions.<name>`.
     */
    public const string REGIONS_PROP = 'regions';

    /**
     * A key under `regions` on every response that carries it, so the map never encodes as `[]`:
     * Inertia's client deep-merges a partial's `regions` over the page's only when both are
     * objects, and an empty array (a reload whose every region was rescued) would replace the map
     * and drop the regions already drawn. Outside the region name pattern, so no region can take
     * it.
     */
    public const string REGIONS_PLACEHOLDER = '_oriel';

    /**
     * The payload key a reactive re-evaluation travels under. Reserved like REGIONS_PROP and
     * underscore-prefixed like the row `_key` and `_url` pair, so it cannot collide with a form
     * field of the same name. A request carrying it is a re-evaluation; one without is an ordinary
     * visit.
     */
    public const string REACTIVE_KEY = '_oriel_reactive';

    /**
     * The path segment a page's re-evaluation endpoint hangs off. A separate URI rather than the
     * page's own URI under POST, because an application may register a POST on the page's URI for
     * its own submit (the playground's `oriel-form` does), and a re-evaluation posted there would
     * store a record. Underscore-prefixed as a framework path.
     */
    public const string REACTIVE_SEGMENT = '_oriel/reactive';

    /**
     * The path segment a page's options endpoint hangs off: a GET answering an async select or
     * filter's search with the resource options route's pairs, by field name, then region.
     */
    public const string OPTIONS_SEGMENT = '_oriel/options';

    /**
     * The path segment a page's columns endpoint hangs off: a POST carrying a table's column state
     * to its persistColumnsUsing() save, by table id, then region.
     */
    public const string COLUMNS_SEGMENT = '_oriel/columns';

    public const string COLUMNS_TABLE = 'orielTable';

    /**
     * The path segment a page's tab badges endpoint hangs off: a GET answering a table's
     * lazyLoadedBadge() tabs, by table id, then region (ADR-0157).
     */
    public const string TAB_BADGES_SEGMENT = '_oriel/tab-badges';

    public const string COLUMNS_REGION = self::OPTIONS_REGION;

    /**
     * The path segment a page's call route hangs off: a POST running an action's action() closure,
     * by the action's key, then the row's key for an action that names its row (ADR-0170).
     */
    public const string CALL_SEGMENT = '_oriel/call';

    public const string CALL_ACTION = 'orielAction';

    public const string CALL_RECORD = 'orielRecord';

    /** The query string member naming the declared region a called action is drawn in. */
    public const string CALL_REGION = 'region';

    /** The query string member marking a called action as a table's bulk action, v5's `bulk` context: a table keeps its bulk actions' keys apart from its other actions'. */
    public const string CALL_BULK = 'bulk';

    /**
     * The query string member marking a called action as a table's, drawn only where a page action
     * shares its key: v5 resolves a page's own actions apart from its table's.
     */
    public const string CALL_TABLE = 'table';

    /**
     * The query string member marking a called action as a repeater's or builder's item action,
     * whose call posts its form's state naming the field and the item (ADR-0172).
     */
    public const string CALL_ITEM = 'item';

    /**
     * The query string member naming, by its position among the scope's forms with no key, action
     * or saveUsing() url, the form an item action's call posts the state of.
     */
    public const string CALL_FORM = 'form';

    /**
     * The query member naming, as a JSON list, the key of every row a call's path passes through
     * outside the nearest table: the rows whose modals draw a table holding the action.
     */
    public const string CALL_OUTER = 'outer';

    /** What the renderer fills with that list in a call url, as it fills a row's `{key}`. */
    public const string OUTER_PLACEHOLDER = '{outer}';

    /**
     * Route parameter names no page URI is likely to hold: the page's own parameters sit beside
     * them.
     */
    public const string OPTIONS_FIELD = 'orielField';

    public const string OPTIONS_REGION = 'orielRegion';

    /**
     * The reserved prop a modal's re-evaluation is answered under: the one action the payload
     * names, re-serialized against the modal's posted state. Optional, so it is absent from
     * ordinary responses, and a sibling of the envelope, so no page form is built while a modal
     * re-evaluates. Reserved like REGIONS_PROP.
     */
    public const string ACTION_SCOPE_PROP = 'actionScope';

    /**
     * The payload member naming the action a re-evaluation answers, beside `state` and `updated`.
     * Absent on a page form's own re-evaluation, which is how the two are told apart.
     */
    public const string REACTIVE_ACTION_KEY = 'action';

    /**
     * The payload member naming the region a modal's action sits in, absent for an action in the
     * page's content. Only the named scope is built, so a key need only be unique within one.
     */
    public const string REACTIVE_REGION_KEY = 'region';

    /**
     * The payload member naming the row a row action's modal was opened from, whose record the
     * modal is drawn against. Resolved through the table's own query, so it names only a row the
     * table can show.
     */
    public const string REACTIVE_RECORD_KEY = 'record';

    /**
     * Every outer row of a modal two or more row modals down, outermost first, as the call route's
     * `outer` carries them.
     */
    public const string REACTIVE_OUTER_RECORDS_KEY = 'outerRecords';

    /**
     * The payload member carrying a nested modal's chain, nearest first, each `{key, state}`: what
     * the reader has typed in the modals it is drawn inside. Only state is taken from it; the page
     * resolves the parents themselves from its own walk.
     */
    public const string REACTIVE_PARENTS_KEY = 'parents';

    /**
     * The payload member naming, until a nested modal's first answer lands, the fields that still
     * hold what the renderer seeded at first paint. A default drawn from the parents is written
     * into exactly those: only the renderer knows its own seeds.
     */
    public const string REACTIVE_OPENING_KEY = 'opening';

    /**
     * The payload member, a literal true, marking a nested action's mount pass: sent on its click
     * before its modal opens, it runs the action's `mountUsing()`, whose failure declines the open.
     */
    public const string REACTIVE_MOUNTING_KEY = 'mounting';

    /**
     * The payload member naming the page form a re-evaluation answers: its key, or its action when
     * it has none. The posted state belongs to that form alone, so a payload naming no form
     * reaches none, and two reactive forms one name would address are refused.
     */
    public const string REACTIVE_FORM_KEY = 'form';

    /**
     * The payload member naming the action a click sent this pass for, `{action, field?, item?}`: an
     * action in the form, or an item action with its field and the item's position, whose closure
     * writes form state.
     */
    public const string REACTIVE_CALL_KEY = 'call';

    /**
     * The reserved prop a page form's re-evaluation is answered under, beside an envelope that
     * stays unbuilt: the page form's counterpart of ACTION_SCOPE_PROP.
     */
    public const string FORM_SCOPE_PROP = 'formScope';

    /**
     * The shared prop `OrielNavigation::share()` adds. Reserved so a page's `extraProps()`, which
     * Inertia merges over shared props, cannot shadow it.
     */
    public const string NAVIGATION_PROP = 'orielNavigation';

    /** The page prop carrying `getBreadcrumbs()`, a closure so a partial reload skips it. */
    public const string BREADCRUMBS_PROP = 'orielBreadcrumbs';

    /**
     * The header naming the deferred nodes the renderer has loaded or is asking for, keys
     * URI-encoded and comma-joined. Read on partial reloads only.
     */
    public const string LOADED_HEADER = 'X-Oriel-Loaded';

    /**
     * Registers a page: its GET, the POST a reactive form's state goes to for re-evaluation, the
     * GET an async select's search goes to, the POST a table's column state goes to, and the GET a
     * table's lazy tab badges are asked at, and the POST an action's closure runs on. All point
     * at the same Page class, so no endpoint re-derives auth, middleware or request reading: the
     * page is the handler.
     *
     * It returns a registrar rather than the GET route for security:
     * `Page::route(...)->middleware('auth')` on one route would leave the endpoints, which rebuild
     * the page's content, open. The registrar applies every call to every one of them.
     *
     * @param  class-string<Page>  $page
     */
    public static function route(string $uri, string $page, ?string $name = null): PageRoutes
    {
        $base = rtrim($uri, '/');

        // An array action: a route group's `namespace` prefixes a string action, not an array one.
        $routes = new PageRoutes(
            RouteFacade::get($uri, [$page, '__invoke']),
            RouteFacade::post($base.'/'.self::REACTIVE_SEGMENT, [$page, '__invoke']),
            // GET for a field's search, POST for an item's, which carries the form state.
            RouteFacade::match(['GET', 'POST'], $base.'/'.self::OPTIONS_SEGMENT.'/{'.self::OPTIONS_FIELD.'}/{'.self::OPTIONS_REGION.'?}', [$page, 'searchOptions']),
            RouteFacade::post($base.'/'.self::COLUMNS_SEGMENT.'/{'.self::COLUMNS_TABLE.'}/{'.self::COLUMNS_REGION.'?}', [$page, 'persistColumns']),
            RouteFacade::get($base.'/'.self::TAB_BADGES_SEGMENT.'/{'.self::COLUMNS_TABLE.'}/{'.self::COLUMNS_REGION.'?}', [$page, 'tabBadges']),
            self::callRoute($base, $page),
        );

        $routes->middleware(SkipUnchangedSessionWrite::class);

        return $name === null ? $routes : $routes->name($name);
    }

    /**
     * The POST an action's action() closure runs on. It answers Precognition itself, as Oriel's own
     * write routes do.
     *
     * @param  class-string<Page>  $page
     */
    public static function callRoute(string $base, string $page): Route
    {
        return RouteFacade::post($base.'/'.self::CALL_SEGMENT.'/{'.self::CALL_ACTION.'}/{'.self::CALL_RECORD.'?}', [$page, 'callMountedAction'])
            ->withoutMiddleware(HandlePrecognitiveRequests::class);
    }

    /**
     * Laravel's controller middleware: every route bound to a page keeps a background read off the
     * session's flash, a plain `Route::get()` included, and asks the page's `canAccess()` before
     * any handler runs, so a write route added later cannot forget it. The page's own endpoints ask
     * it again in `enterEndpoint()`, which a host's `withoutMiddleware()` cannot skip. An override
     * merges `parent::middleware()`.
     *
     * @return list<string|Closure>
     */
    #[\Override]
    public static function middleware(): array
    {
        return [SkipUnchangedSessionWrite::class, PreloadFamilies::class, static function (Request $request, Closure $next): SymfonyResponse {
            abort_unless(static::canAccess(), 403);

            return $next($request);
        }];
    }

    /**
     * Whether the reader may read this page. Asked before anything builds, on the page's GET and on
     * every endpoint route() registers, as v5 asks it on mount and on every request: a
     * re-evaluation re-renders the page's content over POST, so it is authorized as the read it is,
     * whatever a host's verb-based authorizer makes of a POST. True by default, leaving the host's
     * middleware to decide.
     */
    public static function canAccess(): bool
    {
        return true;
    }

    /**
     * v5's per-page check, asked on the GET and on every re-evaluation once the request is in hand,
     * before anything builds: a resource's create, edit and view pages ask their ability here.
     */
    protected function authorizeAccess(): void {}

    /**
     * The presets Oriel's own resource pages answer in getDefaultActionAuthorizationResponse(), as
     * v5's do (`Resources\Pages\Page.php:354-370`); every other action they answer with null.
     */
    private const array AUTHORIZED_PRESETS = [CreateAction::class, EditAction::class, ViewAction::class, DeleteAction::class, ReplicateAction::class, ForceDeleteAction::class, RestoreAction::class, DeleteBulkAction::class, ForceDeleteBulkAction::class, RestoreBulkAction::class];

    /**
     * v5's (`actions/src/Concerns/CanBeAuthorized.php:105-108`): the authorization every action with
     * no `authorize()` of its own asks, holding its record. A refusal hides it (per row on a table)
     * and answers its call with 403. None by default; a resource's pages answer their presets with
     * the resource's abilities and every other action with none (ADR-0170).
     */
    public function getDefaultActionAuthorizationResponse(Action $action): ?AuthorizationResponse
    {
        return null;
    }

    /**
     * v5's (`InteractsWithActions.php:935-938`): what an action outside any table is titled by when
     * its record has no title of its own. Nothing on a plain page; a record page answers its record's.
     */
    public function getDefaultActionRecordTitle(Action $action): ?string
    {
        return null;
    }

    /**
     * v5's (`InteractsWithActions.php:943-946`): the model an action outside any table works on when
     * it names none and holds no record. Nothing on a plain page; a resource page answers its model.
     *
     * @return class-string<Model>|null
     */
    public function getDefaultActionModel(Action $action): ?string
    {
        return null;
    }

    /**
     * v5's (`InteractsWithActions.php:958`): where an action this page calls sends the reader after
     * it succeeds, when it names no `successRedirectUrl()`. Null stays on the page; a record page
     * sends a delete of its record to the list.
     */
    public function getDefaultActionSuccessRedirectUrl(Action $action): ?string
    {
        return null;
    }

    /**
     * v5's (`Resources/Pages/Page.php:406-438`): where an action with no url, modal or work of its
     * own links to. Nothing on a plain page; a resource page links an EditAction or ViewAction to
     * the record's own page.
     */
    public function getDefaultActionUrl(Action $action): ?string
    {
        return null;
    }

    /**
     * v5's: the per record check `authorizeIndividualRecords(true)` asks, receiving `$record`. None
     * by default; a resource's pages ask `delete`, `forceDelete` or `restore` for the bulk presets.
     *
     * @return (Closure(Model): AuthorizationResponse)|null
     */
    public function getDefaultActionIndividualRecordAuthorizationResponseResolver(Action $action): ?Closure
    {
        return null;
    }

    public function __invoke(Request $request): Response
    {
        $this->enterEndpoint($request, visiting: $request->isMethod('GET'));

        $this->pageComponent = $component = $this->inertiaComponent();

        $extra = $this->extraProps();

        foreach (['envelope', 'title'] as $framework) {
            if (array_key_exists($framework, $extra)) {
                throw new RuntimeException(sprintf(
                    '%s::extraProps() declares the reserved "%s" prop, which the page owns and extra props are spread after. Rename the extra prop.',
                    static::class,
                    $framework,
                ));
            }
        }

        if (array_key_exists(self::REGIONS_PROP, $extra)) {
            throw new RuntimeException(sprintf(
                '%s::extraProps() declares the reserved "%s" prop. Regions are declared through regions(); rename the extra prop.',
                static::class,
                self::REGIONS_PROP,
            ));
        }

        if (array_key_exists(self::ACTION_SCOPE_PROP, $extra)) {
            throw new RuntimeException(sprintf(
                '%s::extraProps() declares the reserved "%s" prop, which carries a modal\'s re-evaluation. Rename the extra prop.',
                static::class,
                self::ACTION_SCOPE_PROP,
            ));
        }

        foreach ([self::NAVIGATION_PROP => 'the shell\'s navigation', self::BREADCRUMBS_PROP => 'the page\'s getBreadcrumbs()'] as $shell => $carries) {
            if (array_key_exists($shell, $extra)) {
                throw new RuntimeException(sprintf(
                    '%s::extraProps() declares the reserved "%s" prop, which carries %s. Rename the extra prop.',
                    static::class,
                    $shell,
                    $carries,
                ));
            }
        }

        if (array_key_exists(self::FORM_SCOPE_PROP, $extra)) {
            throw new RuntimeException(sprintf(
                '%s::extraProps() declares the reserved "%s" prop, which carries a page form\'s re-evaluation. Rename the extra prop.',
                static::class,
                self::FORM_SCOPE_PROP,
            ));
        }

        if ($this->asksOnlyForDeferredRegions()) {
            SkipUnchangedSessionWrite::holdFlash($request);
        }

        // Built here, before Inertia resolves the props, when the answer carries them: Inertia
        // resolves the shared `oriel` bag first, so a toast a build sends (a refusal under
        // authorizationNotification()) would otherwise reach only the next request.
        $regions = $this->regionProps();
        $envelope = $this->answerCarries($request, $component, 'envelope') ? $this->renderedEnvelope() : null;
        $actionScope = $this->answerCarries($request, $component, self::ACTION_SCOPE_PROP, optional: true) ? $this->actionScope() : null;
        $formScope = $this->answerCarries($request, $component, self::FORM_SCOPE_PROP, optional: true) ? $this->formScope() : null;

        return Inertia::render($component, [
            // A closure, not a built envelope: Inertia filters before it resolves, so an `only:
            // ['regions.tasks']` visit never builds content(), with no form, fill or query. This
            // holds only because `envelope` is a sibling of `regions`: an intermediate closure
            // would be invoked to reach a leaf and ship its whole subtree (inertia-laravel
            // PropsResolver::resolveProps).
            'envelope' => fn (): array => $envelope ?? $this->renderedEnvelope(),
            'title' => $this->getTitle(),
            self::BREADCRUMBS_PROP => fn (): array => $this->breadcrumbsProp(),
            ...$regions,
            // Optional, so an ordinary response never carries the key or runs the closure; only a
            // modal's partial reload names it.
            self::ACTION_SCOPE_PROP => Inertia::optional(fn (): ?array => $actionScope),
            // The page form's counterpart, optional for the same reason.
            self::FORM_SCOPE_PROP => Inertia::optional(fn (): ?array => $formScope),
            ...$this->layoutProps(),
            ...$extra,
        ]);
    }

    /**
     * Whether this response carries the top level prop: every prop but an optional one on a full
     * visit, and on a partial reload of this component the props it names, as Inertia filters them.
     */
    private function answerCarries(Request $request, string $component, string $prop, bool $optional = false): bool
    {
        if ($request->header('X-Inertia-Partial-Component') !== $component) {
            return ! $optional;
        }

        $named = static fn (string $header): array => array_filter(explode(',', (string) $request->header($header, '')));
        $matches = static fn (array $paths): bool => array_any($paths, static fn (string $path): bool => $path === $prop || str_starts_with($path, $prop.'.'));
        $only = $named('X-Inertia-Partial-Data');

        return ($only === [] ? ! $optional : $matches($only)) && ! in_array($prop, $named('X-Inertia-Partial-Except'), true);
    }

    /** The Inertia component the host binds, and so the layout it draws the page in. */
    protected function inertiaComponent(): string
    {
        return self::configuredComponent('page_component', 'OrielPage');
    }

    /** @internal */
    protected static function configuredComponent(string $key, string $default): string
    {
        $component = config("oriel.inertia.{$key}", $default);

        if (! is_string($component)) {
            throw new RuntimeException(sprintf('The "oriel.inertia.%s" config value must be a string.', $key));
        }

        return $component;
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return $this->maxContentWidth;
    }

    /**
     * Props a page layout reads beside the envelope (the simple page's heading, the shell's
     * content width).
     *
     * @return array<string, mixed>
     */
    protected function layoutProps(): array
    {
        $width = $this->getMaxContentWidth();

        if ($width === null) {
            return [];
        }

        $width = $width instanceof Width ? $width : Width::tryFrom($width) ?? throw new InvalidArgumentException(sprintf(
            '%s declares the content width "%s", which is not one of %s.',
            static::class,
            $width,
            implode(', ', array_map(static fn (Width $case): string => $case->value, Width::cases())),
        ));

        return ['maxContentWidth' => $width->value];
    }

    /**
     * What a partial reload draws for the first time, as the renderer says in X-Oriel-Mount and
     * the server checks against what can defer: a deferred table whose key is listed, or any table
     * of a deferred region (which the renderer marks with a bare 1). Anything else, or a header that names nothing, is a table on screen.
     *
     * @return Closure(Table): bool
     */
    private function mountsTable(?string $region): Closure
    {
        $mount = (string) $this->requestInstance?->header(PersistedTableState::MOUNT_HEADER);

        if ($mount === '') {
            return static fn (): bool => false;
        }

        $keys = array_map(rawurldecode(...), explode(',', $mount));
        $deferredRegion = $region !== null && $this->regionDeclaration($region) instanceof DeferredRegion;

        return static fn (Table $table): bool => $deferredRegion || ($table->isLoadingDeferred() && in_array($table->deferredLoadingKey(), $keys, true));
    }

    /**
     * Wires one scope (the page's content or one region) before anything reads it. A scope that
     * serializes also gets its tables' endpoints and its deferred nodes decided; one that only
     * finds an action to run or re-evaluate (the call route, a modal's reactive pass) never draws
     * the page, so it skips both.
     *
     * @param  array<Component>  $components
     */
    private function prepare(array $components, ?string $region, bool $serializes): void
    {
        // Before the action calls, which carry the request's query: a restored state rides them.
        if ($serializes && $this->visiting && $this->requestInstance !== null) {
            PersistedTableState::apply($this->requestInstance, self::scopeTables($components), $this->mountsTable($region));
        }

        $this->prepareReactiveForms($components);
        $this->prepareActionCalls($components, $region);
        $this->prepareOptionsRoute($components, $region);

        if ($serializes) {
            $this->prepareTableEndpoints($components, $region);
            $this->prepareDeferredNodes($components, inDeferredRegion: $region !== null && $this->regionDeclaration($region) instanceof DeferredRegion);
        }
    }

    /**
     * `content()` wrapped in an implicit root `Stack::make()->gap(6)`. Public so a parity test can
     * assert the built tree without an HTTP round trip. The declared region names travel with it
     * so serialization can check the placeholders against them both ways.
     */
    public function envelope(): Envelope
    {
        $content = $this->composedContent();

        $this->prepare($content, region: null, serializes: true);

        return Envelope::make(
            Stack::make()->gap(6)->schema($content),
            array_keys($this->declaredRegions()),
            $this->deferredRegionTriggers(),
        );
    }

    /**
     * The envelope as it goes out, checked once serialized, where visibility has already dropped
     * what the reader cannot see.
     *
     * @return array{protocol: int, schema: array<string, mixed>}
     */
    private function renderedEnvelope(): array
    {
        $envelope = $this->envelope()->toArray();

        $this->assertPrecognitionIsHandled($envelope['schema']);
        self::assertTabKeysDoNotCollide($envelope['schema']);

        if (method_exists($this, 'updatedFilters')) {
            $this->updatedFilters();
        }

        return $envelope;
    }

    /**
     * A table without a query string identifier reads its tab from the bare `tab` parameter, which
     * a Tabs layout persisting its tab under the same key would also write (ADR-0157).
     *
     * @param  array<mixed>  $tree
     */
    private static function assertTabKeysDoNotCollide(array $tree): void
    {
        $layoutKeys = [];
        $bareTable = null;

        $walk = static function (array $value) use (&$walk, &$layoutKeys, &$bareTable): void {
            $props = $value['props'] ?? null;

            if (is_array($props) && ($value['type'] ?? null) === 'tabs' && is_string($props['tabQueryStringKey'] ?? null)) {
                $layoutKeys[] = $props['tabQueryStringKey'];
            }

            if (is_array($props) && ($value['type'] ?? null) === 'table' && isset($props['tabs']) && ! isset($props['queryStringIdentifier'])) {
                $bareTable ??= is_string($props['id'] ?? null) ? $props['id'] : '';
            }

            foreach ($value as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };

        $walk($tree);

        if ($bareTable !== null && in_array('tab', $layoutKeys, true)) {
            throw new LogicException(sprintf('The table "%s" reads its active tab from the bare "tab" query parameter, and a Tabs layout on the same page persists its tab under "tab" too, so each would read the other\'s value. Give the table a queryStringIdentifier(), or pass the layout another key: persistTabInQueryString(\'section\').', $bareTable));
        }
    }

    /**
     * Wires every form in the content for reactivity: the re-evaluation endpoint is this page's
     * URL, and on a re-evaluation the posted state and changed path are handed to the form.
     * Automatic, because both are facts about the page rather than choices about the form.
     *
     * Only a form with something to re-evaluate is wired: a `live(onBlur: true)` field on a form
     * with no conditions would otherwise round-trip on every blur for nothing. A form with no
     * closure condition and no hook serializes as if unwired.
     *
     * @param  array<Component>  $content
     */
    private function prepareReactiveForms(array $content): void
    {
        // Reads the instance directly: request() throws when the page was not invoked as a
        // controller, and envelope() is callable without an HTTP round trip. With no request there
        // is no URL or state to re-evaluate with, so nothing is wired.
        $request = $this->requestInstance;

        if ($request === null) {
            return;
        }

        $url = self::pageUrl($request).'/'.self::REACTIVE_SEGMENT;

        $payload = ReactivePayload::fromRequest($request);
        $state = $payload === null ? null : FormState::make($payload->state ?? [], $payload->updated, $payload->callAction, $payload->callItem, $payload->callField);
        // A modal's state belongs to that modal alone: handed to a page form, it would answer
        // that form's `$get` with fields the form does not have.
        $scope = $payload?->action;
        // The same holds between page forms: one form's state handed to another rebuilds it
        // against the wrong entries, losing the fields its reader revealed. A payload naming
        // no form reaches none, and an empty name is a name no form answers to.
        $formScope = $payload?->pageForm();

        $verified = false;
        $forms = [];

        foreach ($this->reactiveFormsIn($content) as $descendant) {
            // Verified ONCE, and only when a form actually needs the
            // endpoint, so a page with no reactive field pays nothing.
            if (! $verified) {
                self::assertReactiveEndpointIsRouted($url);
                $verified = true;
            }

            // Refused loudly: a form the page cannot name, or two it cannot tell apart, would
            // share one form's state.
            $key = $descendant->reactiveScopeKey() ?? throw new LogicException(
                'A form whose fields read state (a live() field, a hook, or a closure asking for $get or $set) has no key(), no action and no saveUsing() url. A re-evaluation names the form it answers, so give it a key().',
            );

            if (isset($forms[$key])) {
                throw new LogicException(sprintf(
                    'Two reactive forms answer to "%s" in one scope (the page\'s content or one region). A re-evaluation names the form it answers by its key, else its action, else its saveUsing() url, so give each its own key().',
                    $key,
                ));
            }

            $forms[$key] = true;

            $descendant->reactive($url);

            if ($state !== null && $formScope === $key) {
                $descendant->state($state);
            }
        }

        $actions = $this->keyedReactiveActions($content);

        if ($actions !== [] && ! $verified) {
            self::assertReactiveEndpointIsRouted($url);
        }

        foreach ($actions as $key => $action) {
            $action->reactive($url);

            if ($state !== null && $scope === $key) {
                $action->state($state);
            }
        }
    }

    /**
     * The content's forms with something to re-evaluate, in document order. Every form is
     * refused on the way if it holds a modal that re-evaluates.
     *
     * @param  array<Component>  $content
     * @return list<Form>
     */
    private function reactiveFormsIn(array $content): array
    {
        $reactiveForms = [];

        foreach ($content as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                if (! $descendant instanceof Form) {
                    continue;
                }

                $this->refuseReactiveModalsInside($descendant);

                if ($descendant->needsReactiveEvaluation()) {
                    $reactiveForms[] = $descendant;
                }
            }
        }

        return $reactiveForms;
    }

    /**
     * The content's actions whose modals re-evaluate, by key, refused when an action has no key, a
     * key repeats, a root action declares mountUsing() or a parent a nested modal reads has no key.
     *
     * @param  array<Component>  $content
     * @return array<string, Action>
     */
    private function keyedReactiveActions(array $content): array
    {
        $actions = [];
        $found = $this->reactiveModalActions($content);

        foreach ($found as [$action]) {
            $action->requireReactiveScopeKey();
        }

        $names = self::reactiveNames($found);

        foreach ($found as $position => [$action, $ancestors]) {
            $key = $names[$position];

            // A ViewAction's mount only fetches the row its read only modal draws.
            if ($action->hasMountUsing() && ! self::holdsAction($ancestors) && ! $action instanceof ViewAction) {
                throw new LogicException(sprintf(
                    'The action "%s" declares mountUsing() and is not drawn inside another action\'s modal. It runs as a nested action\'s modal opens; a root action\'s mount is its fill, which is prefill().',
                    $key,
                ));
            }

            // A nested modal names its parents by key, so every one it reads must have one.
            if ($action->modalReadsParent()) {
                foreach ($ancestors as $ancestor) {
                    if ($ancestor instanceof Action) {
                        $ancestor->requireParentScopeKey();
                    }
                }
            }

            if (isset($actions[$key])) {
                throw new LogicException(sprintf(
                    'Two actions whose modals re-evaluate share the key "%s" in one scope (the page\'s content or one region). A re-evaluation names the action it answers by that key, so each needs its own.',
                    $key,
                ));
            }

            $actions[$key] = $action;

            if ($key !== $action->reactiveScopeKey()) {
                $action->reactiveName($key);
            }
        }

        return $actions;
    }

    /**
     * The name each re-evaluating action's round trip names it by: its key, or, for a table's action
     * sharing its key with a page action, `table:{key}`, as v5 resolves a table's actions apart
     * (actions/src/Concerns/InteractsWithActions.php:610-611).
     *
     * @param  list<array{0: Action, 1: list<Component>}>  $found
     * @return list<string>
     */
    private static function reactiveNames(array $found): array
    {
        $inTable = static fn (array $ancestors): bool => array_any($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Table);
        $pageKeys = [];

        foreach ($found as [$action, $ancestors]) {
            if (! $inTable($ancestors)) {
                $pageKeys[(string) $action->reactiveScopeKey()] = true;
            }
        }

        return array_map(static function (array $pair) use ($inTable, $pageKeys): string {
            $key = (string) $pair[0]->reactiveScopeKey();

            return $inTable($pair[1]) && isset($pageKeys[$key]) ? self::CALL_TABLE.':'.$key : $key;
        }, $found);
    }

    /**
     * The page's own URL. On a re-evaluation the request is already at the endpoint, so the segment
     * is stripped before an endpoint url is derived; otherwise each round trip would append another
     * copy and the second would 404.
     */
    protected static function pageUrl(Request $request): string
    {
        return preg_replace('#/('.preg_quote(self::REACTIVE_SEGMENT, '#').'|'.preg_quote(self::CALL_SEGMENT, '#').'/.*)$#', '', $request->url()) ?? $request->url();
    }

    /**
     * Points every async select and filter of this scope's forms and tables without a url of its
     * own at the page's options endpoint, as a resource points its schemas at its options route.
     * Only when that endpoint is routed to this page: a page registered with a plain
     * `Route::get()` keeps today's output, where such a select asks for optionsUrl().
     *
     * The endpoint finds a select by name within a scope, so two forms or tables of one scope
     * answering one name are refused rather than one answering for both.
     *
     * @param  array<Component>  $components
     */
    private function prepareOptionsRoute(array $components, ?string $region): void
    {
        $request = $this->requestInstance;

        if ($request === null) {
            return;
        }

        // Relative, as a resource's options urls are. Asked before any visibility is, so a page
        // the endpoint is not routed to runs no condition early.
        $host = $request->getSchemeAndHttpHost();
        $base = Str::after(self::pageUrl($request), $host).'/'.self::OPTIONS_SEGMENT.'/';
        $this->optionsRouted ??= self::routesTo(Request::create($host.$base.'field', 'GET'), static::class.'@searchOptions');

        if (! $this->optionsRouted) {
            return;
        }

        $owned = [];

        foreach (self::optionSources($components) as $source) {
            $names = [];

            $source->prepareAsyncOptionUrls(static function (string $field) use (&$names, $base, $region): string {
                $names[$field] = true;

                return $base.rawurlencode($field).($region === null ? '' : '/'.$region);
            });

            foreach (array_keys($names) as $name) {
                if (isset($owned[$name])) {
                    throw new LogicException(sprintf(
                        'Two forms or tables answer the async select or filter "%s" in one scope (the page\'s content or one region). The page\'s options endpoint finds it by name, so give one an optionsUrl() of its own, rename one, or move one into a region.',
                        $name,
                    ));
                }

                $owned[$name] = true;
            }
        }
    }

    /**
     * Points every action of this scope whose action() closure the page runs at its call route
     * (ADR-0170): the key, then a `{key}` the table fills for an action naming its row, then the
     * region. Only when the route is routed to this page; otherwise each such action refuses to
     * serialize. Two such actions of one scope sharing a key are refused, as the route finds one
     * by key.
     *
     * @param  array<Component>  $components
     */
    private function prepareActionCalls(array $components, ?string $region): void
    {
        $this->prepareActionAuthorization($components);

        $request = $this->requestInstance;

        if ($request === null) {
            return;
        }

        $host = $request->getSchemeAndHttpHost();
        $base = Str::after(self::pageUrl($request), $host).'/'.self::CALL_SEGMENT.'/';
        $this->callRouted ??= self::routesTo(Request::create($host.$base.'action', 'POST'), static::class.'@callMountedAction');

        if (! $this->callRouted) {
            return;
        }

        $seen = [];
        // The reader's query string rides each call, so the row is found under the filters and search the reader sees (a trashed row among them). A link's tableAction members name what it opened, not the table's state.
        $query = Arr::except($request->query(), [self::CALL_REGION, self::CALL_BULK, self::CALL_TABLE, self::CALL_OUTER, 'tableAction', 'tableActionRecord', 'tableActionArguments']);
        $regionQuery = $region === null ? [] : [self::CALL_REGION => $region];
        $callable = self::callableActions($components);

        foreach ($callable as [$action, $ancestors]) {
            $key = $action->requireCallKey();
            $kind = self::callKind($action, $ancestors);

            // An item action is found by its form and field too, so its key is apart per field.
            if ($kind === self::CALL_ITEM) {
                $kind = self::itemCallSpace($ancestors, $callable);
            }

            if (isset($seen[$kind][$key]) && $seen[$kind][$key] !== $action) {
                throw new LogicException(sprintf('Two %s running an action() closure share the key "%s" in one scope (the page\'s content or one region). The call route finds the action by key, so give one another key().', $kind === self::CALL_BULK ? 'bulk actions' : ($kind === self::CALL_TABLE ? 'table actions' : 'actions'), $key));
            }

            $seen[$kind][$key] = $action;
        }

        foreach ($callable as [$action, $ancestors]) {
            $key = $action->requireCallKey();
            $kind = self::callKind($action, $ancestors);
            $marker = match (true) {
                $kind === self::CALL_BULK => [self::CALL_BULK => '1'],
                $kind === self::CALL_ITEM => [self::CALL_ITEM => '1', ...(($position = self::keylessFormPosition(self::callForm($ancestors), $callable)) === null ? [] : [self::CALL_FORM => (string) $position])],
                $kind === self::CALL_TABLE && isset($seen['page'][$key]) => [self::CALL_TABLE => '1'],
                default => [],
            };
            $actionQuery = Arr::query([...$query, ...$marker, ...$regionQuery]);
            // Raw, as `{key}` is: the renderer fills it.
            $outer = self::outerRowPath($ancestors) === [] ? '' : self::CALL_OUTER.'='.self::OUTER_PLACEHOLDER;
            $actionQuery = implode('&', array_filter([$actionQuery, $outer], static fn (string $part): bool => $part !== ''));

            $action->routeCallTo($base.rawurlencode($key).($action->callNamesRecord() ? '/'.PlaceholderScope::KEY_PLACEHOLDER : '').($actionQuery === '' ? '' : '?'.$actionQuery), self::callForm($ancestors) !== null);
        }
    }

    /**
     * Binds getDefaultActionAuthorizationResponse() to every action of this scope, an item action
     * included, where this page answers it, as v5's action asks its Livewire component.
     *
     * @param  array<Component>  $components
     */
    private function prepareActionAuthorization(array $components): void
    {
        $answerer = new ReflectionMethod($this, 'getDefaultActionAuthorizationResponse')->getDeclaringClass()->getName();
        $answers = $answerer !== self::class;
        // Oriel's own resource pages answer null for all but a preset, so only a preset asks them; an app's override is asked by every action.
        $presetsOnly = str_starts_with($answerer, 'Oriel\\Oriel\\');

        $walk = function (array $components, ?Table $table = null) use (&$walk, $answers, $presetsOnly): void {
            foreach ($components as $component) {
                if ($component instanceof Action) {
                    // v5's getModel() falls back to the table's model (InteractsWithRecord.php:268-272).
                    $model = $table?->getQuery()?->getModel();
                    $component->tableModel($model === null ? null : $model::class);
                    $component->titleTable($table);
                    $component->defaultIndividualRecordAuthorizationUsing($this->getDefaultActionIndividualRecordAuthorizationResponseResolver(...));
                    // v5 asks the page only of an action no table holds: a table's is its own component's.
                    $component->pageDefaults($table === null ? $this->getDefaultActionRecordTitle(...) : null, $table === null ? $this->getDefaultActionModel(...) : null);

                    if ($answers && (! $presetsOnly || array_any(self::AUTHORIZED_PRESETS, static fn (string $preset): bool => $component instanceof $preset))) {
                        $component->defaultAuthorizationUsing($this->getDefaultActionAuthorizationResponse(...));
                    }
                }

                // A page form's component actions are routed too (callableActions()), so they are asked as well.
                if ($component instanceof Form) {
                    $component->applyReactiveContext(ReactiveContext::recordOnly($component->getRecord(), $component->getOperation()));
                }

                $walk([...self::callWalkChildren($component), ...($component instanceof Repeater || $component instanceof Builder ? $component->callableItemActions() : [])], $component instanceof Table ? $component : $table);
            }
        };

        $walk($components);
    }

    /**
     * What the call walk descends into from a component: a column's cell action is the table's, as
     * v5 caches it among the table's actions, and an entry's or a stat's is the component's own. Shared by the authorization wiring and callableActions().
     *
     * @return array<Component>
     */
    private static function callWalkChildren(Component $component): array
    {
        return match (true) {
            $component instanceof Table => [...$component->actionSearchChildren(), ...$component->columnActions()],
            $component instanceof Form => $component->callSearchChildren(),
            $component instanceof Entry || $component instanceof Stat => [...$component->actionSearchChildren(), ...(($cell = $component->cellAction()) === null ? [] : [$cell])],
            default => $component->actionSearchChildren(),
        };
    }

    /**
     * Every action holding an action() closure the page can route, with the components around it,
     * by the walk the modal re-evaluation uses.
     *
     * @param  array<Component>  $components
     * @param  list<Component>  $ancestors
     * @return list<array{0: Action, 1: list<Component>}>
     */
    private static function callableActions(array $components, array $ancestors = []): array
    {
        $found = [];

        foreach ($components as $component) {
            if ($component instanceof Action && $component->hasCallback()) {
                $found[] = [$component, $ancestors];
            }

            // A slot closure in the form resolves once, so it resolves with the form's record.
            if ($component instanceof Form) {
                $component->applyReactiveContext(ReactiveContext::recordOnly($component->getRecord(), $component->getOperation()));
            }

            // An entry's or a stat's action names no row unless a table draws it: an infolist on a page holds the record already.
            if (($component instanceof Entry || $component instanceof Stat) && ($cell = $component->cellAction()) !== null && $cell->hasCallback() && ! array_any($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Table)) {
                $cell->placeholderScope(PlaceholderScope::Standalone, array_find(array_reverse($ancestors), static fn (Component $ancestor): bool => $ancestor instanceof Action));
            }

            $children = self::callWalkChildren($component);

            // A page form's repeater or builder, not one a modal draws: its item actions (ADR-0172).
            if (($component instanceof Repeater || $component instanceof Builder) && self::callForm($ancestors) !== null && ! array_any($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Action)) {
                $children = [...$children, ...$component->callableItemActions()];
            }

            foreach (self::callableActions($children, [...$ancestors, $component]) as $path) {
                $found[] = $path;
            }
        }

        return $found;
    }

    /**
     * The key space a callable action belongs to, as v5 keeps them: a table's bulk actions, its
     * other actions (a cell's included), and the page's own.
     *
     * @param  list<Component>  $ancestors
     */
    private static function callKind(Action $action, array $ancestors): string
    {
        return match (true) {
            $action instanceof BulkAction => self::CALL_BULK,
            $action->callNamesItem() => self::CALL_ITEM,
            array_any($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Table) => self::CALL_TABLE,
            default => 'page',
        };
    }

    /**
     * An item action's key space: its form's and its field's (ADR-0172).
     *
     * @param  list<Component>  $ancestors
     * @param  list<array{0: Action, 1: list<Component>}>  $callable
     */
    private static function itemCallSpace(array $ancestors, array $callable): string
    {
        $field = end($ancestors);

        return self::CALL_ITEM.':'.self::formAddress(self::callForm($ancestors), $callable).':'.($field instanceof Field ? (string) $field->stateName() : '');
    }

    /**
     * How a call names its form: the key, action or saveUsing() url its state is posted under,
     * else `#` and its position among the scope's forms that have none.
     *
     * @param  list<array{0: Action, 1: list<Component>}>  $callable
     */
    private static function formAddress(?Form $form, array $callable): string
    {
        return $form?->reactiveScopeKey() ?? '#'.self::keylessFormPosition($form, $callable);
    }

    /**
     * The position of a form with no key, action or saveUsing() url among such forms holding a
     * callable action in this scope, in walk order; null for a named form.
     *
     * @param  list<array{0: Action, 1: list<Component>}>  $callable
     */
    private static function keylessFormPosition(?Form $form, array $callable): ?int
    {
        if ($form === null || $form->reactiveScopeKey() !== null) {
            return null;
        }

        $keyless = [];

        foreach ($callable as [, $ancestors]) {
            $candidate = self::callForm($ancestors);

            if ($candidate !== null && $candidate->reactiveScopeKey() === null && ! in_array($candidate, $keyless, true)) {
                $keyless[] = $candidate;
            }
        }

        $position = array_search($form, $keyless, true);

        return $position === false ? null : $position;
    }

    /**
     * The page form a call's path passes through, or null.
     *
     * @param  list<Component>  $ancestors
     */
    private static function callForm(array $ancestors): ?Form
    {
        $form = array_find($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Form);

        return $form instanceof Form ? $form : null;
    }

    /**
     * The form state a call posts, as the reactive round trip posts it (`_oriel_reactive` with the
     * form's name and its state), and for an item action the field and the item's position. Null
     * when the request carries none, or carries a state that is not an array or a form name that
     * is not a string.
     */
    private static function callPayload(Request $request): ?ReactivePayload
    {
        $payload = ReactivePayload::fromRequest($request);

        // A form with no key posts its state unnamed, as the renderer names a form only by them.
        return $payload === null || $payload->formMalformed || $payload->state === null ? null : $payload;
    }

    /**
     * Whether a call no drawn action answers names an action the page left out of its tree only
     * because authorize() refused it, which answers 403 where a hidden() one answers 404 (ADR-0170
     * amendment, decision D10). A page that leaves a refused action out of its tree overrides this.
     */
    protected function refusesUndrawnCall(string $key, Request $request): bool
    {
        return false;
    }

    /**
     * v5's `callMountedAction()` for an action Oriel runs (ADR-0170). The client names the action by
     * key, its row by key and its region; everything else is the page's own definition. In order:
     * the page's own authorization, the action found in the scope, the row through the table's
     * query, every component around the action visible and the action visible and enabled for that
     * row and reader (otherwise it answers as a missing one, 404), then ActionLifecycle: the hooks,
     * the modal form's validation and the closure in one transaction, then the success or failure
     * notification and redirect.
     */
    public function callMountedAction(Request $request): SymfonyResponse
    {
        $this->enterEndpoint($request);

        $key = $request->route(self::CALL_ACTION);
        $recordKey = $request->route(self::CALL_RECORD);
        $region = $request->query(self::CALL_REGION);

        abort_unless(is_string($key) && $this->declaresRegion($region), 404);

        $components = $region === null ? $this->composedContent() : $this->regionComponents($region);

        $this->prepare($components, $region, serializes: false);

        $callable = array_values(array_filter(self::callableActions($components), static fn (array $pair): bool => $pair[0]->requireCallKey() === $key));
        $kinds = array_map(static fn (array $pair): string => self::callKind($pair[0], $pair[1]), $callable);
        $bulk = $request->query(self::CALL_BULK) === '1';
        $payload = self::callPayload($request);
        // Unmarked, a page action first, else a table's: the table's url is marked only where a page action shares its key.
        $kind = match (true) {
            $bulk => self::CALL_BULK,
            $request->query(self::CALL_ITEM) === '1' => self::CALL_ITEM,
            $request->query(self::CALL_TABLE) === '1' => in_array('page', $kinds, true) ? self::CALL_TABLE : null,
            default => in_array('page', $kinds, true) ? 'page' : self::CALL_TABLE,
        };
        $position = $request->query(self::CALL_FORM);
        // The form the posted state names, else the keyless form at the url's position.
        $address = $payload->form ?? (is_string($position) && ctype_digit($position) ? '#'.$position : null);
        $index = $kind === self::CALL_ITEM
            // The item action of the field and form the posted state names.
            ? array_find_key($callable, static fn (array $pair): bool => $pair[0]->callNamesItem() && $payload !== null && self::formAddress(self::callForm($pair[1]), $callable) === $address && ($field = end($pair[1])) instanceof Field && $field->stateName() === $payload->callField)
            : array_search($kind, $kinds, true);
        $found = $index === false || $index === null ? null : $callable[$index];

        abort_if($found === null, $this->refusesUndrawnCall($key, $request) ? 403 : 404);

        [$action, $ancestors] = $found;
        $form = self::callForm($ancestors);
        // The reader's own input, cut as the save cuts it; a call posting none for this form reads an empty state, as the reactive endpoint reads one.
        $formState = $form?->callState($payload !== null && $payload->form === $form->reactiveScopeKey() ? $payload->state ?? [] : []);

        // Authorization answers apart, with 403 or its notification, once the record is held.
        $action->askAuthorizationApart();

        $inForm = array_any($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Form);

        abort_unless(self::formAnswers($action, $ancestors), 404);

        $field = null;

        if ($action->callNamesItem()) {
            $field = end($ancestors);

            abort_unless($payload !== null && ($field instanceof Repeater || $field instanceof Builder) && ! $field->isDisabled(), 404);

            $action = $field->itemActionCalled($key, $payload->callItem ?? -1) ?? abort(404);
            // Its authorization reads the item, as v5 mounts the item's action with it.
            $action->mergeArguments(['item' => (string) $payload->callItem]);
        }

        // What a form draws is asked by formAnswers(), with the form's state.
        $chain = $inForm ? array_slice($ancestors, 0, (int) array_find_key($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Form) + 1) : $ancestors;

        self::lendPinnedRecords($ancestors);

        abort_unless($this->outerRowsAnswer($ancestors, $request->query(self::CALL_OUTER)), 404);

        $row = null;

        if ($action->callNamesRecord()) {
            $row = $this->rowRecord($ancestors, $recordKey) ?? $this->arrayRow($ancestors, $recordKey);

            abort_if($row === null, 404);
        } else {
            abort_if($recordKey !== null, 404);
        }

        self::lendAlong(self::afterNearestTable($ancestors), $row);

        abort_unless(self::visibleAlongChain($action, $chain, $row), 404);
        abort_if(self::openerDisabled($ancestors, $row), 404);

        self::inheritRecord($action, $ancestors, $row);

        $hidden = match (true) {
            // Asked for its item by itemActionCalled().
            $action->callNamesItem() => false,
            default => ! $action->isVisible(),
        };

        abort_if($hidden || $action->isDisabled() || ($row !== null && $action->isDisabledForRecord($row)), 404);

        if (($refusal = $action->refusedUnderNotification()) !== null) {
            $action->sendUnauthorizedNotification($refusal);

            return back();
        }

        abort_unless($action->isAuthorized(), 403);

        $arguments = $request->has(SealedArguments::REQUEST_KEY) ? $action->argumentsFromRequest($request) : $action->getArguments();

        // Before the limit: v5 rate limits only the call, which live validation never reaches.
        if ($request->isAttemptingPrecognition()) {
            self::resolveModalSelects($action, $ancestors);
            $form = $action->modalSchemaForm();

            return Precognition::answer($request, static fn (): array => Validator::make($request->all(), $request->filterPrecognitiveRules($form->getValidationRules($request)), $form->getValidationMessages($request), $form->getValidationAttributes($request))->validate());
        }

        $rateLimit = $action->getRateLimit();

        if ($rateLimit !== null) {
            // v5 keys the limit by the component, the mounted actions with their arguments and context (an item's included, InteractsWithActions.php:300-302) and the reader's address.
            $limiterKey = 'oriel-action:'.sha1(implode('|', [static::class, $key, $kind ?? '', $region ?? '', $recordKey ?? '', (string) json_encode($request->query(self::CALL_OUTER)), (string) json_encode($arguments), $field === null ? '' : (string) json_encode([$payload->form, $payload->callField]), $request->ip() ?? '']));

            if (RateLimiter::tooManyAttempts($limiterKey, $rateLimit)) {
                $action->sendRateLimitedNotification(RateLimiter::availableIn($limiterKey));

                return back();
            }

            RateLimiter::hit($limiterKey);
        }

        $named = [
            'page' => $this,
            'arguments' => $arguments,
        ];

        $record = $action->getRecord();

        if (is_array($row)) {
            $named['record'] = $row;
        }

        // v5's schema component and its state (actions/src/Action.php:579-583), and the item as `$arguments['item']`.
        $owner = $field ?? (($last = end($ancestors)) instanceof Field ? $last : null);

        if ($formState !== null && $owner instanceof Field && ($name = $owner->stateName()) !== null) {
            $named = [...$named, 'component' => $owner, 'schemaComponent' => $owner, 'state' => $formState->get($name), 'schemaComponentState' => $formState->get($name)];

            if ($field !== null) {
                $named['arguments'] = [...(array) $named['arguments'], 'item' => (string) ($payload->callItem ?? '')];
                $field->resolveItemStateUsing(static fn (string $item): array => $form->validatedItemState($name, $item, $formState));
            }
        }

        // v5's `$schemaState` (actions/src/Action.php:626-653): an item action's item through getItemState(), else the form's state. Asked only when named, as getItemState() may stop the action.
        if ($formState !== null && $action->callbackAsks('schemaState')) {
            $named['schemaState'] = $field !== null ? $field->getItemState((string) ($payload->callItem ?? '')) : $formState->all();
        }

        if ($action instanceof BulkAction || $action->accessesSelectedRecords()) {
            $table = array_find(array_reverse($ancestors), static fn (Component $ancestor): bool => $ancestor instanceof Table);

            abort_unless($table instanceof Table, 404);

            $selected = $table->selectedRecords($request);
            $action->countSelectedRecords($selected->count());
            $named['records'] = $selected->filter($action->authorizesIndividualRecord(...));
        }

        $validate = null;
        self::resolveModalSelects($action, $ancestors);

        if ($action->opensFormModal()) {
            $form = $action->modalSchemaForm();
            $validate = static function () use ($form, $request): array {
                /** @var array<string, mixed> $data */
                $data = $form->castNumericState(Validator::make($request->all(), $form->getValidationRules($request), $form->getValidationMessages($request), $form->getValidationAttributes($request))->validate());

                return $data;
            };
        }

        $completed = ActionLifecycle::run(
            $action,
            $record instanceof Model ? $record->getConnection() : DB::connection(),
            static function (array $values) use ($action, &$named): void {
                $named = $values;
                $action->call($values);
            },
            $validate,
            $named,
        );

        if (! $completed) {
            return back();
        }

        if ($action->getStatus() === ActionStatus::Failure) {
            $action->sendFailureNotification($named);
            $url = $action->resolveFailureRedirectUrl($named);
        } else {
            $action->sendSuccessNotification($named);
            $url = $action->resolveSuccessRedirectUrl($named) ?? $this->getDefaultActionSuccessRedirectUrl($action);
        }

        return $url === null ? back() : redirect()->to($url);
    }

    /**
     * Names the columns endpoint for every table of this scope that persists its column state, and
     * the tab badges endpoint for every table with a lazy badge. Only when the endpoint is routed
     * to this page; otherwise such a table refuses to serialize.
     *
     * @param  array<Component>  $components
     */
    private function prepareTableEndpoints(array $components, ?string $region): void
    {
        foreach (self::scopeTables($components) as $table) {
            $table->columnPreferenceOwner(static::class);
        }

        $this->prepareTableEndpoint($components, $region, self::COLUMNS_SEGMENT, 'POST', 'persistColumns', 'persisting their columns', 'columns',
            static fn (Table $table): bool => $table->persistsColumns(),
            static fn (Table $table, string $url): Table => $table->columnPersistenceUrl($url));
        $this->prepareTableEndpoint($components, $region, self::TAB_BADGES_SEGMENT, 'GET', 'tabBadges', 'with lazy tab badges', 'tab badges',
            static fn (Table $table): bool => $table->hasLazyLoadedTabBadges(),
            static fn (Table $table, string $url): Table => $table->tabBadgesUrl($url));
    }

    /**
     * Refuses two such tables one id, which the endpoint could not tell apart.
     *
     * @param  array<Component>  $components
     * @param  Closure(Table): bool  $answers
     * @param  Closure(Table, string): Table  $name
     */
    private function prepareTableEndpoint(array $components, ?string $region, string $segment, string $method, string $endpoint, string $tables, string $label, Closure $answers, Closure $name): void
    {
        $request = $this->requestInstance;

        if ($request === null) {
            return;
        }

        $found = array_filter(self::scopeTables($components), $answers);

        if ($found === []) {
            return;
        }

        $host = $request->getSchemeAndHttpHost();
        $base = Str::after(self::pageUrl($request), $host).'/'.$segment.'/';

        if (! self::routesTo(Request::create($host.$base.'table', $method), static::class.'@'.$endpoint)) {
            return;
        }

        $ids = [];

        foreach ($found as $table) {
            $id = $table->deferredLoadingKey();

            if (isset($ids[$id])) {
                throw new LogicException(sprintf('Two tables %s answer to the id "%s" in one scope (the page\'s content or one region). The %s endpoint finds a table by its id, so give each its own.', $tables, $id, $label));
            }

            $ids[$id] = true;
            $name($table, $base.rawurlencode($id).($region === null ? '' : '/'.$region));
        }
    }

    /**
     * The tab badges endpoint `route()` registers: a table's lazy badges by tab key, evaluated only
     * now, once the page has drawn. Authorized as the page's read; on a resource's list page the
     * route also asks `viewAny` (ADR-0155, ADR-0157). An unknown table or region, a hidden one,
     * and a table with no lazy badge all 404.
     */
    public function tabBadges(Request $request): JsonResponse
    {
        $this->enterEndpoint($request);

        return new JsonResponse((object) $this->endpointTable($request, static fn (Table $table): bool => $table->hasLazyLoadedTabBadges())->lazyTabBadges());
    }

    /**
     * The tables of this scope a reader can see, through containers and table regions.
     *
     * @param  array<Component>  $components
     * @return list<Table>
     */
    private static function scopeTables(array $components): array
    {
        $tables = [];

        foreach ($components as $component) {
            if ($component->isHiddenWithoutState()) {
                continue;
            }

            if ($component instanceof Table) {
                $tables = [...$tables, $component, ...self::scopeTables($component->contentRegionComponents())];

                continue;
            }

            $tables = [...$tables, ...self::scopeTables($component->actionSearchChildren())];
        }

        return $tables;
    }

    /**
     * The columns endpoint `route()` registers: a table's posted column state, handed to its
     * persistColumnsUsing() save. An unknown table or region, a hidden one, and a table that does
     * not persist all 404.
     */
    public function persistColumns(Request $request): SymfonyResponse
    {
        $this->enterEndpoint($request);

        $this->endpointTable($request, static fn (Table $table): bool => $table->persistsColumns())->saveColumnState($request);

        return response()->noContent();
    }

    /**
     * The table a columns or tab badges request names by id and region, or a 404.
     *
     * @param  Closure(Table): bool  $answers
     */
    private function endpointTable(Request $request, Closure $answers): Table
    {
        $id = $request->route(self::COLUMNS_TABLE);
        $region = $request->route(self::COLUMNS_REGION);

        abort_unless(is_string($id) && $id !== '' && $this->declaresRegion($region), 404);

        foreach (self::scopeTables($region === null ? $this->composedContent() : $this->regionComponents($region)) as $table) {
            if ($table->deferredLoadingKey() === $id && $answers($table)) {
                return $table;
            }
        }

        abort(404);
    }

    /**
     * The forms and tables of this scope the options endpoint may answer for, through components
     * the page shows: one hidden by a condition that reads no form state takes its selects with
     * it, as the resource options route answers only for a select the page would draw.
     *
     * @param  array<Component>  $components
     * @return list<Form|Table|Action>
     */
    private static function optionSources(array $components): array
    {
        $sources = [];

        foreach ($components as $component) {
            if ($component->isHiddenWithoutState()) {
                continue;
            }

            if ($component instanceof Form) {
                $sources[] = $component;

                continue;
            }

            if ($component instanceof Table) {
                $sources = [...$sources, $component, ...self::optionSources($component->contentRegionComponents())];

                continue;
            }

            // An action outside a form or a table, a page header's, answers for its modal's selects,
            // nested actions' included.
            if ($component instanceof Action) {
                $sources = [...$sources, $component, ...array_filter(self::optionSources($component->actionSearchChildren()), static fn (Form|Table|Action $source): bool => ! $source instanceof Action)];

                continue;
            }

            $sources = [...$sources, ...self::optionSources($component->actionSearchChildren())];
        }

        return $sources;
    }

    /**
     * The options endpoint `route()` registers: an async select or filter's search, answered by the
     * form or table of the scope that draws it, as the resource options route answers. An unknown
     * field or region, a hidden one, and a select with no async surface all 404. Submitted values
     * stay the application's to validate, so this never widens trust.
     *
     * The "action" and "row" query parameters together name a table row action's own record, as on
     * the resource route.
     */
    public function searchOptions(Request $request): JsonResponse
    {
        $this->enterEndpoint($request);

        $asked = OptionsRequest::from($request, self::OPTIONS_FIELD);
        $region = $request->route(self::OPTIONS_REGION);

        abort_unless($asked !== null && $this->declaresRegion($region), 404);

        [$field, $search, $state, $labels] = [$asked->field, $asked->search, $asked->state, $asked->labels];
        $action = $request->query('action');
        $row = $request->query('row');

        $components = $region === null ? $this->composedContent() : $this->regionComponents($region);
        // A select in the modal of an action the page's default refuses answers nothing, as its call would not.
        $this->prepareActionAuthorization($components);

        foreach (self::optionSources($components) as $source) {
            $pairs = match (true) {
                is_string($action) => $source instanceof Table ? $source->searchRowOptions($action, is_string($row) ? $row : null, $field, $search, $state, $labels) : null,
                $source instanceof Form => self::searchForm($source, $field, $search, $state, $labels),
                $source instanceof Action => $source->findAsyncSelect($field, $state)?->answerOptions($search, $labels),
                default => self::searchTable($source, $field, $search, $state, $labels),
            };

            if ($pairs !== null) {
                return new JsonResponse($pairs);
            }
        }

        abort(404);
    }

    /**
     * The form's select, asked with the form's own record and operation, as the resource route
     * asks it with the page's.
     *
     * @return list<array{value: mixed, label: mixed}>|null
     */
    private static function searchForm(Form $form, string $field, string $search, ?FormState $state, bool $labels): ?array
    {
        if ($state === null) {
            $form->applyReactiveContext(ReactiveContext::recordOnly($form->getRecord(), $form->getOperation()));
        } else {
            $form->evaluateReactiveScope($state);
        }

        return $form->findAsyncSelect($field)?->answerOptions($search, $labels);
    }

    /**
     * An action schema's select, else a lazy relationship filter, as the resource route consults
     * them.
     *
     * @return list<array{value: mixed, label: mixed}>|null
     */
    private static function searchTable(Table $table, string $field, string $search, ?FormState $state, bool $labels): ?array
    {
        $select = $table->findAsyncSelect($field, $state);

        if ($select !== null) {
            return $select->answerOptions($search, $labels);
        }

        $model = $table->getQuery()?->getModel();

        return $model === null ? null : $table->findAsyncFilter($field)?->searchResults($model, $search);
    }

    /**
     * Every action in this scope whose modal re-evaluates, each beside the components it sits
     * inside, in document order. Visibility is not asked here (see prepareDeferredNodes()); the
     * ancestors travel so a re-evaluation can ask it of the one action it answers. A page form is
     * searched for the actions that only refuse at mount: their mount pass reads no form state, so
     * the click of a refused reader gets its toast wherever the form draws the action.
     *
     * @param  array<Component>  $components
     * @param  list<Component>  $ancestors
     * @return list<array{0: Action, 1: list<Component>}>
     */
    private function reactiveModalActions(array $components, array $ancestors = [], bool $inForm = false): array
    {
        $found = [];

        foreach ($components as $component) {
            if ($component instanceof Action && ($inForm ? $component->mountsForRefusal() && ! $component->needsReactiveEvaluation() : $component->needsReactiveEvaluation() || $component->mountsForRefusal())) {
                $found[] = [$component, $ancestors];
            }

            if ($component instanceof Form) {
                // As the call walk does: a slot closure in the form resolves once, so it resolves with the form's record.
                $component->applyReactiveContext(ReactiveContext::recordOnly($component->getRecord(), $component->getOperation()));
            }

            // Not callWalkChildren(): a column's cell action stays outside this walk, so CanReevaluateModal refuses a table inside its modal.
            $children = $component instanceof Form ? $component->callSearchChildren() : $component->actionSearchChildren();

            foreach ($this->reactiveModalActions($children, [...$ancestors, $component], $inForm || $component instanceof Form) as $path) {
                $found[] = $path;
            }
        }

        return $found;
    }

    /**
     * An action whose modal re-evaluates cannot sit inside a form: the page
     * answers a modal's re-evaluation by rebuilding the action on its own, with
     * no form state to evaluate the form around it against, so its visibility
     * could not be asked.
     */
    private function refuseReactiveModalsInside(Form $form): void
    {
        foreach (array_slice($form->subtreeComponents(), 1) as $descendant) {
            if ($descendant instanceof Action && $descendant->needsReactiveEvaluation()) {
                $descendant->refuseReactiveScopeInsideForm();
            }
        }
    }

    /**
     * The answer to a modal's re-evaluation: the one action the payload names, in the scope it
     * names (the page's content or one declared region), re-serialized against the modal's posted
     * state.
     *
     * Only that scope is built: searching every scope would run every region factory, deferred
     * ones included, on every keystroke in any modal. The renderer names the region the action was
     * opened from, so the scope plus the key is the address.
     *
     * Only an action the reader can see answers, it and every component around it asked in turn as
     * a render would ask; otherwise a hidden action's key would read a schema the page never drew.
     * An unknown key or undeclared region answers null, and the renderer keeps the modal as it
     * was.
     *
     * @return array<string, mixed>|null
     */
    private function actionScope(): ?array
    {
        $payload = ReactivePayload::fromRequest($this->requestInstance);
        $key = $payload?->action;

        if ($payload === null || $key === null) {
            return null;
        }

        $region = $payload->region;

        if (! $this->declaresRegion($region)) {
            return null;
        }

        $components = $region === null ? $this->composedContent() : $this->regionComponents($region);

        $this->prepare($components, $region, serializes: false);

        $candidates = $this->reactiveModalActions($components);
        $names = self::reactiveNames($candidates);
        $position = array_find_key($names, static fn (string $name): bool => $name === $key);

        if ($position === null) {
            return null;
        }

        [$action, $ancestors] = $candidates[$position];

        // Records before any visibility read, as v5 orders it (lendPinnedRecords).
        self::lendPinnedRecords($ancestors);

        // The chain names every outer row, so each is found and lent before the row inside it.
        if ($payload->namesOuterRecords && ! $this->outerRowsAnswer($ancestors, $payload->outerRecordsJson)) {
            return null;
        }

        if (! $payload->namesOuterRecords && self::readsBeyondOuterRow($ancestors)) {
            return null;
        }

        $row = null;

        // A row action refused per row is asked of the row its mount pass names.
        if ($action->namesItsRow() || ($action->authorizationLeftForRow() && $action->mountsForRefusal())) {
            $row = $this->rowRecord($ancestors, $payload->record) ?? $this->arrayRow($ancestors, $payload->record);

            if ($row === null || (! $payload->namesOuterRecords && array_find(array_reverse($ancestors), static fn (Component $component): bool => $component instanceof Table)?->namesOuterRow() === true)) {
                return null;
            }
        }

        // Each component is asked against the record it was drawn with.
        self::lendAlong(self::afterNearestTable($ancestors), $row);

        if (! self::visibleAlongChain($action, $ancestors, $row) || self::openerDisabled($ancestors, $row)) {
            return null;
        }

        self::inheritRecord($action, $ancestors, $row);

        // The link that opened it hands its arguments to its mount pass too, as v5 merges them before anything is asked.
        $table = array_find(array_reverse($ancestors), static fn (Component $ancestor): bool => $ancestor instanceof Table);

        if ($row instanceof Model && $table instanceof Table && $this->requestInstance !== null && ($linked = $table->linkedArgumentsFor($action, $row, $this->requestInstance)) !== []) {
            $action->mergeArguments($linked);
        }

        $action->answering();

        // Asked once its record is bound: a nested action's visible() reads the record its
        // opener lends it, as it did where it was drawn.
        if (! $action->isVisible() || $action->isDisabled()) {
            return null;
        }

        // Refused at mount with the refusal as a toast, as v5 refuses it.
        if (($refusal = $action->refusedUnderNotification()) !== null) {
            if ($payload->mounting) {
                $action->sendUnauthorizedNotification($refusal);
            }

            return null;
        }

        $chain = $this->mountedChain($action, $ancestors, $payload);

        if ($chain === null) {
            return null;
        }

        // A mount pass runs mountUsing() before the modal's pass, over a chain whose parents it
        // may judge.
        if ($payload->mounting && $action->hasMountUsing()) {
            $errors = $action->mountErrors($this->mountedChain($action, $ancestors, $payload, mounting: true) ?? []);

            if ($errors !== null) {
                return $action->declinedMountNode($errors);
            }
        }

        self::resolveModalSelects($action, $ancestors);

        return $action->mountedActions($chain, $payload->opening)->toNode();
    }

    /**
     * An action's modal answered alone, on its mount pass or its call, gives its relationship
     * selects the model the nearest table gives them when it draws the action, or the record's.
     *
     * @param  list<Component>  $ancestors
     */
    private static function resolveModalSelects(Action $action, array $ancestors): void
    {
        $table = array_find(array_reverse($ancestors), static fn (Component $ancestor): bool => $ancestor instanceof Table);
        $query = $table instanceof Table ? $table->getQuery() : null;
        $record = $action->getRecord();
        $model = $query !== null ? $query->getModel()::class : ($record instanceof Model ? $record::class : null);

        if ($model !== null) {
            $action->modalSchemaForm()->model($model);
        }
    }

    /**
     * A page form's component action: every component from the form inward visible with the
     * form's call state, and the action given the form's record, as v5's falls back to its
     * schema's. True for an action in no form.
     *
     * @param  list<Component>  $ancestors
     */
    private static function formAnswers(Action $action, array $ancestors): bool
    {
        $index = array_find_key($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Form);
        $form = $index === null ? null : $ancestors[$index];

        if (! $form instanceof Form) {
            return true;
        }

        // An item action is asked for its item apart.
        $asked = [...array_slice($ancestors, $index + 1), ...($action->callNamesItem() ? [] : [$action])];

        if (array_any($asked, static fn (Component $component): bool => ! $component->isVisible())) {
            return false;
        }

        if ($action->getRecord() === null && $form->getRecord() !== null) {
            $action->record($form->getRecord());
        }

        return true;
    }

    /**
     * v5 resolves every record in the chain before it asks any visibility, so the row an action
     * names is fetched first, and the outer row of a table inside a row's modal. A pinned opener
     * lends its record with no row named, whichever table's modal draws it.
     *
     * @param  list<Component>  $ancestors
     */
    private static function lendPinnedRecords(array $ancestors): void
    {
        $segment = [];

        foreach ($ancestors as $ancestor) {
            if ($ancestor instanceof Table) {
                self::lendAlong($segment, null);
                $segment = [];

                continue;
            }

            $segment[] = $ancestor;
        }
    }

    /**
     * Every component around the action, then, for a named row, v5's refusal to mount an action
     * hidden for its record. That is asked where the table draws it, of the row actions it
     * serializes per row, never of what their modals draw; an outer table's are asked of the
     * outer row.
     *
     * @param  list<Component>  $ancestors
     * @param  Model|array<string, mixed>|null  $row
     */
    private static function visibleAlongChain(Action $action, array $ancestors, Model|array|null $row): bool
    {
        if (! array_all($ancestors, static fn (Component $component): bool => $component->isVisible())) {
            return false;
        }

        return $row === null
            || array_all(self::rowLevel([...self::afterNearestTable($ancestors), $action]), static fn (Action|ActionGroup $component): bool => $component->isVisibleForRecord($row));
    }

    /**
     * Whether an action around this one is disabled: v5 refuses to mount a disabled action, so
     * nothing its modal draws can be mounted or called. A row action is asked for its row.
     *
     * @param  list<Component>  $ancestors
     * @param  Model|array<string, mixed>|null  $row
     */
    private static function openerDisabled(array $ancestors, Model|array|null $row): bool
    {
        $rowLevel = $row === null ? [] : self::rowLevel(self::afterNearestTable($ancestors));

        return array_any($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Action
            && ($row !== null && in_array($ancestor, $rowLevel, true) ? $ancestor->isDisabledForRecord($row) : $ancestor->isDisabled()));
    }

    /**
     * v5 hands a nested action its parent's record unless it holds one: its own, else the
     * nearest opener's own, else the row.
     *
     * @param  list<Component>  $ancestors
     * @param  Model|array<string, mixed>|null  $row  a records() table's row is its array, as v5's custom data table hands it
     */
    private static function inheritRecord(Action $action, array $ancestors, Model|array|null $row): void
    {
        if ($action->getRecord() === null) {
            foreach (array_reverse($ancestors) as $ancestor) {
                if ($ancestor instanceof Table) {
                    break;
                }

                if ($ancestor instanceof Action && $ancestor->getRecord() !== null) {
                    $action->record($ancestor->getRecord());

                    break;
                }
            }
        }

        if ($action->getRecord() !== null || $row === null) {
            return;
        }

        $action->record($row);

        if (! $row instanceof Model) {
            return;
        }

        // The record is known only now; the table's own build injected each async select's
        // options url before any row was drawn.
        foreach (array_reverse($ancestors) as $ancestor) {
            if ($ancestor instanceof Table) {
                $ancestor->bindRowAsyncOptionUrls($action, $row);

                break;
            }
        }
    }

    /**
     * A nested modal's chain, root first, itself last: the actions whose modals enclose it on this
     * page, found by the page's own walk, each over the state the re-evaluation posted for its key.
     * The client supplies state and nothing else, so a posted key naming any other action is
     * ignored. Null for a chain that cannot be read.
     *
     * On a mount pass each parent may be judged, at its place in the chain nearest first.
     *
     * @param  list<Component>  $ancestors
     * @return list<MountedAction>|null
     */
    private function mountedChain(Action $action, array $ancestors, ReactivePayload $payload, bool $mounting = false): ?array
    {
        // A modal reading no parent needs no chain, and its parents need no key.
        if (! $action->modalReadsParent()) {
            return [];
        }

        try {
            $posted = MountedAction::entries($payload->parents);
        } catch (ValidationException) {
            return null;
        }

        $states = [];

        foreach ($posted as [$key, $state]) {
            if (array_key_exists($key, $states)) {
                return null;
            }

            $states[$key] = $state;
        }

        $parents = [];

        foreach ($ancestors as $ancestor) {
            if ($ancestor instanceof Action) {
                $parents[] = $ancestor;
            }
        }

        $chain = [];

        foreach ($parents as $index => $parent) {
            $state = $states[$parent->requireParentScopeKey()] ?? [];

            // The renderer indexes a parent's errors nearest first, the reverse of this walk.
            $chain[] = $mounting ? MountedAction::forMount($parent, $state, count($parents) - 1 - $index) : MountedAction::forScope($parent, $state);
        }

        return [...$chain, MountedAction::forScope($action, $payload->state ?? [])];
    }

    /**
     * Lends each component after a table's row action the record it was drawn with: the row that
     * action's modal lends, or the record the nearest opener holding its own lends in its place.
     * The row action is drawn once for every row, with none.
     *
     * @param  list<Component>  $components  from the table's row action inward
     * @param  Model|array<string, mixed>|null  $row
     */
    private static function lendAlong(array $components, Model|array|null $row): void
    {
        $rooted = false;
        $lent = null;

        foreach ($components as $component) {
            if (! $rooted) {
                if ($component instanceof Action) {
                    $rooted = true;
                    $lent = $component->getRecord() ?? $row;
                }

                continue;
            }

            if ($component instanceof Action && $component->getRecord() !== null) {
                $lent = $component->getRecord();

                continue;
            }

            if ($lent !== null) {
                $component->applyReactiveContext(ReactiveContext::recordOnly($lent));
            }
        }
    }

    /**
     * The tables outside the nearest one whose row an action's path passes through, each with the
     * components from it to the next table, that table included: the rows a call names, outermost
     * first, in its CALL_OUTER list (v5 resolves each mounted parent's record in turn,
     * InteractsWithActions::resolveActions()).
     *
     * @param  list<Component>  $ancestors
     * @return list<array{0: Table, 1: list<Component>}>
     */
    private static function outerRowPath(array $ancestors): array
    {
        $tables = array_keys(array_filter($ancestors, static fn (Component $component): bool => $component instanceof Table));
        $found = [];

        foreach (array_slice($tables, 0, -1) as $position => $index) {
            $table = $ancestors[$index];
            $segment = array_slice($ancestors, $index + 1, $tables[$position + 1] - $index);
            $opener = array_last(self::rowLevel($segment));

            if ($table instanceof Table && $opener instanceof Action && $opener->callNamesRecord()) {
                $found[] = [$table, $segment];
            }
        }

        return $found;
    }

    /**
     * For a call from a table inside a row's modal: whether the posted list names, outermost first,
     * one row for every table on the path, each found through its own table's query with the rows
     * further out lent and its opener visible and enabled (its authorization among them) for it.
     * Each row is lent to what its modal draws on the way in.
     *
     * @param  list<Component>  $ancestors
     */
    private function outerRowsAnswer(array $ancestors, mixed $posted): bool
    {
        $path = self::outerRowPath($ancestors);

        // Ignored where no row's modal holds the call: the reader's own query string rides every call.
        if ($path === []) {
            return true;
        }

        $keys = is_string($posted) ? json_decode($posted, true) : null;

        if (! is_array($keys) || ! array_is_list($keys) || count($keys) !== count($path) || $this->requestInstance === null) {
            return false;
        }

        foreach ($path as $position => [$table, $segment]) {
            $key = $keys[$position];
            $record = is_string($key) && $key !== '' ? $table->findRecord($key, $this->requestInstance) ?? $table->findArrayRecord($key, $this->requestInstance) : null;

            if ($record === null) {
                return false;
            }

            foreach (self::rowLevel($segment) as $opener) {
                if (! $opener->isVisibleForRecord($record) || ($opener instanceof Action && $opener->isDisabledForRecord($record))) {
                    return false;
                }
            }

            self::lendAlong($segment, $record);
        }

        return true;
    }

    /**
     * Whether something drawn in the modal of a row further out than the nearest table's outer one
     * reads the record it was drawn with and is lent none: no key names a row that far out, so the
     * request answers nothing rather than ask it with no record.
     *
     * @param  list<Component>  $ancestors
     */
    private static function readsBeyondOuterRow(array $ancestors): bool
    {
        $tables = array_keys(array_filter($ancestors, static fn (Component $component): bool => $component instanceof Table));

        for ($position = 0; $position + 2 < count($tables); $position++) {
            $lent = false;
            $rooted = false;

            foreach (array_slice($ancestors, $tables[$position] + 1, $tables[$position + 1] - $tables[$position] - 1) as $component) {
                if (! $rooted) {
                    $rooted = $component instanceof Action;
                    $lent = $rooted && $component->getRecord() !== null;

                    continue;
                }

                if ($component instanceof Action && $component->getRecord() !== null) {
                    $lent = true;

                    continue;
                }

                if (! $lent && $component->visibilityReadsRecord()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The row actions a table serializes per row, where it asks their record visibility: the groups
     * holding the row action and the row action itself, before anything its modal draws.
     *
     * @param  list<Component>  $components  from the table's row action inward
     * @return list<Action|ActionGroup>
     */
    private static function rowLevel(array $components): array
    {
        $found = [];

        foreach ($components as $component) {
            if ($component instanceof ActionGroup) {
                $found[] = $component;

                continue;
            }

            if ($component instanceof Action) {
                $found[] = $component;
            }

            break;
        }

        return $found;
    }

    /** Whether the region's placeholder sits inside a form in the page's content. */
    private function regionSitsInForm(string $name): bool
    {
        foreach ($this->composedContent() as $component) {
            foreach ($component->subtreeComponents() as $form) {
                if (! $form instanceof Form) {
                    continue;
                }

                foreach ($form->subtreeComponents() as $descendant) {
                    if ($descendant instanceof Region && $descendant->getName() === $name) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param  list<Component>  $ancestors
     * @return list<Component>
     */
    private static function afterNearestTable(array $ancestors): array
    {
        $index = array_find_key(
            array_reverse($ancestors, preserve_keys: true),
            static fn (Component $ancestor): bool => $ancestor instanceof Table,
        );

        return $index === null ? $ancestors : array_slice($ancestors, $index + 1);
    }

    /** @param  list<Component>  $ancestors */
    private static function holdsAction(array $ancestors): bool
    {
        return array_any($ancestors, static fn (Component $ancestor): bool => $ancestor instanceof Action);
    }

    /**
     * The array row a records() table draws under the key, for the call route.
     *
     * @param  list<Component>  $ancestors
     * @return array<string, mixed>|null
     */
    private function arrayRow(array $ancestors, mixed $key): ?array
    {
        if (! is_string($key) || $key === '' || $this->requestInstance === null) {
            return null;
        }

        return array_find(array_reverse($ancestors), static fn (Component $ancestor): bool => $ancestor instanceof Table)
            ?->findArrayRecord($key, $this->requestInstance);
    }

    /**
     * The record a row action's modal is drawn against: the row the request names, found through
     * the nearest table's query with the reader's search and filters, as in v5. None for a key that
     * table cannot reach.
     *
     * @param  list<Component>  $ancestors
     */
    private function rowRecord(array $ancestors, mixed $key): ?Model
    {
        if (! is_string($key) || $key === '' || $this->requestInstance === null) {
            return null;
        }

        return array_find(
            array_reverse($ancestors),
            static fn (Component $ancestor): bool => $ancestor instanceof Table,
        )?->findRecord($key, $this->requestInstance);
    }

    /**
     * The answer to a page form's re-evaluation: the one form the payload names, in the scope it
     * names, built against its posted state. The envelope is not built, so no other form is
     * rebuilt from its defaults and no table beside it runs its query on a keystroke.
     *
     * Unlike an action's, the deferred pass runs: a section withheld inside the form is filled
     * here when the loaded set names it, which is how the form's follow-up fetches it. Only a
     * visible form answers, as in actionScope(); an unknown name or undeclared region answers
     * null.
     *
     * @return array<string, mixed>|null
     */
    private function formScope(): ?array
    {
        $payload = ReactivePayload::fromRequest($this->requestInstance);
        $key = $payload?->pageForm();

        if ($payload === null || $key === null || $key === '') {
            return null;
        }

        $region = $payload->region;

        if (! $this->declaresRegion($region)) {
            return null;
        }

        $components = $region === null ? $this->composedContent() : $this->regionComponents($region);

        $this->prepare($components, $region, serializes: true);

        $loaded = $this->requestInstance === null ? [] : $this->loadedKeys($this->requestInstance);

        foreach ($this->reactiveForms($components) as [$form, $ancestors]) {
            if ($form->reactiveScopeKey() !== $key) {
                continue;
            }

            foreach ([...$ancestors, $form] as $component) {
                if (! $component->isVisible()) {
                    return null;
                }

                // A form inside a container this request leaves withheld is not on the reader's
                // page either: the follow-up that names the container draws it and answers then.
                if ($component instanceof DefersLoading && $component->isLoadingDeferred() && ! in_array($component->deferredLoadingKey(), $loaded, true)) {
                    return null;
                }
            }

            return $form->toNodeWithin($ancestors);
        }

        return null;
    }

    /**
     * Every reactive form in this scope, each beside the components it sits
     * inside, in document order: the page-form walk of reactiveModalActions().
     *
     * @param  array<Component>  $components
     * @param  list<Component>  $ancestors
     * @return list<array{0: Form, 1: list<Component>}>
     */
    private function reactiveForms(array $components, array $ancestors = []): array
    {
        $found = [];

        foreach ($components as $component) {
            if ($component instanceof Form) {
                if ($component->needsReactiveEvaluation()) {
                    $found[] = [$component, $ancestors];
                }

                continue;
            }

            foreach ($this->reactiveForms($component->actionSearchChildren(), [...$ancestors, $component]) as $path) {
                $found[] = $path;
            }
        }

        return $found;
    }

    /**
     * Decides, for every deferred node in this scope, whether this request withholds it. A full
     * response withholds every one; a partial reload fills a node only when the renderer named its
     * key in the loaded set, so a section scrolling into view, or a sort, fills what was asked for
     * and nothing else.
     *
     * Keys are checked on every call, request or not, so a parity test building the envelope
     * directly still meets v5's `LogicException` rule. Only the withholding needs a request:
     * `envelope()` called directly serializes everything.
     *
     * Visibility is not evaluated here: a visibility closure may read form state, which exists
     * only once its form serializes, so asking this early throws. Two deferred nodes sharing a key
     * are refused even when a condition would hide one.
     *
     * @param  array<Component>  $components
     */
    private function prepareDeferredNodes(array $components, bool $inDeferredRegion): void
    {
        $deferred = [];
        $insideAction = [];
        $lazyBadges = [];

        // A picker in an action's modal builds its table once it has a context, which no form around it gives, so the walk below finds that table.
        foreach ($components as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                if ($descendant instanceof Action) {
                    $descendant->giveModalFieldsContext();
                }
            }
        }

        foreach ($components as $component) {
            $descendants = $component->subtreeComponents();

            foreach ($descendants as $descendant) {
                if ($descendant instanceof Table) {
                    array_push($descendants, ...self::pickerTablesInActions($descendant));
                }
            }

            foreach ($descendants as $descendant) {
                // Document order puts a form or an action before everything inside it. Their
                // refusals run here too, not only at serialization: one inside a withheld
                // container first serializes on the follow-up, as a 500, and a container an action
                // refuses is never registered, so its refusal is what the author reads.
                if ($descendant instanceof Form) {
                    $descendant->refuseDeferredItemAndStepContainers();
                }

                if ($descendant instanceof Action) {
                    $descendant->refuseDeferredContainersInSchema();

                    foreach (array_slice($descendant->subtreeComponents(), 1) as $member) {
                        $insideAction[spl_object_id($member)] = true;
                    }
                }

                if ($descendant instanceof Tab && $descendant->isBadgeLazyLoaded() && ! isset($insideAction[spl_object_id($descendant)])) {
                    $lazyBadges[] = $descendant;
                }

                if (! $descendant instanceof DefersLoading) {
                    continue;
                }

                if (! $descendant instanceof Table && isset($insideAction[spl_object_id($descendant)])) {
                    continue;
                }

                if (! $descendant->isLoadingDeferred()) {
                    continue;
                }

                $key = $this->guardDeferredNode($descendant, $inDeferredRegion);

                if (isset($deferred[$key]) && $deferred[$key] !== $descendant) {
                    throw new LogicException(sprintf(
                        'Two deferred nodes in one scope share the key "%s". The renderer asks for a deferred node by its key, so each needs its own. The check covers one scope, the page\'s content or one region, because a region\'s content is built on its own request.',
                        $key,
                    ));
                }

                $deferred[$key] = $descendant;
            }
        }

        $request = $this->requestInstance;

        if ($request === null) {
            return;
        }

        $loaded = $this->loadedKeys($request);
        self::shareItemPickerTables($components, $loaded);

        foreach ($deferred as $key => $node) {
            if (! in_array($key, $loaded, true)) {
                $node->withhold();
            }
        }

        // A tab with no key cannot be asked for, so its badge is drawn with the page.
        foreach ($lazyBadges as $tab) {
            $key = $tab->deferredLoadingKey();

            if ($key !== null && ! in_array('badge:'.$key, $loaded, true)) {
                $tab->withholdBadge();
            }
        }
    }

    /**
     * A picker in a repeater item or builder block is not one component but a row's clone, so its
     * template field is told the loaded set and every clone, drawn later, answers to it. An action's
     * modal schema is walked too, a table's own actions included.
     *
     * @param  array<Component>  $components
     * @param  list<string>  $loaded
     */
    private static function shareItemPickerTables(array $components, array $loaded): void
    {
        foreach ($components as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                if ($descendant instanceof Table) {
                    self::shareItemPickerTables($descendant->actionSearchChildren(), $loaded);
                }

                if (! $descendant instanceof Repeater && ! $descendant instanceof Builder) {
                    continue;
                }

                $templates = $descendant instanceof Builder
                    ? $descendant->itemTemplateComponents()
                    : [$descendant];

                foreach ($templates as $template) {
                    foreach ($template->reactiveComponents() as $member) {
                        if ($member instanceof ModalTableSelect) {
                            $member->shareTableAcrossItems((string) $descendant->getName(), $template instanceof Block ? $template->blockType() : '', $loaded);
                        }
                    }
                }
            }
        }
    }

    /**
     * The tables of the pickers in a table's own actions, which the walk does not enter.
     *
     * @return list<Table>
     */
    private static function pickerTablesInActions(Table $table): array
    {
        $tables = [];

        foreach ($table->actionSearchChildren() as $child) {
            foreach ($child->subtreeComponents() as $action) {
                if (! $action instanceof Action) {
                    continue;
                }

                $action->giveModalFieldsContext();

                foreach ($action->subtreeComponents() as $member) {
                    if ($member instanceof Table) {
                        $tables[] = $member;
                    }
                }
            }
        }

        return $tables;
    }

    /**
     * The refusals that need the page's view of a deferred node, returning its
     * key. Each refused placement would accept `deferLoading()` and do nothing
     * with it, or do worse than nothing.
     */
    private function guardDeferredNode(DefersLoading&Component $node, bool $inDeferredRegion): string
    {
        $key = $node->deferredLoadingKey();

        if ($key === null) {
            throw new LogicException(sprintf(
                'A deferred %s has no key. The renderer asks for a deferred node by its key, so give it one with key().',
                class_basename($node),
            ));
        }

        if (! $node instanceof Table) {
            foreach ($node->withheldSubtree() as $descendant) {
                if ($descendant instanceof ModalTableSelect) {
                    throw new LogicException(sprintf(
                        'The modal table select "%s" sits inside the deferred "%s" container. Its table already loads when its slide-over opens, and would wait for the container\'s follow-up first. Draw the picker outside the deferred container.',
                        $descendant->getName(),
                        $key,
                    ));
                }

                if ($descendant instanceof Table && $descendant->isLoadingDeferred()) {
                    throw new LogicException(sprintf(
                        'The table "%s" defers its loading inside the deferred "%s" container, which already defers it: the table would wait for a second request after the first. Drop one of the two deferLoading() calls.',
                        $descendant->deferredLoadingKey(),
                        $key,
                    ));
                }
            }

            return $key;
        }

        if ($inDeferredRegion && $node->modalTableSelectName() !== null) {
            throw new LogicException(sprintf(
                'The modal table select "%s" sits inside a deferred region. Its table already loads when its slide-over opens, and would wait for the region first. Draw the picker in a region that is not deferred.',
                $node->modalTableSelectName(),
            ));
        }

        if ($inDeferredRegion) {
            throw new LogicException(sprintf(
                'The table "%s" defers its loading inside a deferred region, which already defers it. Drop deferLoading() from the table or DeferredRegion from the region.',
                $key,
            ));
        }

        return $key;
    }

    /**
     * The loaded set, read only on a partial reload of this page. The partial
     * test is Inertia's own (`PropsResolver`'s constructor), so the page and
     * the resolver can never disagree about what kind of request this is.
     *
     * @return list<string>
     */
    private function loadedKeys(Request $request): array
    {
        if ($this->pageComponent === null || $request->header(Header::PARTIAL_COMPONENT) !== $this->pageComponent) {
            return [];
        }

        $header = $request->header(self::LOADED_HEADER);

        if (! is_string($header) || $header === '') {
            return [];
        }

        return array_map(rawurldecode(...), explode(',', $header));
    }

    /**
     * Refuses a reactive form whose re-evaluation endpoint nothing answers. The URL is derived
     * from the request by string arithmetic, so it is a claim about the route table; checking it
     * here fails at render rather than with a 404 on the reader's first interaction.
     */
    private static function assertReactiveEndpointIsRouted(string $url): void
    {
        if (self::matchRoute(Request::create($url, 'POST')) instanceof Route) {
            return;
        }

        throw new RuntimeException(sprintf(
            'A reactive form on this page posts state to %s, and no POST route answers it, so re-evaluation would 404 on the first interaction. Register the page through Page::route(), which pairs the GET with its %s twin, or register the twin beside your own route.',
            $url,
            self::REACTIVE_SEGMENT,
        ));
    }

    /**
     * Refuses a gating wizard or a live() field whose form or action posts to a route of this
     * application without HandlePrecognitiveRequests. Both validate through Precognition at that
     * url, and without the middleware the route runs its handler as a submission, so Next or a
     * blur writes. A route that excludes the middleware declares that its controller answers
     * Precognition itself, as Oriel's own write routes do. A url on another host, or one no route
     * here answers, is not this check's to judge.
     *
     * @param  array<mixed>  $tree  serialized nodes
     */
    private function assertPrecognitionIsHandled(array $tree): void
    {
        foreach (self::precognitiveTargets($tree) as $target) {
            $route = $this->routeFor($target['url'], $target['method']);

            if ($route === null || self::handlesPrecognition($route)) {
                continue;
            }

            throw new LogicException(sprintf(
                '%s in %s validates through Precognition at %s %s, and that route does not run HandlePrecognitiveRequests, so it would run its handler as an ordinary submission. Add ->middleware(HandlePrecognitiveRequests::class) to the route, or ->withoutMiddleware(HandlePrecognitiveRequests::class) when its controller answers Precognition itself.',
                $target['surface'],
                $target['poster'],
                $target['method'],
                $target['url'],
            ));
        }
    }

    /**
     * Each url a gating wizard or a live() field validates at, once per method and url, with the
     * first thing that sends it. A form or an action posts what it holds, up to the next one. A
     * table resets that, because its filters validate nowhere, while its actions, kept in its
     * props, still post; so props are walked too.
     *
     * @param  array<mixed>  $value
     * @param  array{url: string, method: string, poster: string}|null  $poster
     * @return array<string, array{url: string, method: string, poster: string, surface: string}>
     */
    private static function precognitiveTargets(array $value, ?array $poster = null): array
    {
        $found = [];
        $type = $value['type'] ?? null;
        $props = $value['props'] ?? null;

        if (is_string($type) && is_array($props)) {
            $poster = match ($type) {
                'form', 'action' => self::poster($type, $props),
                'table' => null,
                default => $poster,
            };

            $surface = match (true) {
                $type === 'wizard' && ($props['skippable'] ?? false) !== true => 'The wizard',
                ($props['live'] ?? false) === true => sprintf('The live() field "%s"', is_string($props['name'] ?? null) ? $props['name'] : $type),
                default => null,
            };

            if ($poster !== null && $surface !== null) {
                $found[$poster['method'].' '.$poster['url']] = [...$poster, 'surface' => $surface];
            }
        }

        foreach ($value as $child) {
            if (is_array($child)) {
                $found += self::precognitiveTargets($child, $poster);
            }
        }

        return $found;
    }

    /**
     * Where a form or an action's modal posts, or null when it posts nowhere or reads (a GET
     * cannot write, so Precognition reaching its handler is harmless).
     *
     * @param  array<mixed>  $props
     * @return array{url: string, method: string, poster: string}|null
     */
    private static function poster(string $type, array $props): ?array
    {
        $url = $props['action'] ?? null;
        $method = strtoupper(is_string($props['method'] ?? null) ? $props['method'] : 'post');

        if (! is_string($url) || $url === '' || $method === 'GET') {
            return null;
        }

        $label = $props['label'] ?? null;

        return [
            'url' => $url,
            'method' => $method,
            'poster' => $type === 'form' ? 'the form' : sprintf('the action "%s"', is_string($label) ? $label : $url),
        ];
    }

    /** The route this application dispatches the url to, or null for another host or no route. */
    private function routeFor(string $url, string $method): ?Route
    {
        $request = $this->request();
        $host = parse_url($url, PHP_URL_HOST);

        if (is_string($host) && strcasecmp($host, $request->getHost()) !== 0) {
            return null;
        }

        return self::matchRoute(Request::create(is_string($host) ? $url : $request->getSchemeAndHttpHost().'/'.ltrim($url, '/'), $method));
    }

    /**
     * Whether the probe dispatches to the controller action. A page with no route to that action
     * answers from the route table's action index, without matching the probe against every route.
     */
    private static function routesTo(Request $probe, string $action): bool
    {
        return RouteFacade::getRoutes()->getByAction($action) instanceof Route
            && self::matchRoute($probe)?->getActionName() === $action;
    }

    /**
     * Matched without binding: RouteCollection::match() would call bind() on the matched route
     * and mutate shared state during serialization. Fallback routes go last, as in that match.
     */
    private static function matchRoute(Request $probe): ?Route
    {
        $routes = RouteFacade::getRoutes()->get($probe->getMethod());

        foreach ([false, true] as $fallback) {
            foreach ($routes as $route) {
                if ($route->isFallback === $fallback && $route->matches($probe)) {
                    return $route;
                }
            }
        }

        return null;
    }

    /**
     * Whether HandlePrecognitiveRequests runs on the route, as the router resolves its aliases,
     * groups and exclusions, or in the kernel's global stack, or whether the route excludes it.
     */
    private static function handlesPrecognition(Route $route): bool
    {
        // The kernel first: building it is what hands the router its aliases and groups.
        $global = self::globalMiddleware(app(KernelContract::class));
        $router = app(Router::class);

        $middleware = [
            ...$router->resolveMiddleware($route->excludedMiddleware()),
            ...$router->gatherRouteMiddleware($route),
            ...$global,
        ];

        return array_any(
            $middleware,
            static fn (mixed $entry): bool => is_string($entry) && is_a(Str::before($entry, ':'), HandlePrecognitiveRequests::class, true),
        );
    }

    /**
     * The kernel's global stack. The contract declares no reader, so a kernel that is not the
     * framework's has none to offer.
     *
     * @return array<mixed>
     */
    private static function globalMiddleware(KernelContract $kernel): array
    {
        return $kernel instanceof Kernel ? $kernel->getGlobalMiddleware() : [];
    }

    /**
     * The page's regions: region name to a factory returning that region's content, as the same
     * flat sibling list `content()` returns. Empty by default, and a page declaring none emits no
     * `regions` prop.
     *
     * The factory is separate from `content()`, where a `Region::make($name)` placeholder marks
     * the render position: resolving a region declared inside `content()` would rebuild the whole
     * page on every region reload.
     *
     * A value is a plain factory, resolved with the first paint, or a `DeferredRegion` wrapping
     * one, which is not. The deferral is declared here rather than on the placeholder because
     * `regionProps()` runs on every request before Inertia filters, so reading it off `content()`
     * would rebuild the page on every region partial.
     *
     * @return array<string, (callable(): array<Component>)|DeferredRegion>
     */
    protected function regions(): array
    {
        return [];
    }

    /**
     * Regions the page declares on the author's behalf, the lazy widgets of InteractsWithHeader.
     *
     * @return array<string, DeferredRegion>
     */
    protected function widgetRegions(): array
    {
        return [];
    }

    /**
     * Whether this request is a partial reload of the painted page asking for its envelope, as a
     * table's state visit does. A lazy widget is then drawn with the envelope, so it follows the
     * table as v5's widgets re-render with their page.
     */
    protected function redrawsEnvelope(): bool
    {
        $only = $this->requestInstance?->header(Header::PARTIAL_ONLY);

        return is_string($only)
            && $this->pageComponent !== null
            && $this->requestInstance->header(Header::PARTIAL_COMPONENT) === $this->pageComponent
            && in_array('envelope', explode(',', $only), true);
    }

    /**
     * Whether this request is Inertia loading deferred regions of the painted page and nothing
     * else, a background read the reader did not ask for. Only for a client that marks none of its
     * visits: the renderer says which reads are background, and a table's state visit inside such
     * a region, which asks for the same key, is guessed as one only without that mark.
     */
    private function asksOnlyForDeferredRegions(): bool
    {
        $only = $this->requestInstance?->header(Header::PARTIAL_ONLY);

        if (! is_string($only) || $this->requestInstance->hasHeader(SkipUnchangedSessionWrite::BACKGROUND_HEADER) || ! $this->requestInstance->isMethod('GET') || $this->requestInstance->header(Header::PARTIAL_COMPONENT) !== $this->pageComponent) {
            return false;
        }

        $deferred = array_map(static fn (string $name): string => self::REGIONS_PROP.'.'.$name, array_keys($this->deferredRegionTriggers()));

        return array_diff(explode(',', $only), $deferred) === [];
    }

    /** @return array<string, (callable(): array<Component>)|DeferredRegion> */
    private function declaredRegions(): array
    {
        return [...$this->widgetRegions(), ...$this->regions()];
    }

    /**
     * The shell's render hook regions this page has a hook for, keyed `hook-<point>`. Reserved names
     * kept out of declaredRegions(), so no placeholder can name one and the envelope check holds.
     * Decided by scope alone: no hook closure runs until a request asks for the region's prop.
     *
     * @return array<string, callable(): array<Component>>
     */
    private function hookRegions(): array
    {
        $regions = [];

        foreach (PanelsRenderHook::CHROME as $hook) {
            if (OrielView::matches($hook, $this)) {
                $regions[Region::HOOK_PREFIX.$hook->point()] = fn (): array => $this->chromeHookNodes($hook);
            }
        }

        return $regions;
    }

    /**
     * What a chrome hook returns, refused where the shell cannot give it a seat: a table, a region
     * or a form needs the page's own endpoints and state, which a point outside the page lacks.
     *
     * @return list<Component>
     */
    private function chromeHookNodes(PanelsRenderHook $hook): array
    {
        $nodes = OrielView::nodes($hook, $this, method_exists($this, 'getRecord') ? ['record' => $this->getRecord()] : []);

        foreach ($nodes as $node) {
            if ($hook->isMenuItems() && ! $node instanceof Action) {
                throw new RuntimeException(sprintf('The "%s" hook draws in the user menu and takes actions only, and got %s. A menu item is an action: use Action::make().', $hook->value, class_basename($node)));
            }

            if ($node instanceof Action && $hook->isMenuItems() && $node->isConfirmationRequired()) {
                throw new RuntimeException(sprintf('An action in the "%s" hook cannot require confirmation: a user menu item fires on select, with no dialog to confirm it in.', $hook->value));
            }

            if ($node instanceof Table || $node instanceof Region || $node instanceof Form) {
                throw new RuntimeException(sprintf(
                    'A %s cannot go in a chrome hook ("%s"): the shell draws it outside the page, so it has no table state, region or form to answer to. Put it in a page hook, or link to a page that draws it.',
                    class_basename($node),
                    $hook->value,
                ));
            }
        }

        return $nodes;
    }

    /**
     * The `regions` prop, or nothing when the page declares no region.
     *
     * The outer value must stay a plain array with closure leaves: Inertia applies the partial
     * filter per key through plain arrays, but stops filtering beneath a level that is itself a
     * closure.
     *
     * @return array<string, array<string, callable(): list<array<string, mixed>>>>
     */
    private function regionProps(): array
    {
        $declared = $this->declaredRegions();

        array_map(Region::assertNotReserved(...), array_keys($declared));

        $regions = [...$declared, ...$this->hookRegions()];

        if ($regions === []) {
            return [];
        }

        $props = [];

        foreach ($regions as $name => $declaration) {
            Region::assertValidName($name);

            $resolve = fn (): array => $this->regionNodes($name);

            $props[$name] = match (true) {
                // Not deferred: an ordinary closure leaf Inertia's partial filter skips per key.
                ! $declaration instanceof DeferredRegion => $resolve,

                // Load triggered. `Inertia::defer()` keeps the key out of the first response and
                // never invokes the closure for it, so none of this region's queries run on first
                // paint; the client then replays the group's paths as a partial.
                //
                // `rescue: true`, so a region that throws is reported and dropped and its path
                // named in `rescuedProps` for `<Deferred>`'s rescue slot, rather than covering an
                // already painted page with Inertia's error dialog.
                $declaration->trigger() === DeferTrigger::Load => Inertia::defer(
                    $resolve,
                    $declaration->groupFor($name),
                    rescue: true,
                ),

                // Visible triggered. An optional prop is the only type that stays out of the first
                // response without advertising itself, so Inertia's client does not fetch it and
                // the renderer's observer decides when. Inertia's own is not `Rescuable`, so this
                // subclass is, and a failure is contained as the load trigger's is.
                default => new class($resolve) extends OptionalProp implements Rescuable
                {
                    #[\Override]
                    public function shouldRescue(): bool
                    {
                        return true;
                    }
                },
            };
        }

        return [self::REGIONS_PROP => [...$props, self::REGIONS_PLACEHOLDER => Inertia::always(true)]];
    }

    /**
     * The trigger each declared region defers under, keyed by name, stamped onto the placeholders.
     * Empty for a page with no deferred region, which keeps the marker off it.
     *
     * @return array<string, DeferTrigger>
     */
    private function deferredRegionTriggers(): array
    {
        $triggers = [];

        foreach ($this->declaredRegions() as $name => $declaration) {
            if ($declaration instanceof DeferredRegion) {
                $triggers[$name] = $declaration->trigger();
            }
        }

        return $triggers;
    }

    /**
     * One region's serialized content. Visibility applies as a container applies it to its
     * children: an invisible component's subtree is never evaluated.
     *
     * @return list<array<string, mixed>>
     */
    private function regionNodes(string $name): array
    {
        $checked = $this->regionComponents($name);

        // A region's forms are wired for reactivity as content()'s are; unwired, a reactive form
        // in any region threw on its first `$get()`. After the element check so it gets real
        // components, and before serialization because serialization reads the wiring.
        $this->prepare($checked, $name, serializes: true);
        // A region drawn inside a form saves that form, as the renderer draws it in place, so the
        // content is walked for its placement only once an orphan is found.
        if (($orphan = Action::saveTriggerOutsideForms($checked)) !== null && ! $this->regionSitsInForm($name)) {
            $orphan->refuseAsOrphanSaveTrigger();
        }

        $nodes = [];

        foreach ($checked as $component) {
            if ($component->isVisible()) {
                $nodes[] = $component->toNode();
            }
        }

        $this->guardRegionIdentity($name, $nodes);
        $this->assertPrecognitionIsHandled($nodes);

        return $nodes;
    }

    /**
     * @return (callable(): array<Component>)|DeferredRegion
     */
    private function regionDeclaration(string $name): callable|DeferredRegion
    {
        return $this->declaredRegions()[$name] ?? $this->hookRegions()[$name] ?? throw new RuntimeException(sprintf(
            '%s has no region named "%s".',
            static::class,
            $name,
        ));
    }

    /**
     * One region's components, built and checked but not wired or serialized: what regionNodes()
     * serializes and a modal's re-evaluation searches.
     *
     * @return list<Component>
     */
    private function regionComponents(string $name): array
    {
        $declaration = $this->regionDeclaration($name);

        // One resolution path either way: a deferred region is the same content behind the same
        // visibility rules, arriving on a second request.
        $factory = $declaration instanceof DeferredRegion ? $declaration->factory() : $declaration;

        // Widened from the declared array<Component>: the value comes from author code, so the
        // element check below is a real guard and earns a legible error.
        /** @var array<mixed> $components */
        $components = $factory();

        $checked = [];

        foreach ($components as $component) {
            if (! $component instanceof Component) {
                throw new RuntimeException(sprintf(
                    'The "%s" region of %s must return a list of components, the same flat sibling list content() returns.',
                    $name,
                    static::class,
                ));
            }

            $checked[] = $component;
        }

        return $this->withTableHooks($checked);
    }

    /**
     * A region's name is its table's query string identity, so a table's state and its reloads can
     * never address different names.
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
     * The page body as a flat sibling list, as v5's content() does: an ordered container of sibling
     * components with no forced single root. The base class supplies that root (see envelope()); an
     * author who needs a different one returns a single-element list holding their own container.
     *
     * @return array<Component>
     */
    abstract protected function content(): array;

    public function getTitle(): string
    {
        return static::$title ?? self::derivedTitle();
    }

    /** Falls back to the title, as v5's does, without its "Page" suffix (ADR-0145). */
    #[\Override]
    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? static::$title ?? self::derivedTitle();
    }

    private static function derivedTitle(): string
    {
        $name = class_basename(static::class);
        $stem = Str::chopEnd($name, 'Page');

        return Str::headline($stem === '' ? $name : $stem);
    }

    /**
     * v5's `generateNavigationItems()`: the given pages as sub navigation items, each the reader may
     * open, this page marked active. A record page's resource returns them from
     * `getRecordSubNavigation()`, with the record the page shows.
     *
     * @param  list<class-string<Page>>  $components
     * @return list<array{label: string, url: string, icon?: string, active?: true}>
     */
    public function generateNavigationItems(array $components): array
    {
        $parameters = $this->getSubNavigationParameters();
        $items = [];

        foreach ($components as $component) {
            $url = $component::getSubNavigationUrl($parameters);

            if ($url === null) {
                continue;
            }

            $item = ['label' => $component::getNavigationLabel(), 'url' => $url];

            if (($icon = $component::getNavigationIcon()) !== null) {
                $item['icon'] = $icon;
            }

            if ($component === static::class) {
                $item['active'] = true;
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * Where a sub navigation item for this page leads, or null when the reader may not open it or
     * it is kept out of navigation. A plain page leads to its own route.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function getSubNavigationUrl(array $parameters = []): ?string
    {
        if (! static::shouldRegisterNavigation() || ! static::canAccess()) {
            return null;
        }

        return OrielNavigation::urlFor(static::class);
    }

    /** Where this page draws its sub navigation, v5's `$subNavigationPosition`. */
    protected static ?SubNavigationPosition $subNavigationPosition = null;

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        $cluster = static::getCluster();

        return static::$subNavigationPosition ?? ($cluster === null ? SubNavigationPosition::Start : $cluster::getSubNavigationPosition());
    }

    /**
     * v5's `getSubNavigation()`: the items, or groups holding items, drawn beside this page's
     * content. None by default, so the page draws no sub navigation.
     *
     * @return list<NavigationItem|NavigationGroup>
     */
    public function getSubNavigation(): array
    {
        $cluster = $this->cluster();

        return $cluster !== null && $cluster::shouldRegisterSubNavigation() ? OrielNavigation::clusterNavigation($cluster) : [];
    }

    /**
     * The cluster this page draws and answers for; a resource's page takes its resource's.
     *
     * @return class-string<Cluster>|null
     */
    protected function cluster(): ?string
    {
        return static::getCluster();
    }

    /**
     * The sub navigation's wire items: sorted, those without a group first, then each group in the
     * order of its first item, the current page's own url marked active as `isActiveWhen()` did not
     * say otherwise.
     *
     * @internal
     *
     * @return list<array<string, mixed>>
     */
    public function subNavigationItems(): array
    {
        return self::arrangeSubNavigation($this->getSubNavigation());
    }

    /**
     * @internal
     *
     * @param  list<NavigationItem|NavigationGroup>  $members
     * @return list<array<string, mixed>>
     */
    public static function arrangeSubNavigation(array $members): array
    {
        $rows = [];

        foreach ($members as $member) {
            $group = $member instanceof NavigationGroup ? $member->getLabel() : null;

            foreach ($member instanceof NavigationGroup ? $member->itemList() : [$member] as $item) {
                if ($item->parentName() !== null) {
                    throw new InvalidArgumentException(sprintf('The sub navigation item "%s" names a parent item. A sub navigation does not nest items: drop parentItem() or move the item to the sidebar.', $item->toArray()['label'] ?? $item->parentName()));
                }

                $wire = $item->toArray();

                if ($wire === null) {
                    continue;
                }

                // A sub navigation draws one icon and opens in place, so those two keys are no use to it.
                unset($wire['activeIcon'], $wire['external']);

                $wire['active'] ??= str_starts_with($wire['url'], '/') && trim((string) parse_url($wire['url'], PHP_URL_PATH), '/') === trim(request()->path(), '/');

                if ($wire['active'] === false) {
                    unset($wire['active']);
                }

                $rows[] = ['group' => $group ?? $item->groupName(), 'sort' => $item->sortOrder(), 'item' => $wire];
            }
        }

        usort($rows, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        $ordered = ['' => []];

        foreach ($rows as $row) {
            $ordered[$row['group'] ?? ''][] = $row['item'] + ($row['group'] === null ? [] : ['group' => $row['group']]);
        }

        return array_merge(...array_values($ordered));
    }

    /**
     * What a sub navigation item's url is built from; a record page's record.
     *
     * @return array<string, mixed>
     */
    public function getSubNavigationParameters(): array
    {
        return [];
    }

    /** This page's own crumb, as v5's `$breadcrumb`: it renames the crumb, not the trail. */
    protected static ?string $breadcrumb = null;

    public function getBreadcrumb(): ?string
    {
        return static::$breadcrumb;
    }

    /**
     * The trail above this page, v5's shape: urls to labels, outermost first, the last entry the
     * page itself. An entry under an integer key is drawn without a link. A plain page's trail is
     * its own crumb alone, or empty without one, as v5's; the four resource pages derive theirs.
     *
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        $breadcrumb = $this->getBreadcrumb();

        return $breadcrumb === null ? [] : [$breadcrumb];
    }

    /**
     * @return list<array{label: string, url?: string}>
     */
    private function breadcrumbsProp(): array
    {
        $trail = [];

        foreach ($this->getBreadcrumbs() as $url => $label) {
            $trail[] = is_string($url) ? ['label' => $label, 'url' => $url] : ['label' => $label];
        }

        $cluster = $this->cluster();

        // v5's unshiftClusterBreadcrumbs(): the cluster's crumb first, once. A list rather than the
        // url keyed trail, since the cluster opens at its first member, whose own crumb shares the url.
        if ($cluster !== null && ($trail[0]['label'] ?? null) !== $cluster::getClusterBreadcrumb()) {
            $url = $cluster::getNavigationUrl();
            array_unshift($trail, ['label' => $cluster::getClusterBreadcrumb(), ...($url === null ? [] : ['url' => $url])]);
        }

        return $trail;
    }

    /**
     * Extra props merged into the Inertia response beside `envelope` and
     * `title`. Empty by default; override for a one-off prop. A breadcrumb
     * trail is `getBreadcrumbs()`.
     *
     * @return array<string, mixed>
     */
    protected function extraProps(): array
    {
        return [];
    }

    /**
     * The prelude every route a page registers runs before anything builds: the page's own
     * authorization (canAccess(), then authorizeAccess() with the request in hand) and a
     * dashboard's filters.
     */
    private function enterEndpoint(Request $request, bool $visiting = false): void
    {
        abort_unless(static::canAccess(), 403);

        $this->requestInstance = $request;
        $this->visiting = $visiting;

        $this->authorizeAccess();
        $this->mountFilters();
    }

    /**
     * Whether the posted region is none or one this page declares.
     *
     * @phpstan-assert-if-true string|null $region
     */
    private function declaresRegion(mixed $region): bool
    {
        return $region === null || (is_string($region) && (array_key_exists($region, $this->declaredRegions()) || array_key_exists($region, $this->hookRegions())));
    }

    /** A dashboard's `$filters` (`HasFilters`), set before anything builds on every route that builds the page's content. */
    private function mountFilters(): void
    {
        if (method_exists($this, 'mountHasFilters')) {
            $this->mountHasFilters();
        }
    }

    /**
     * An author hook's result, built once for the request in hand and again for the next one: a
     * route keeps its page instance, so nothing outlives the request it was built for. Without a
     * request (a test building the envelope directly) it builds every time.
     *
     * @internal
     *
     * @template T
     *
     * @param  callable(): T  $build
     * @return T
     */
    protected function oncePerRequest(string $key, callable $build): mixed
    {
        if ($this->requestInstance === null) {
            return $build();
        }

        $this->builtThisRequest ??= new WeakMap;
        $built = $this->builtThisRequest[$this->requestInstance] ?? [];

        if (! array_key_exists($key, $built)) {
            $built[$key] = $build();
            $this->builtThisRequest[$this->requestInstance] = $built;
        }

        /** @var T */
        return $built[$key];
    }

    /**
     * The nodes the render hooks registered on this page's point put there, in registration order
     * and resolved once per request. Empty, and free, when none is registered.
     *
     * @param  array<string, mixed>  $named
     * @return list<Component>
     */
    protected function hooked(PanelsRenderHook $hook, array $named = []): array
    {
        return $this->oncePerRequest('hook:'.$hook->value, function () use ($hook, $named): array {
            $record = method_exists($this, 'getRecord') ? ['record' => $this->getRecord()] : [];

            return OrielView::nodes($hook, $this, [...$record, ...$named]);
        });
    }

    /**
     * The resource a render hook scoped to a resource class matches this page against: none for a
     * page that is no resource's.
     *
     * @internal
     *
     * @return class-string|null
     */
    public function renderHookResource(): ?string
    {
        return null;
    }

    /** The page's first and last hook points: the card of a simple page, else the page container. */
    protected function startHook(): PanelsRenderHook
    {
        return PanelsRenderHook::PageStart;
    }

    protected function endHook(): PanelsRenderHook
    {
        return PanelsRenderHook::PageEnd;
    }

    /**
     * content() between the page's start and end hooks, with the table hooks of every table it
     * draws applied. Every walk that reads the page's content reads this, so a hooked action is
     * routed and called as the author's own is.
     *
     * @return list<Component>
     */
    private function composedContent(): array
    {
        return $this->withTableHooks([...$this->hooked($this->startHook()), ...array_values($this->content()), ...$this->hooked($this->endHook())]);
    }

    /**
     * Fills each table's regions from the table hooks, once per table: a table a memo hands back
     * for a second walk is not filled twice.
     *
     * @param  list<Component>  $components
     * @return list<Component>
     */
    private function withTableHooks(array $components): array
    {
        if (! OrielView::hasTableHooks()) {
            return $components;
        }

        foreach (self::scopeTables($components) as $table) {
            if (! $table->claimRenderHooks()) {
                continue;
            }

            foreach (TablesRenderHook::cases() as $hook) {
                $table->hookRegion($hook->slot(), OrielView::nodes($hook, $this, ['table' => $table]));
            }

            if ($table->getTabs() !== [] && $this->renderHookResource() !== null) {
                $this->hookTabs($table);
            }

            // A manager's table draws its two points inside the table's own regions: the table is
            // the manager's whole drawing, and a sibling of it would sit outside the manager's box.
            if (($manager = $table->getRelationManager()) !== null) {
                $managerBag = ['table' => $table, 'relationManager' => $manager];
                $table->hookRegion(TableRegion::AboveContent->value, OrielView::nodes(PanelsRenderHook::ResourceRelationManagerBefore, $this, $managerBag));
                $table->hookRegion(TableRegion::BelowContent->value, OrielView::nodes(PanelsRenderHook::ResourceRelationManagerAfter, $this, $managerBag));
            }
        }

        return $components;
    }

    /**
     * The tab strip's two ends: the resource's hooks first, then the list page's own, as one list
     * (v5 names both pairs; which draws first is not in a source I could read, so this is a choice).
     */
    private function hookTabs(Table $table): void
    {
        $points = [
            'tabs-start' => [PanelsRenderHook::ResourceTabsStart, ...($this instanceof ListRecords ? [PanelsRenderHook::ResourcePagesListRecordsTabsStart] : [])],
            'tabs-end' => [PanelsRenderHook::ResourceTabsEnd, ...($this instanceof ListRecords ? [PanelsRenderHook::ResourcePagesListRecordsTabsEnd] : [])],
        ];

        foreach ($points as $slot => $hooks) {
            $nodes = array_merge([], ...array_map(fn (PanelsRenderHook $hook): array => OrielView::nodes($hook, $this, ['table' => $table]), $hooks));

            foreach ($nodes as $node) {
                if ($node instanceof Table || $node instanceof Region || $node instanceof Form) {
                    throw new InvalidArgumentException(sprintf('A %s cannot go in the tab strip\'s %s slot: it is a strip of links, and a table, a region or a form is a page body.', $node::class, $slot));
                }
            }

            $table->hookRegion($slot, $nodes);
        }
    }

    /**
     * Whether this request is the page's own GET, a visit or a partial reload of it: the request
     * v5's mount() answers. A re-evaluation, a modal's scope and the endpoints rebuild the content
     * too, and are false.
     */
    protected function isPageVisit(): bool
    {
        return $this->visiting;
    }

    /** For a page's own route method, so what it asks of the page can read the request. */
    protected function bindRequest(Request $request): void
    {
        $this->requestInstance = $request;
    }

    /**
     * The request `__invoke` stashed. Page code reads it here rather than through a parameter, so
     * `content()` takes no request, as Filament's does not.
     */
    protected function request(): Request
    {
        return $this->requestInstance ?? throw new RuntimeException(sprintf(
            '%s::request() was called before the page was invoked as a controller.',
            static::class,
        ));
    }
}
