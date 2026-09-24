<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use RuntimeException;

/**
 * ADR-0029: List, Create, and Edit from one class, renderer-invariant. A
 * Resource is pure PHP composition over the existing Form and Table builders:
 * it emits only nodes that already exist, so the wire delta is zero. The
 * static API mirrors Filament v5's Resource anatomy ($model, form(), table(),
 * getPages(), getUrl(), the label/slug derivations, the mutation hooks)
 * reshaped for the SDUI substrate: routing is plain Laravel registered by
 * routes() from the app's own routes file, and validation is owned by
 * app-supplied FormRequest classes per ADR-0005, a concept Filament does not
 * have, so $storeRequest/$updateRequest are our-extension naming.
 */
abstract class Resource
{
    use Concerns\HasGlobalSearch;

    /** @var class-string<Model>|null */
    protected static ?string $model = null;

    protected static ?string $slug = null;

    protected static ?string $modelLabel = null;

    protected static ?string $pluralModelLabel = null;

    /** @var class-string<FormRequest>|null */
    protected static ?string $storeRequest = null;

    /** @var class-string<FormRequest>|null */
    protected static ?string $updateRequest = null;

    /** The page names getUrl() resolves; store/update/destroy are mutation routes, not pages. */
    private const array PAGE_NAMES = ['index', 'create', 'view', 'edit'];

    /**
     * The one authored form, serving Create and Edit: the page hands in a
     * Form whose action, method, and submit-label default are already
     * applied, mirroring Filament v5's form(Schema $schema): Schema shape.
     */
    abstract public static function form(Form $form): Form;

    /**
     * The list table, receiving Table::make(static::getSlug()), mirroring
     * Filament v5's table(Table $table): Table shape.
     */
    abstract public static function table(Table $table): Table;

    /**
     * The resource's infolist, shown by the view page (ADR-0036 E4).
     *
     * OPTIONAL with a no-op default, matching Filament v5, whose
     * Resource::infolist() is likewise concrete and returns the schema
     * untouched. That is what keeps an index-only resource legal per the
     * ADR-0029 amendment: a resource declaring neither an infolist nor a view
     * page is unchanged in every respect, and one that registers a view page
     * without overriding this renders an empty container rather than throwing.
     */
    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist;
    }

    /**
     * @return class-string<Model>
     */
    public static function getModel(): string
    {
        return static::$model ?? throw new RuntimeException(sprintf(
            '%s must define a static $model property.',
            static::class,
        ));
    }

    /**
     * Whether the resource declares the named page (the v5 name). The list
     * page gates its create-action default on this, since an index-only
     * resource has no create page to link.
     */
    public static function hasPage(string $page): bool
    {
        return array_key_exists($page, static::getPages());
    }

    /**
     * The configured list table (ADR-0029 amendment, M3): table() applied to
     * a fresh Table::make(slug). THE blessed accessor for the ADR-0022
     * shared-table pattern: a bulk route resolves "select all matching"
     * through YourResource::getTable()->filteredQuery($request), the same
     * definition the list page renders, so the two cannot drift. ListRecords
     * itself builds through this accessor.
     */
    public static function getTable(): Table
    {
        return static::table(Table::make(static::getSlug()))
            ->prepareAsyncOptionUrls(static::asyncOptionsUrlResolver());
    }

    /**
     * Prepares an authored form for serialization (ADR-0031 D6, D2): hands
     * every relationship select the resource's model, and injects the options
     * route URL into every async-search select without an explicit
     * optionsUrl. The Resource pages call this after form() returns.
     */
    public static function prepareForm(Form $form): Form
    {
        return $form
            ->model(static::getModel())
            ->prepareAsyncOptionUrls(static::asyncOptionsUrlResolver());
    }

    /**
     * Executes the server-side search for the options route (ADR-0031 D2):
     * the form's fields first, then the table's action schemas. Null when no
     * async-search select carries the name, so the route 404s.
     *
     * @return list<array{value: mixed, label: mixed}>|null
     */
    public static function searchOptions(string $field, string $search): ?array
    {
        $form = static::form(Form::make());
        $form->model(static::getModel());

        $table = static::getTable();

        $select = $form->findAsyncSelect($field) ?? $table->findAsyncSelect($field);

        if ($select !== null) {
            return $select->searchResults($search);
        }

        // The table's own filters, since ADR-0061 V5: a lazy relationship filter
        // answers from the same declaration its preload would have used. Consulted
        // AFTER the selects, so an existing field keeps a name it already owns.
        $model = static::getModel();

        return $table->findAsyncFilter($field)?->searchResults(new $model, $search);
    }

    /**
     * @return Closure(string): string
     */
    protected static function asyncOptionsUrlResolver(): Closure
    {
        $slug = static::getSlug();

        return static fn (string $field): string => route("{$slug}.options", ['field' => $field], absolute: false);
    }

    /**
     * The kebab-cased plural of the class basename minus the "Resource"
     * suffix, the Filament v5 derivation: ProjectResource resolves to
     * "projects". The slug names both the route names and the default path
     * prefix.
     */
    public static function getSlug(): string
    {
        return static::$slug ?? Str::of(class_basename(static::class))
            ->beforeLast('Resource')
            ->pluralStudly()
            ->kebab()
            ->toString();
    }

    /**
     * The lowercased headline of the model basename, the Filament v5
     * derivation: Project resolves to "project".
     */
    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? Str::of(class_basename(static::getModel()))
            ->headline()
            ->lower()
            ->toString();
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? Str::plural(static::getModelLabel());
    }

    /**
     * @return class-string<FormRequest>
     */
    public static function getStoreRequest(): string
    {
        return static::$storeRequest ?? throw new RuntimeException(sprintf(
            '%s must define a static $storeRequest FormRequest class for its store route (ADR-0005: validation is owned by the application).',
            static::class,
        ));
    }

    /**
     * @return class-string<FormRequest>
     */
    public static function getUpdateRequest(): string
    {
        return static::$updateRequest ?? throw new RuntimeException(sprintf(
            '%s must define a static $updateRequest FormRequest class for its update route (ADR-0005: validation is owned by the application).',
            static::class,
        ));
    }

    /**
     * The generic shipped pages. An app overrides this to point a page name
     * at its own subclass (the hook and getRedirectUrl() override path), or
     * to OMIT a page entirely (ADR-0029 amendment, the v5 "simple resource"
     * shape): a resource that edits in modals keeps only 'index', and
     * routes() then registers neither the omitted pages nor their mutation
     * routes. 'index' is required.
     *
     * @return array{index?: class-string<ListRecords>, create?: class-string<CreateRecord>, view?: class-string<ViewRecord>, edit?: class-string<EditRecord>}
     */
    public static function getPages(): array
    {
        return [
            'index' => ListRecords::class,
            'create' => CreateRecord::class,
            'view' => ViewRecord::class,
            'edit' => EditRecord::class,
        ];
    }

    /**
     * Registers the resource's named routes through the plain Route facade.
     * Call this from a routes file, inside whatever middleware group the app
     * wants owning these screens: registration must run when route:cache
     * does, which routes files satisfy and a provider boot does not. Route
     * names are "{slug}.{index,create,store,edit,update,destroy}"; the path
     * prefix defaults to the slug. Every route carries the resource class as
     * a "resource" route default, which is what lets the generic shipped
     * page classes serve any resource, and it serializes into the route
     * cache with the route. The parameter names "record" and "resource" are
     * reserved on resource routes.
     */
    public static function routes(?string $prefix = null): void
    {
        $slug = static::getSlug();
        $pages = static::getPages();
        $resource = static::class;

        $index = $pages['index'] ?? throw new RuntimeException(sprintf(
            '%s::getPages() must keep an "index" page; a resource without a list page has nothing to register.',
            static::class,
        ));

        // Fail fast at registration, not at first submit, but only for the
        // mutation routes actually being bound (ADR-0029 amendment): store
        // rides the create page, update rides the edit page. An index-only
        // resource, whose mutations are the app's own routes, needs neither.
        if (isset($pages['create'])) {
            static::getStoreRequest();
        }

        if (isset($pages['edit'])) {
            static::getUpdateRequest();
        }

        Route::prefix($prefix ?? $slug)->group(static function () use ($slug, $index, $pages, $resource): void {
            Route::get('/', $index)->name("{$slug}.index")->defaults('resource', $resource);
            Route::post('/'.Page::REACTIVE_SEGMENT, $index)->defaults('resource', $resource);

            // The generic options route (ADR-0031 D2): a read-only GET that
            // reconstructs the resource's schemas per request and serves an
            // async select's search results as the ADR-0006 pairs encoding.
            // Registered before {record}/edit so the literal segment wins.
            Route::get('/options/{field}', SelectOptionsController::class)->name("{$slug}.options")->defaults('resource', $resource);

            // The ADR-0048 re-evaluation POST is registered BESIDE each page GET
            // that can carry a form, for the reason Page::route() states: a page
            // and the endpoint that rebuilds its content must not be protectable
            // apart, and here the surrounding group is what applies middleware to
            // both. Filed 2026-08-07 by the depth audit as a live defect, since
            // these GETs were registered bare while prepareReactiveForms()
            // advertised the endpoint anyway, so a reactive field on a resource
            // form 404'd on its first interaction.
            //
            // EVERY page gets a twin since ADR-0102, where this said only create
            // and edit did because only they build a Form. An action's modal
            // re-evaluates through the same endpoint, and the list's row actions
            // and the view page's header actions are exactly where modals live,
            // so a reactive one there was wired to an endpoint nothing answered
            // and the page refused to render (found by that record's refuter).
            // The index twin is above, the view twin beside its GET below.
            if (isset($pages['create'])) {
                Route::get('/create', $pages['create'])->name("{$slug}.create")->defaults('resource', $resource);
                Route::post('/create/'.Page::REACTIVE_SEGMENT, $pages['create'])->defaults('resource', $resource);
                Route::post('/', [$pages['create'], 'store'])->name("{$slug}.store")->defaults('resource', $resource);
            }

            if (isset($pages['edit'])) {
                Route::get('/{record}/edit', $pages['edit'])->name("{$slug}.edit")->defaults('resource', $resource);
                Route::post('/{record}/edit/'.Page::REACTIVE_SEGMENT, $pages['edit'])->defaults('resource', $resource);
                Route::put('/{record}', [$pages['edit'], 'update'])->name("{$slug}.update")->defaults('resource', $resource);
                Route::delete('/{record}', [$pages['edit'], 'destroy'])->name("{$slug}.destroy")->defaults('resource', $resource);

                // The soft-delete family's two endpoints (ADR-0080). They ride
                // the edit page beside destroy() because they are the same kind
                // of thing: a mutation on one already-resolved record with no
                // page of its own.
                //
                // Registered UNCONDITIONALLY, not gated on the model soft
                // deleting. A route that exists and 404s on an unopenable
                // record is the same observable behaviour as one that was never
                // registered, and gating would mean reading the model's traits
                // at route-registration time to decide the URL map, which makes
                // a boot-time question out of a runtime one. The handlers
                // refuse loudly instead.
                //
                // Their PATHS are literal segments under {record}, so neither
                // can be swallowed by the bare-{record} view route below, which
                // is why they sit here rather than after it.
                Route::put('/{record}/restore', [$pages['edit'], 'restore'])->name("{$slug}.restore")->defaults('resource', $resource);
                Route::delete('/{record}/force', [$pages['edit'], 'forceDestroy'])->name("{$slug}.forceDelete")->defaults('resource', $resource);
            }

            // Registered LAST, deliberately (ADR-0036 E4). Its path is a bare
            // {record}, so it would otherwise swallow the literal segments
            // above: /create would resolve as a record keyed "create", and
            // /options/{field} would never be reached.
            if (isset($pages['view'])) {
                Route::get('/{record}', $pages['view'])->name("{$slug}.view")->defaults('resource', $resource);
                Route::post('/{record}/'.Page::REACTIVE_SEGMENT, $pages['view'])->defaults('resource', $resource);
            }
        });
    }

    /**
     * A page URL by name, relative like every URL the wire carries. The v5
     * name; Filament's null-means-index default is spelled as the literal
     * 'index' since there is no panel indirection here.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function getUrl(string $page = 'index', array $parameters = []): string
    {
        // Validate against the pages this resource actually declares, so a
        // suppressed page (an index-only resource) fails here with the known
        // list rather than as a RouteNotFoundException at route().
        $pages = array_values(array_intersect(self::PAGE_NAMES, array_keys(static::getPages())));

        if (! in_array($page, $pages, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown resource page "%s"; known pages are "%s".',
                $page,
                implode('", "', $pages),
            ));
        }

        return route(static::getSlug().'.'.$page, $parameters, absolute: false);
    }

    /**
     * The query a {record} route parameter is resolved against (ADR-0080 D2),
     * separate from the table's own query and overridable on its own.
     *
     * This is v5's `getRecordRouteBindingEloquentQuery()`, ported with its name
     * shortened to Oriel's house style. The separation is v5's own and it is
     * the point: a table narrows what a reader BROWSES, and record binding
     * answers what a reader may OPEN, and the two are different questions.
     * Before this seam existed the answer was inlined in `resolveRecord()`
     * below, so an author who wanted to change it had to reimplement the
     * `findOrFail` and its 404 semantics rather than compose onto them.
     *
     * SOFT DELETES ARE THE MOTIVATING OVERRIDE and they are OPT-IN, which is
     * also v5's choice rather than a simplification of it: v5 generates exactly
     * this override for `make:resource --soft-deletes`
     * (`ResourceClassGenerator.php:357-368` at v5.8.1) and leaves it off
     * otherwise. Opting in is one line:
     *
     *     protected static function recordRouteBindingWithoutScopes(): array
     *     {
     *         return [SoftDeletingScope::class];
     *     }
     *
     * Without it a trashed record 404s on view, edit, restore and force delete
     * alike, because Laravel's own `SoftDeletingScope` is on the query before
     * anything here runs. That is a defensible default — a deleted record is
     * gone unless you say otherwise — and making it automatic would silently
     * widen what every existing resource exposes by URL the day its model
     * gained the trait.
     *
     * The override point is a SCOPE LIST rather than a query, which is where
     * this departs from v5's shape, and the reason is recorded in full on
     * `RelationManager::recordRouteBindingWithoutScopes()`: the sibling seam has
     * a `Relation` on one of its two paths, a Builder-typed seam silently drops
     * pivot columns there, and one shape across both classes beat two. v5's own
     * generated override is a scope removal and nothing else, so the narrowing
     * gives up no expressiveness anyone is using.
     *
     * @return Builder<covariant Model>
     */
    protected static function recordRouteBindingQuery(): Builder
    {
        return static::getModel()::query()
            ->withoutGlobalScopes(static::recordRouteBindingWithoutScopes());
    }

    /**
     * Global scopes to drop when resolving a {record} route parameter
     * (ADR-0080 D2). See `recordRouteBindingQuery()` above.
     *
     * @return list<class-string<Scope<covariant Model>>>
     */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [];
    }

    /**
     * Resolves the {record} route parameter (ADR-0029 R2, closing the
     * ADR-0021 record-binding gap). findOrFail gives the same observable
     * 404 as implicit binding. Override `recordRouteBindingQuery()` above for a
     * scoped query or soft-delete resolution; override this for a custom key
     * column.
     */
    public static function resolveRecord(int|string $key): Model
    {
        return static::recordRouteBindingQuery()->findOrFail($key);
    }

    /**
     * The v5-named hooks. Filament puts these on its per-resource generated
     * page classes; Oriel has one class, so they live here as overridable
     * statics wrapped around the default store/update handlers.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mutateFormDataBeforeFill(array $data): array
    {
        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mutateFormDataBeforeSave(array $data): array
    {
        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordCreation(array $data): Model
    {
        return static::getModel()::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update($data);

        return $record;
    }
}
