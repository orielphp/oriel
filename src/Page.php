<?php

declare(strict_types=1);

namespace Oriel\Oriel;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;
use LogicException;
use Oriel\Oriel\Routing\PageRoutes;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Concerns\WalksSerializedNodes;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Enums\DeferTrigger;
use Oriel\Oriel\Schema\Envelope;
use Oriel\Oriel\Schema\Support\DeferredRegion;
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
    use ResolvesChrome;
    use WalksSerializedNodes;

    /**
     * Filament v5 parity (`BasePage`): left unset, `getTitle()` falls back to
     * a headline of the class basename.
     */
    protected static ?string $title = null;

    private ?Request $requestInstance = null;

    /** The Inertia component this page renders, which is what a partial reload names. */
    private ?string $pageComponent = null;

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
     * The reserved prop a modal's re-evaluation is answered under (ADR-0102):
     * the one action the payload names, re-serialized against the modal's posted
     * state. An OPTIONAL prop, so it is absent from every ordinary response and
     * resolved only when a partial reload names it, and a sibling of the envelope,
     * so the envelope and every page form in it stay unbuilt while a modal
     * re-evaluates. Reserved like REGIONS_PROP: `extraProps()` may not use it.
     */
    public const string ACTION_SCOPE_PROP = 'actionScope';

    /**
     * The payload member naming the action a re-evaluation answers (ADR-0102),
     * beside ADR-0048's `state` and `updated`. Absent on a page form's own
     * re-evaluation, which is how the page tells the two apart.
     */
    public const string REACTIVE_ACTION_KEY = 'action';

    /**
     * The payload member naming the region a modal's action sits in (ADR-0102),
     * absent for an action in the page's own content. The request names its
     * scope, so only that scope is built and a key need only be unique within
     * one, as a deferred node's is.
     */
    public const string REACTIVE_REGION_KEY = 'region';

    /**
     * The payload member naming the page form a re-evaluation answers (the
     * ADR-0048 amendment of 2026-09-24): its key, or its action when it has
     * none. The posted state belongs to that form alone, so a payload naming no
     * form hands it to none, and two reactive forms one name would address are
     * refused.
     */
    public const string REACTIVE_FORM_KEY = 'form';

    /**
     * The reserved prop a page form's re-evaluation is answered under: the one
     * form the payload names, re-serialized against its posted state, beside an
     * envelope that stays unbuilt. The page form's counterpart of
     * ACTION_SCOPE_PROP, and reserved the same way.
     */
    public const string FORM_SCOPE_PROP = 'formScope';

    /**
     * The header the renderer names its loaded deferred nodes in (ADR-0099 D6):
     * the keys of every node it has loaded or is asking for, each URI-encoded,
     * joined by commas. Read on partial reloads only, and only here.
     */
    public const string LOADED_HEADER = 'X-Oriel-Loaded';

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

        $this->pageComponent = $component;

        $extra = $this->extraProps();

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

        if (array_key_exists(self::FORM_SCOPE_PROP, $extra)) {
            throw new RuntimeException(sprintf(
                '%s::extraProps() declares the reserved "%s" prop, which carries a page form\'s re-evaluation. Rename the extra prop.',
                static::class,
                self::FORM_SCOPE_PROP,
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
            // ADR-0102. Optional, so an ordinary response never carries the key
            // and never runs the closure; only a modal's partial reload names it.
            self::ACTION_SCOPE_PROP => Inertia::optional(fn (): ?array => $this->actionScope()),
            // The page form's counterpart, optional for the same reason.
            self::FORM_SCOPE_PROP => Inertia::optional(fn (): ?array => $this->formScope()),
            ...$extra,
        ]);
    }

    /**
     * The ADR-0021 envelope: `content()` wrapped in an implicit root
     * `Stack::make()->gap(6)`, the framework default that removes the outer
     * `Stack::make()->schema([...])` ceremony every page previously
     * repeated. Public so a parity test can assert the built tree without an
     * HTTP round trip. ADR-0021 also expected select-all-matching to rebuild a
     * page's table through here, but ADR-0022 gave the page and its bulk route
     * a shared table factory instead, so no caller outside __invoke() is
     * application code (ADR-0099, filed from a search).
     *
     * The declared region names travel with it so serialization can check the
     * placeholders against them in both directions (ADR-0039 R2).
     */
    public function envelope(): Envelope
    {
        $content = $this->content();

        $this->prepareReactiveForms($content);
        $this->prepareDeferredNodes($content, inDeferredRegion: false);

        return Envelope::make(
            Stack::make()->gap(6)->schema($content),
            array_keys($this->regions()),
            $this->deferredRegionTriggers(),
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
        $scope = null;
        $formScope = null;

        if (is_array($payload)) {
            $rawState = $payload['state'] ?? [];
            $updated = $payload['updated'] ?? null;
            $action = $payload[self::REACTIVE_ACTION_KEY] ?? null;
            $form = $payload[self::REACTIVE_FORM_KEY] ?? null;

            $state = FormState::make(
                is_array($rawState) ? $rawState : [],
                is_string($updated) ? $updated : null,
            );

            // A modal's re-evaluation names its action (ADR-0102), and its state
            // belongs to that modal alone: handed to a page form it would answer
            // that form's `$get` with fields the form does not have.
            $scope = is_string($action) && $action !== '' ? $action : null;

            // The same holds between page forms (the ADR-0048 amendment of
            // 2026-09-24). Handing one form's state to every form on the page
            // rebuilt a second form against the first one's entries, so it lost
            // the fields its own reader had revealed. A payload naming no form
            // is nobody's, so it reaches none.
            $formScope = $scope === null && is_string($form) && $form !== '' ? $form : null;
        }

        $verified = false;
        $forms = [];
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

        // A form no action names apart, because it has none or shares one with
        // another reactive form here, is given a key, which rides its node, so
        // the renderer names it by that (review finding 4: refusing it broke a
        // save-only form, which has no action, on its first render). Numbered in
        // document order within the scope, which a re-evaluation of the same page
        // rebuilds in the same order.
        $actions = array_count_values(array_filter(array_map(
            static fn (Form $form): ?string => $form->hasReactiveKey() ? null : $form->reactiveScopeKey(),
            $reactiveForms,
        )));

        foreach ($reactiveForms as $position => $form) {
            $name = $form->reactiveScopeKey();

            if (! $form->hasReactiveKey() && ($name === null || ($actions[$name] ?? 0) > 1)) {
                $form->key('oriel-form-'.($position + 1));
            }
        }

        foreach ($reactiveForms as $descendant) {
            // Verified ONCE, and only when a form actually needs the
            // endpoint, so a page with no reactive field pays nothing.
            if (! $verified) {
                self::assertReactiveEndpointIsRouted($url);
                $verified = true;
            }

            $key = (string) $descendant->reactiveScopeKey();

            if (isset($forms[$key])) {
                throw new LogicException(sprintf(
                    'Two reactive forms answer to "%s" in one scope (the page\'s content or one region). A re-evaluation names the form it answers by its key, so give each its own key().',
                    $key,
                ));
            }

            $forms[$key] = true;

            $descendant->reactive($url);

            if ($state !== null && $formScope === $key) {
                $descendant->state($state);
            }
        }

        $actions = [];

        foreach ($this->reactiveModalActions($content) as [$action]) {
            $key = $action->requireReactiveScopeKey();

            if (isset($actions[$key])) {
                throw new LogicException(sprintf(
                    'Two actions whose modals re-evaluate share the key "%s" in one scope (the page\'s content or one region). A re-evaluation names the action it answers by that key, so each needs its own.',
                    $key,
                ));
            }

            $actions[$key] = $action;
        }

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
     * Every action in this scope whose modal re-evaluates, each beside the
     * components it sits inside, in document order. Visibility is not asked
     * here, for the reason prepareDeferredNodes() records; the ancestors travel
     * so that a re-evaluation can ask it of the one action it answers.
     *
     * @param  array<Component>  $components
     * @param  list<Component>  $ancestors
     * @return list<array{0: Action, 1: list<Component>}>
     */
    private function reactiveModalActions(array $components, array $ancestors = []): array
    {
        $found = [];

        foreach ($components as $component) {
            if ($component instanceof Action && $component->needsReactiveEvaluation()) {
                $found[] = [$component, $ancestors];
            }

            foreach ($this->reactiveModalActions($component->actionSearchChildren(), [...$ancestors, $component]) as $path) {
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
     * The answer to a modal's re-evaluation (ADR-0102): the one action the
     * payload names, in the scope it names (the page's content, or one declared
     * region), re-serialized against the modal's posted state.
     *
     * ONLY THAT SCOPE IS BUILT. The first shape searched every scope so it could
     * refuse a key two of them shared, which ran every region factory, deferred
     * ones included, on every keystroke in any modal, and let such a page render
     * and then fail as the reader typed (both found by the refuter). The renderer
     * knows which region the action was opened from and says so, which makes the
     * address the scope plus the key and leaves nothing to arbitrate.
     *
     * Only an action the reader can SEE answers, the action and every component
     * it sits inside asked in turn, exactly as a render would ask them. Naming a
     * hidden action's key is otherwise a way to read a schema the page would never
     * have drawn. A key no visible action carries, or a region the page does not
     * declare, answers null, and the renderer keeps the modal as it was.
     *
     * @return array<string, mixed>|null
     */
    private function actionScope(): ?array
    {
        $payload = $this->requestInstance?->input(self::REACTIVE_KEY);
        $key = is_array($payload) ? ($payload[self::REACTIVE_ACTION_KEY] ?? null) : null;
        $region = is_array($payload) ? ($payload[self::REACTIVE_REGION_KEY] ?? null) : null;

        if (! is_string($key) || $key === '') {
            return null;
        }

        if ($region !== null && (! is_string($region) || ! array_key_exists($region, $this->regions()))) {
            return null;
        }

        $components = $region === null ? $this->content() : $this->regionComponents($region);

        $this->prepareReactiveForms($components);

        foreach ($this->reactiveModalActions($components) as [$action, $ancestors]) {
            if ($action->reactiveScopeKey() !== $key) {
                continue;
            }

            foreach ([...$ancestors, $action] as $component) {
                if (! $component->isVisible()) {
                    return null;
                }
            }

            return $action->toNode();
        }

        return null;
    }

    /**
     * The answer to a page form's re-evaluation (the ADR-0048 amendment of
     * 2026-09-24): the one form the payload names, in the scope it names, built
     * against its posted state. The envelope is not built, so no other form on
     * the page is rebuilt from its defaults, and no table beside the form runs
     * its query on the reader's keystroke. ADR-0102's actionScope() is the shape.
     *
     * The deferred pass runs, unlike an action's: a section withheld inside the
     * form is filled here when the loaded set names it, which is how the form's
     * own follow-up (ADR-0103 D2) fetches it. Only a form the reader can SEE
     * answers, the form and every component around it asked in turn; a name no
     * visible form carries, or a region the page does not declare, answers null
     * and the renderer keeps the form as it was.
     *
     * @return array<string, mixed>|null
     */
    private function formScope(): ?array
    {
        $payload = $this->requestInstance?->input(self::REACTIVE_KEY);
        $key = is_array($payload) ? ($payload[self::REACTIVE_FORM_KEY] ?? null) : null;
        $region = is_array($payload) ? ($payload[self::REACTIVE_REGION_KEY] ?? null) : null;
        // A payload naming an action is a modal's, whatever else it names.
        $action = is_array($payload) ? ($payload[self::REACTIVE_ACTION_KEY] ?? null) : null;

        if (! is_string($key) || $key === '' || $action !== null) {
            return null;
        }

        if ($region !== null && (! is_string($region) || ! array_key_exists($region, $this->regions()))) {
            return null;
        }

        $components = $region === null ? $this->content() : $this->regionComponents($region);

        $this->prepareReactiveForms($components);
        $this->prepareDeferredNodes($components, inDeferredRegion: $region !== null && $this->regionDeclaration($region) instanceof DeferredRegion);

        $loaded = $this->requestInstance === null ? [] : $this->loadedKeys($this->requestInstance);

        foreach ($this->reactiveForms($components) as [$form, $ancestors]) {
            if ($form->reactiveScopeKey() !== $key) {
                continue;
            }

            foreach ([...$ancestors, $form] as $component) {
                if (! $component->isVisible()) {
                    return null;
                }

                // A form inside a container this request leaves withheld is not
                // on the reader's page either (review finding 6): it is drawn by
                // the follow-up that names the container, and answered then.
                if ($component instanceof DefersLoading && $component !== $form && $component->isLoadingDeferred() && ! in_array($component->deferredLoadingKey(), $loaded, true)) {
                    return null;
                }
            }

            return $form->toNode();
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
     * Decides, for every deferred node in this scope, whether this request
     * withholds it (ADR-0099). A full response withholds every one, which is
     * ADR-0070's own rule for a deferred region (D3). A partial reload fills a
     * node only when the renderer named its key in the loaded set, so a section
     * scrolling into view, or a sort, fills what was asked for and nothing else
     * (D6).
     *
     * The keys are checked on every call, request or not, so a parity test
     * building the envelope directly still meets v5's `LogicException` rule.
     * Only the withholding needs a request: with none, which is `envelope()`
     * called directly, everything serializes as it did before this record.
     *
     * Visibility is NOT evaluated here, which is a measured limit rather than
     * an oversight: a field's visibility closure may read form state, and that
     * state exists only once its form serializes, so asking this early threw.
     * Two deferred nodes sharing a key are therefore refused even when a
     * condition would hide one of them. A layout inside a page form is
     * registered like any other (ADR-0103).
     *
     * @param  array<Component>  $components
     */
    private function prepareDeferredNodes(array $components, bool $inDeferredRegion): void
    {
        $deferred = [];
        $insideAction = [];

        foreach ($components as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                // Document order puts a form or an action before everything
                // inside it. Their own refusals run here too, rather than only
                // when they serialize, because one inside a WITHHELD container
                // first serializes on the follow-up, as a 500; and a container
                // an action refuses is never registered, so its refusal, not a
                // key check, is what an author reads (ADR-0103).
                if ($descendant instanceof Form) {
                    $descendant->refuseDeferredItemAndStepContainers();
                }

                if ($descendant instanceof Action) {
                    $descendant->refuseDeferredContainersInSchema();

                    foreach (array_slice($descendant->subtreeComponents(), 1) as $member) {
                        $insideAction[spl_object_id($member)] = true;
                    }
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

                if (isset($deferred[$key])) {
                    throw new LogicException(sprintf(
                        'Two deferred nodes in one scope share the key "%s". The renderer asks for a deferred node by its key, so each needs its own. The check covers one scope, the page\'s content or one region, because a region\'s content is built on its own request.',
                        $key,
                    ));
                }

                $deferred[$key] = $descendant;
            }
        }

        $request = $this->requestInstance;

        if ($request === null || $deferred === []) {
            return;
        }

        $loaded = $this->loadedKeys($request);

        foreach ($deferred as $key => $node) {
            if (! in_array($key, $loaded, true)) {
                $node->withhold();
            }
        }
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
     * A value is either a plain factory, which resolves with the page's first
     * paint exactly as it did before ADR-0070, or a `DeferredRegion` wrapping
     * one, which does not. The deferral is declared HERE rather than on the
     * placeholder for the reason `DeferredRegion` records: `regionProps()` runs
     * on every request before Inertia filters anything, so reading the answer
     * off `content()` would rebuild the page on every region partial.
     *
     * @return array<string, (callable(): array<Component>)|DeferredRegion>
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

        foreach ($regions as $name => $declaration) {
            Region::assertValidName($name);

            $resolve = fn (): array => $this->regionNodes($name);

            $props[$name] = match (true) {
                // Not deferred, and byte-identical to what this emitted before
                // ADR-0070: an ordinary closure leaf that Inertia's partial
                // filter skips per key.
                ! $declaration instanceof DeferredRegion => $resolve,

                // Load triggered. `Inertia::defer()` keeps the key out of the
                // first response and never invokes the closure for it
                // (`PropsResolver::resolveProps()` continues before
                // `resolveValue()`), which IS the feature: none of this
                // region's queries run on the page's first paint. The client
                // then replays the group's paths through an ordinary partial.
                //
                // `rescue: true` per D2/D4a: a region that throws is reported
                // and dropped, and its path is named in the page payload's
                // `rescuedProps`, which `<Deferred>`'s rescue slot reads. Left
                // false, one expensive region failing would cover a page that
                // had already painted with Inertia's error dialog.
                $declaration->trigger() === DeferTrigger::Load => Inertia::defer(
                    $resolve,
                    $declaration->groupFor($name),
                    rescue: true,
                ),

                // Visible triggered. `Inertia::optional()` is the only prop type
                // that stays out of the first response WITHOUT advertising
                // itself, which is what this mode needs: Inertia's own client
                // must not fetch it, because the renderer's observer decides
                // when. It is not `Rescuable` (verified: `OptionalProp
                // implements IgnoreFirstLoad, Onceable`), so this mode's failure
                // posture differs from the one above and the docs say so
                // (D4a, elected against recommendation).
                default => Inertia::optional($resolve),
            };
        }

        return [self::REGIONS_PROP => $props];
    }

    /**
     * The trigger each declared region defers under, keyed by name, for the
     * placeholders to be stamped with (ADR-0070 D3).
     *
     * Empty for every page written before this record, which is what keeps the
     * marker off every existing fixture.
     *
     * @return array<string, DeferTrigger>
     */
    private function deferredRegionTriggers(): array
    {
        $triggers = [];

        foreach ($this->regions() as $name => $declaration) {
            if ($declaration instanceof DeferredRegion) {
                $triggers[$name] = $declaration->trigger();
            }
        }

        return $triggers;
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
        $declaration = $this->regionDeclaration($name);
        $checked = $this->regionComponents($name);

        // A region's forms are wired for reactivity exactly as content()'s are.
        //
        // FOUND BY EXECUTION (ADR-0070 D5), and PRE-EXISTING rather than
        // introduced by deferral: this call was only ever made from envelope(),
        // over content(), so a reactive form placed inside ANY region — eager or
        // deferred — reached its first `$get()` unwired and threw "This closure
        // reads or writes form state, which needs a reactive form". Confirmed
        // against an eager region before it was attributed here. It survived
        // since ADR-0048 because no demo had ever put a reactive form in a
        // region, which is the coverage-asymmetry pattern rather than a subtle
        // bug.
        //
        // Placed after the element check so it is handed real components, and
        // before serialization because wiring is what serialization reads.
        $this->prepareReactiveForms($checked);
        $this->prepareDeferredNodes($checked, inDeferredRegion: $declaration instanceof DeferredRegion);

        $nodes = [];

        foreach ($checked as $component) {
            if ($component->isVisible()) {
                $nodes[] = $component->toNode();
            }
        }

        $this->guardRegionIdentity($name, $nodes);

        return $nodes;
    }

    /**
     * @return (callable(): array<Component>)|DeferredRegion
     */
    private function regionDeclaration(string $name): callable|DeferredRegion
    {
        return $this->regions()[$name] ?? throw new RuntimeException(sprintf(
            '%s has no region named "%s".',
            static::class,
            $name,
        ));
    }

    /**
     * One region's components, built and checked but not wired or serialized:
     * what regionNodes() serializes, and what a modal's re-evaluation searches
     * (ADR-0102) without serializing any of it.
     *
     * @return list<Component>
     */
    private function regionComponents(string $name): array
    {
        $declaration = $this->regionDeclaration($name);

        // One resolution path whichever way the region was declared: a deferred
        // region is the same content behind the same visibility rules, arriving
        // on a second request rather than the first (ADR-0070 D2).
        $factory = $declaration instanceof DeferredRegion ? $declaration->factory() : $declaration;

        // Deliberately widened from the declared array<Component>: the value
        // comes from author code, so the element check below is a real runtime
        // guard rather than a tautology, and it earns a legible error instead of
        // a "call to isVisible() on string" further down.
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

        return $checked;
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
