<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use RuntimeException;
use Stringable;

/**
 * List, Create, View and Edit from one class. A Resource is PHP composition over the Form and
 * Table builders and emits only existing nodes. The static API mirrors v5's Resource anatomy
 * ($model, form(), table(), getPages(), getUrl(), the label and slug derivations, the mutation
 * hooks), reshaped for the substrate: routing is plain Laravel registered by routes() from the
 * app's routes file, and validation is owned by app-supplied FormRequest classes, which v5 does
 * not have, so $storeRequest and $updateRequest are Oriel's names.
 */
abstract class Resource
{
    use Concerns\HasGlobalSearch;

    /** @var class-string<Model>|null */
    protected static ?string $model = null;

    protected static ?string $slug = null;

    protected static ?string $modelLabel = null;

    protected static ?string $pluralModelLabel = null;

    /** The attribute that names a record, as v5's `Resource::$recordTitleAttribute`. */
    protected static ?string $recordTitleAttribute = null;

    /** @var class-string<FormRequest>|null */
    protected static ?string $storeRequest = null;

    /** @var class-string<FormRequest>|null */
    protected static ?string $updateRequest = null;

    /** The mutation routes routes() can leave unbound. */
    public const array OPTIONAL_ROUTES = ['destroy', 'restore', 'forceDelete'];

    /** The page names getUrl() resolves; store/update/destroy are mutation routes, not pages. */
    private const array PAGE_NAMES = ['index', 'create', 'view', 'edit'];

    /**
     * The one authored form, serving Create and Edit: the page hands in a Form with its action,
     * method and submit label applied, v5's form(Schema $schema): Schema shape.
     */
    abstract public static function form(Form $form): Form;

    /**
     * The list table, receiving Table::make(static::getSlug()), v5's table(Table $table): Table
     * shape.
     */
    abstract public static function table(Table $table): Table;

    /**
     * The infolist the view page shows. Optional with a no-op default, as v5's
     * Resource::infolist() is, so a view page registered without overriding this renders an empty
     * container rather than throwing.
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
     * Whether the resource declares the named page, v5's name. The list page gates its
     * create-action default on this.
     */
    public static function hasPage(string $page): bool
    {
        return array_key_exists($page, static::getPages());
    }

    /**
     * The configured list table: table() applied to a fresh Table::make(slug). A bulk route
     * resolves select-all-matching through `YourResource::getTable()->filteredQuery($request)`,
     * the definition the list page renders, so the two cannot drift.
     */
    public static function getTable(): Table
    {
        $slug = static::getSlug();

        return static::table(Table::make($slug))
            ->prepareAsyncOptionUrls(static::asyncOptionsUrlResolver())
            ->exportUrlUsing(static fn (string $action): string => route("{$slug}.export", ['action' => $action], absolute: false))
            ->importUrlUsing(static fn (string $action): string => route("{$slug}.import", ['action' => $action], absolute: false));
    }

    /**
     * Prepares an authored form for serialization: gives every relationship select the resource's
     * model, and injects the options route URL into every async-search select without an explicit
     * optionsUrl. The Resource pages call this after form() returns.
     */
    public static function prepareForm(Form $form): Form
    {
        return $form
            ->model(static::getModel())
            ->prepareAsyncOptionUrls(static::asyncOptionsUrlResolver($form->getRecord()));
    }

    /**
     * The server-side search behind the options route. "row" and "rowAction" together name a
     * table row action's own select, its modal fetched on open; otherwise the form's fields
     * first, then the table's action schemas, against the page record "record" names, if any.
     * Null when no async-search select carries the name, so the route 404s.
     *
     * @return list<array{value: mixed, label: mixed}>|null
     */
    public static function searchOptions(string $field, string $search, ?string $record = null, ?string $rowAction = null, ?string $row = null): ?array
    {
        if ($rowAction !== null) {
            return static::getTable()->searchRowOptions($rowAction, $row, $field, $search);
        }

        $resolved = $record !== null ? static::resolveRecord($record) : null;

        $form = static::form(Form::make());
        $form->model(static::getModel());
        $form->operation($resolved !== null ? Operation::Edit : Operation::Create)->record($resolved);
        $form->applyReactiveContext(ReactiveContext::recordOnly($resolved, $form->getOperation())->withRecord($resolved, static::getModel()));

        $table = static::getTable();

        $select = $form->findAsyncSelect($field) ?? $table->findAsyncSelect($field);

        if ($select !== null) {
            return $select->searchResults($search);
        }

        // The table's own filters: a lazy relationship filter answers from the declaration its
        // preload would use. Consulted after the selects, so an existing field keeps a name it
        // already owns.
        $model = static::getModel();

        return $table->findAsyncFilter($field)?->searchResults(new $model, $search);
    }

    /**
     * @return Closure(string): string
     */
    protected static function asyncOptionsUrlResolver(?Model $record = null): Closure
    {
        $slug = static::getSlug();

        return static fn (string $field): string => route("{$slug}.options", array_filter([
            'field' => $field,
            'record' => $record?->getKey(),
        ], static fn (mixed $value): bool => $value !== null), absolute: false);
    }

    /**
     * The kebab-cased plural of the class basename minus "Resource", v5's derivation:
     * ProjectResource is "projects". It names the routes and the default path prefix.
     */
    public static function getSlug(): string
    {
        return static::$slug ?? Str::of(class_basename(static::class))
            ->beforeLast('Resource')
            ->pluralStudly()
            ->kebab()
            ->toString();
    }

    /** The lowercased headline of the model basename, v5's derivation: Project is "project". */
    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? Str::of(class_basename(static::getModel()))
            ->headline()
            ->lower()
            ->toString();
    }

    public static function getRecordTitleAttribute(): ?string
    {
        return static::$recordTitleAttribute ?: null;
    }

    public static function hasRecordTitle(): bool
    {
        return static::getRecordTitleAttribute() !== null;
    }

    /**
     * What a record is called wherever the resource names one: the Edit and View page titles and
     * the global search result. The attribute's value, or the model label when there is no
     * attribute, no record, or nothing readable in it. v5 returns an empty string as it finds it;
     * a blank title is a worse page title than the label, so it falls back here.
     */
    public static function getRecordTitle(?Model $record): string
    {
        $attribute = static::getRecordTitleAttribute();
        $value = $record === null || $attribute === null ? null : $record->getAttribute($attribute);

        $title = match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_scalar($value), $value instanceof Stringable => (string) $value,
            default => '',
        };

        return $title === '' ? static::getModelLabel() : $title;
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
     * The generic shipped pages. Override to point a page name at a subclass, or to omit a page,
     * v5's "simple resource" shape: a resource that edits in modals keeps only 'index', and
     * routes() registers neither the omitted pages nor their mutation routes. 'index' is required.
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
     * Registers the resource's named routes through the Route facade. Call it from a routes file
     * inside whatever middleware group should own these screens: registration must run when
     * route:cache does, which a provider boot does not. Route names are
     * "{slug}.{index,create,store,edit,update,destroy}" and the path prefix defaults to the slug.
     * Every route carries the resource class as a "resource" default, which lets the generic page
     * classes serve any resource and serializes into the route cache. "record" and "resource" are
     * reserved parameter names.
     *
     * Every mutation route is bound whether or not an action points at it, since a declared action
     * lives on a table or page the resource cannot see. `except` names the ones an application
     * draws no action for and leaves unbound: "destroy", "restore" and "forceDelete".
     *
     * @param  list<string>  $except
     */
    public static function routes(?string $prefix = null, array $except = []): void
    {
        OmittedRoutes::assertKnown(static::class, $except, self::OPTIONAL_ROUTES);

        $slug = static::getSlug();
        $pages = static::getPages();
        $resource = static::class;

        $index = $pages['index'] ?? throw new RuntimeException(sprintf(
            '%s::getPages() must keep an "index" page; a resource without a list page has nothing to register.',
            static::class,
        ));

        // Fail fast at registration, but only for the mutation routes being bound: store rides the
        // create page and update the edit page. An index-only resource, whose mutations are the
        // app's own routes, needs neither.
        if (isset($pages['create'])) {
            static::getStoreRequest();
        }

        if (isset($pages['edit'])) {
            static::getUpdateRequest();
        }

        Route::prefix($prefix ?? $slug)->group(static function () use ($slug, $index, $pages, $resource, $except): void {
            Route::get('/', $index)->name("{$slug}.index")->defaults('resource', $resource);
            Route::post('/'.Page::REACTIVE_SEGMENT, $index)->defaults('resource', $resource);

            // The generic options route: a read-only GET that rebuilds the resource's schemas per
            // request and serves an async select's search results as pairs. Registered before
            // {record}/edit so the literal segment wins.
            Route::get('/options/{field}/{record?}', SelectOptionsController::class)->name("{$slug}.options")->defaults('resource', $resource);

            // An export action's submit, by the action's key: the list table's own route, so it
            // exports what that table draws.
            Route::post('/export/{action}', [$index, 'export'])->name("{$slug}.export")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);

            // An import action's three routes, by the action's key: its submit, its file and its
            // example file.
            Route::post('/import/{action}', [$index, 'import'])->name("{$slug}.import")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
            Route::post('/import/{action}/upload', [$index, 'importUpload'])->name("{$slug}.import-upload")->defaults('resource', $resource);
            Route::get('/import/{action}/example', [$index, 'importExample'])->name("{$slug}.import-example")->defaults('resource', $resource);

            // Every page GET gets its re-evaluation POST beside it, for the reason Page::route()
            // states: a page and the endpoint that rebuilds its content must not be protectable
            // apart, and here the surrounding group applies middleware to both. A page with no
            // form still needs one, since the list's row actions and the view page's header
            // actions open modals that re-evaluate through it. The index twin is above, the view
            // twin beside its GET below.
            if (isset($pages['create'])) {
                Route::get('/create', $pages['create'])->name("{$slug}.create")->defaults('resource', $resource);
                Route::post('/create/'.Page::REACTIVE_SEGMENT, $pages['create'])->defaults('resource', $resource);
                Route::post('/', [$pages['create'], 'store'])->name("{$slug}.store")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
            }

            if (isset($pages['edit'])) {
                Route::get('/{record}/edit', $pages['edit'])->name("{$slug}.edit")->defaults('resource', $resource);
                Route::post('/{record}/edit/'.Page::REACTIVE_SEGMENT, $pages['edit'])->defaults('resource', $resource);
                Route::put('/{record}', [$pages['edit'], 'update'])->name("{$slug}.update")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
                if (! in_array('destroy', $except, true)) {
                    Route::delete('/{record}', [$pages['edit'], 'destroy'])->name("{$slug}.destroy")->defaults('resource', $resource);
                }

                // The soft-delete family's endpoints ride the edit page beside destroy(): each is
                // a mutation on one resolved record with no page of its own.
                //
                // Registered unconditionally rather than gated on the model soft deleting. A route
                // that 404s on an unopenable record looks the same as one never registered, and
                // gating would read the model's traits at registration, making a boot-time
                // question of a runtime one. The handlers refuse loudly instead.
                //
                // Their paths are literal segments under {record}, placed before the bare-{record}
                // view route so it cannot swallow them.
                if (! in_array('restore', $except, true)) {
                    Route::put('/{record}/restore', [$pages['edit'], 'restore'])->name("{$slug}.restore")->defaults('resource', $resource);
                }

                if (! in_array('forceDelete', $except, true)) {
                    Route::delete('/{record}/force', [$pages['edit'], 'forceDestroy'])->name("{$slug}.forceDelete")->defaults('resource', $resource);
                }
            }

            // Registered last: its path is a bare {record}, so it would otherwise swallow the
            // literal segments above, /create resolving as a record keyed "create" and
            // /options/{field} never reached.
            if (isset($pages['view'])) {
                Route::get('/{record}', $pages['view'])->name("{$slug}.view")->defaults('resource', $resource);
                Route::post('/{record}/'.Page::REACTIVE_SEGMENT, $pages['view'])->defaults('resource', $resource);
            }
        });
    }

    /**
     * A page URL by name, relative like every URL the wire carries. v5's name; its
     * null-means-index default is spelled 'index' since there is no panel indirection.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function getUrl(string $page = 'index', array $parameters = []): string
    {
        // Validated against the pages this resource declares, so a suppressed page fails here with
        // the known list rather than as a RouteNotFoundException in route().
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
     * The query a {record} route parameter resolves against: the list table's own query, scopes
     * and all, read as a lookup by key (`isResolvingRecord` true), so a row the list leaves out is
     * not one a reader can open, update or delete by guessing its id. v5 gets the same result by
     * sharing `getEloquentQuery()` between its list and its binding; Oriel's table carries its own
     * query, so binding uses it as a membership test: the model's own query, limited to the keys the table's query selects, so nothing the table selects, joins or groups reaches the record that is bound. A table fed by `records()` has no query and binds through
     * the model. Filters, search and sort are the reader's browsing and are not part of it. This
     * is v5's `getRecordRouteBindingEloquentQuery()` under a shorter name.
     *
     * Soft deletes are the motivating override and are opt-in, as in v5, which generates exactly
     * this override for `make:resource --soft-deletes`:
     *
     *     protected static function recordRouteBindingWithoutScopes(): array
     *     {
     *         return [SoftDeletingScope::class];
     *     }
     *
     * Without it a trashed record 404s on view, edit, restore and force delete alike. Making it
     * automatic would widen what every resource exposes by URL the day its model gained the trait.
     *
     * The override point is a scope list rather than a query, for the reason on
     * `RelationManager::recordRouteBindingWithoutScopes()`: one shape across both classes. v5's
     * generated override is a scope removal and nothing else, so no used expressiveness is lost.
     *
     * @return Builder<covariant Model>
     */
    protected static function recordRouteBindingQuery(): Builder
    {
        return static::listedRecordsQuery(static::recordRouteBindingWithoutScopes(), isResolvingRecord: true);
    }

    /**
     * The model's own query limited to the keys the list table's scoped query selects, so what a
     * lookup or a search may reach is what the list may draw. `$without` are scopes dropped from
     * both the model query and the table's. A table fed by `records()` has no query and the model's
     * own is returned.
     *
     * @param  list<class-string<Scope<covariant Model>>>  $without
     * @param  string  $override  the method an author overrides to say what may be reached instead
     * @return Builder<covariant Model>
     */
    protected static function listedRecordsQuery(array $without, bool $isResolvingRecord, string $override = 'recordRouteBindingQuery'): Builder
    {
        $binding = static::getModel()::query()->withoutGlobalScopes($without);
        $listed = static::getTable()->getQuery(isResolvingRecord: $isResolvingRecord);

        if ($listed === null) {
            return $binding;
        }

        if ($listed->getQuery()->limit !== null || $listed->getQuery()->offset !== null) {
            throw new LogicException(sprintf('The table of %s limits its query, so the rows it lists cannot scope a record lookup. Override %s() to say which records may be reached.', static::class, $override));
        }

        $key = $binding->getModel()->getQualifiedKeyName();

        return $binding->whereIn($key, $listed->withoutGlobalScopes($without)->reorder()->select($key));
    }

    /**
     * Global scopes to drop when resolving a {record} route parameter. See
     * `recordRouteBindingQuery()`.
     *
     * @return list<class-string<Scope<covariant Model>>>
     */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [];
    }

    /**
     * Resolves the {record} route parameter; findOrFail gives the same 404 as implicit binding.
     * Override `recordRouteBindingQuery()` for a scoped query or soft-delete resolution, and this
     * for a custom key column.
     */
    public static function resolveRecord(int|string $key): Model
    {
        return static::recordRouteBindingQuery()->findOrFail($key);
    }

    /**
     * The policy check the five write handlers (store, update, destroy, restore, forceDestroy) run
     * before they write, with v5's ability names: `create`, `update`, `delete`, `restore`,
     * `forceDelete`. `$record` is the resolved row, null for `create`. The model's policy answers
     * when it declares the method; with no policy, or no such method, nothing is asked, as in v5.
     * Override to answer differently, or to opt a resource out with an empty body.
     */
    public static function authorizeMutation(string $ability, ?Model $record = null): void
    {
        PolicyCheck::authorize($ability, $record ?? static::getModel());
    }

    /**
     * The v5-named hooks. v5 puts these on its generated per-resource page classes; Oriel has one
     * class, so they live here as overridable statics around the default store and update
     * handlers.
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
