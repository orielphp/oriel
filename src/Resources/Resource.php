<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use BackedEnum;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Http\CreateOptionController;
use Oriel\Oriel\Http\SkipUnchangedSessionWrite;
use Oriel\Oriel\Navigation\Concerns\HasNavigation;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Routing\RouteShadowing;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use Oriel\Oriel\Schema\Support\SoftDeleteState;
use RuntimeException;
use Stringable;
use WeakMap;

/**
 * List, Create, View and Edit from one class. A Resource is PHP composition over the Form and
 * Table builders and emits only existing nodes. The static API mirrors v5's Resource anatomy
 * ($model, form(), table(), getPages(), getUrl(), the label and slug derivations and the
 * mutation hooks). Routing is plain Laravel registered by routes() from the app's routes file,
 * and validation is owned by app-supplied FormRequest classes ($storeRequest and
 * $updateRequest).
 */
abstract class Resource
{
    use Concerns\HasGlobalSearch;
    use HasNavigation;
    use ResolvesChrome;

    /** @var class-string<Model>|null */
    protected static ?string $model = null;

    protected static ?string $slug = null;

    protected static ?string $modelLabel = null;

    protected static ?string $pluralModelLabel = null;

    /** v5's opt out of the title case model label in the navigation, breadcrumbs and record crumbs. */
    protected static bool $hasTitleCaseModelLabel = true;

    protected static ?string $recordTitleAttribute = null;

    /** @var class-string<FormRequest>|null */
    protected static ?string $storeRequest = null;

    /** @var class-string<FormRequest>|null */
    protected static ?string $updateRequest = null;

    /**
     * The resource this one is nested under. A nested resource's pages live under its parent's URL,
     * `/{parent}/{project}/{slug}`, and every read and write is scoped to that parent record.
     *
     * @var class-string<self>|null
     */
    protected static ?string $parentResource = null;

    /**
     * The relationship on the PARENT model that holds this resource's records. Defaults to the
     * plural camel case of the model's basename.
     */
    /** v5's `->page()` on the parent registration: the page of the parent that stands for this resource's list. */
    protected static ?string $parentPage = null;

    protected static ?string $parentRelationship = null;

    /**
     * The BelongsTo or MorphTo on THIS model that points at the parent. Defaults to the camel case
     * of the parent model's basename. It names the route parameter too.
     */
    protected static ?string $inverseRelationship = null;

    /**
     * The parent record each request resolved, by request, so a request resolves and authorizes it
     * once. Never held on the resource alone: a long lived worker would otherwise serve one
     * request's parent to the next.
     *
     * @var WeakMap<Request, array<class-string, Model>>|null
     */
    private static ?WeakMap $parentRecords = null;

    /**
     * @var WeakMap<Request, array<class-string, array{0: Authenticatable|null, 1: Model, 2: AuthorizationException|null}>>|null
     */
    private static ?WeakMap $parentUpdateAnswers = null;

    /** The mutation routes routes() can leave unbound. */
    public const array OPTIONAL_ROUTES = ['destroy', 'restore', 'forceDelete'];

    /**
     * The one authored form, serving Create and Edit: the page hands in a Form with its action,
     * method and submit label applied. Optional, as in v5, for an index-only resource.
     */
    public static function form(Form $form): Form
    {
        return $form;
    }

    /**
     * The list table, receiving Table::make(static::getSlug()).
     */
    abstract public static function table(Table $table): Table;

    /**
     * Optional with a no-op default, as v5's Resource::infolist() is, so a view page registered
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
     * Whether the resource declares the named page. The list page gates its create-action default
     * on this.
     */
    public static function hasPage(string $page): bool
    {
        return array_key_exists($page, static::getPages());
    }

    /**
     * The configured list table: table() applied to a fresh Table::make(slug), fed by the model's
     * own query when table() names no source, with the list page's getTabs(). A bulk route resolves select-all-matching through
     * `YourResource::getTable()->filteredQuery($request)`, the definition the list page renders, so
     * the two cannot drift.
     */
    public static function getTable(?Model $parent = null): Table
    {
        $table = static::table(Table::make(static::getSlug())->modelLabel(static::getModelLabel())->pluralModelLabel(static::getPluralModelLabel()))
            ->prepareAsyncOptionUrls(static::asyncOptionsUrlResolver(parent: $parent))
            ->exportUrlUsing(static fn (string $action): string => static::routeUrl('export', ['action' => $action], $parent))
            ->importUrlUsing(static fn (string $action): string => static::routeUrl('import', ['action' => $action], $parent));

        if (! $table->hasDataSource()) {
            $table->query(static::getModel()::query());
        }

        // The list page's tabs, on the table every endpoint rebuilds, so a bulk action or an export
        // sees the tab the reader is on (ADR-0157).
        $index = static::getPages()['index'] ?? null;

        if ($index !== null) {
            $page = app($index);
            $tabs = $page->getTabs();

            if ($tabs !== []) {
                $table->tabs($tabs)->defaultTab($page->getDefaultActiveTab());
            }
        }

        if (! static::isNested()) {
            return $table;
        }

        $parent ??= self::requireParentRecord('read its table');

        if ($table->getQuery() === null) {
            throw new LogicException(sprintf('%s is nested under %s, so its table must be fed by query(): a records() table has no query to scope to the parent record.', static::class, static::getParentResource()));
        }

        return $table->modifyQueryUsing(static function (Builder $query) use ($parent): void {
            self::scopeQueryToParent($query, $parent);
        });
    }

    public static function isNested(): bool
    {
        return static::$parentResource !== null;
    }

    /**
     * @return class-string<self>
     */
    public static function getParentResource(): string
    {
        return static::$parentResource ?? throw new LogicException(sprintf('%s is not nested: it declares no $parentResource.', static::class));
    }

    public static function getParentRelationshipName(): string
    {
        return static::$parentRelationship ?? Str::camel(Str::plural(class_basename(static::getModel())));
    }

    public static function getInverseRelationshipName(): string
    {
        return static::$inverseRelationship ?? Str::camel(class_basename(static::getParentResource()::getModel()));
    }

    /**
     * The route parameter naming the parent record, as in v5: the inverse relationship's name,
     * singular, snake case. `record` stays the child's own key.
     */
    public static function getParentRouteParameterName(): string
    {
        return Str::snake(Str::singular(static::getInverseRelationshipName()));
    }

    /**
     * The inverse relation on a fresh instance of this resource's model, refused unless it is one a
     * record can be scoped and created through.
     *
     * @return BelongsTo<Model, Model>
     */
    private static function inverseRelation(): BelongsTo
    {
        $name = static::getInverseRelationshipName();
        $model = new (static::getModel());

        if (! method_exists($model, $name)) {
            throw new LogicException(sprintf('%s is nested under %s and names the inverse relationship "%s", which %s does not define.', static::class, static::getParentResource(), $name, $model::class));
        }

        $relation = $model->{$name}();

        if (! $relation instanceof BelongsTo) {
            throw new LogicException(sprintf('%s names the inverse relationship "%s", which is a %s. A nested resource scopes through a BelongsTo or a MorphTo.', static::class, $name, $relation instanceof Relation ? class_basename($relation) : get_debug_type($relation)));
        }

        return $relation;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private static function scopeQueryToParent(Builder $query, Model $parent): Builder
    {
        $name = static::getInverseRelationshipName();

        return self::inverseRelation() instanceof MorphTo
            ? $query->whereMorphedTo($name, $parent)
            : $query->whereBelongsTo($parent, $name);
    }

    /**
     * The parent record this request's route names, resolved through the parent resource's own
     * scoped binding (so an unknown or out of scope parent is a 404) and kept for the request. Null
     * outside a route carrying the parent parameter, and for a resource that is not nested.
     */
    public static function getParentRecord(): ?Model
    {
        if (! static::isNested()) {
            return null;
        }

        $request = request();
        $key = $request->route(static::getParentRouteParameterName());

        if (! is_string($key)) {
            return null;
        }

        self::$parentRecords ??= new WeakMap;
        $held = self::$parentRecords[$request] ?? [];

        if (! isset($held[static::class])) {
            $parentResource = static::getParentResource();

            // The ancestors answer first, so a refused grandparent confirms nothing below it and a
            // parent resource that overrides resolveRecord() and drops its scope still sits under
            // the grandparent the route names.
            $parentResource::enterParentBoundary();

            $parent = $parentResource::resolveRecord($key);

            $parentResource::assertWithinParent($parent);

            // On first resolution, so every path that reaches the child through its parent asks, a
            // page or a route the application builds from getTable() alike.
            $parentResource::authorizeAsParent($parent);

            // Each ancestor's own gate too, as v5 asks every ancestor resource's canAccess().
            PolicyCheck::authorize('viewAny', $parentResource::getModel());

            $held[static::class] = $parent;
            self::$parentRecords[$request] = $held;
        }

        return $held[static::class];
    }

    private static function requireParentRecord(string $purpose): Model
    {
        return static::getParentRecord() ?? throw new LogicException(sprintf('%s is nested under %s, so it can only %s inside a route carrying the {%s} parent parameter, or given its parent record.', static::class, static::getParentResource(), $purpose, static::getParentRouteParameterName()));
    }

    /**
     * The boundary every nested route passes first: the parent resolves (404 when the route's
     * parent does not exist or is outside the parent resource's scope), then the reader must be
     * able to view or update it (403, in getParentRecord()). A resource that is not nested passes
     * untouched.
     */
    public static function enterParentBoundary(): void
    {
        if (! static::isNested()) {
            return;
        }

        static::getParentRecord() ?? abort(404);
    }

    /**
     * What a reader needs on a record to reach its nested resources: `view` or `update`, as v5 asks
     * `canView() || canEdit()`. With no policy, or none declaring either method, nothing refuses.
     * Override on the parent resource to answer differently, or to opt out with an empty body.
     */
    public static function authorizeAsParent(Model $parent): void
    {
        abort_unless(PolicyCheck::allows('view', $parent) || PolicyCheck::allows('update', $parent), 403);
    }

    /**
     * The authored form, with the check a nested resource owes it: a relation field or container
     * naming the inverse relationship saves through `associate()` and can move a record to another
     * parent, so the build refuses it. Every Oriel call to `form()` goes through here.
     */
    public static function authorForm(Form $form): Form
    {
        $form = static::form($form);

        if (! static::isNested()) {
            return $form;
        }

        $inverse = static::getInverseRelationshipName();
        $model = new (static::getModel());
        $inverseKey = self::inverseRelation()->getForeignKeyName();

        foreach ($form->savedRelations() as $saved) {
            $resolved = method_exists($model, $saved['relationship']) ? $model->{$saved['relationship']}() : null;
            $sharesKey = $resolved instanceof BelongsTo && $resolved->getForeignKeyName() === $inverseKey;

            if ($sharesKey) {
                throw new LogicException(sprintf('The %s "%s" of %s saves through the relationship "%s", the inverse relationship "%s" of this nested resource to its parent %s, or another relationship on the same foreign key. Saving it could move a record to another parent, so a nested form does not offer it: the parent comes from the route.', $saved['kind'], $saved['name'], static::class, $saved['relationship'], $inverse, static::getParentResource()));
            }
        }

        return $form;
    }

    /**
     * The form a SchemaFormRequest validates against: the authored form, its nested checks and the
     * preparation the pages give it, so the request validates the schema the page renders.
     */
    public static function requestForm(): Form
    {
        return static::prepareForm(static::authorForm(Form::make()));
    }

    /**
     * Prepares an authored form for serialization: gives every relationship select the resource's
     * model, and injects the options route URL into every async-search select without an explicit
     * optionsUrl, and the same url, posted, into every select that creates options. The Resource
     * pages call this after form() returns.
     */
    public static function prepareForm(Form $form): Form
    {
        $record = $form->getRecord() instanceof Model ? $form->getRecord() : null;

        return $form
            ->model(static::getModel())
            ->prepareAsyncOptionUrls(static::asyncOptionsUrlResolver($record))
            ->prepareCreateOptionUrls(static::asyncOptionsUrlResolver($record));
    }

    /**
     * The server-side search behind the options route. "row" and "rowAction" together name a
     * table row action's own select, its modal fetched on open; otherwise the form's fields
     * first, then the table's action schemas, against the page record "record" names, if any.
     * Null when no async-search select carries the name, so the route 404s.
     *
     * @return list<array{value: mixed, label: mixed}>|array{table: array<string, mixed>}|null
     */
    public static function searchOptions(string $field, string $search, ?string $record = null, ?string $rowAction = null, ?string $row = null, ?FormState $state = null, bool $labels = false): ?array
    {
        if ($rowAction !== null) {
            return static::getTable()->searchRowOptions($rowAction, $row, $field, $search, $state, $labels);
        }

        $resolved = $record !== null ? static::resolveRecord($record) : null;

        $form = static::authorForm(Form::make());
        $form->model(static::getModel());
        $form->operation($resolved !== null ? Operation::Edit : Operation::Create)->record($resolved);
        // A posted state is pushed as a re-evaluation would, so an item's select reads its row.
        if ($state === null) {
            $form->applyReactiveContext(ReactiveContext::recordOnly($resolved, $form->getOperation(), static::getModel()));
        } else {
            $form->evaluateReactiveScope($state);
        }

        $formSelect = $form->findAsyncSelect($field);

        // A form select's search is a request to the create or edit page, so it asks that page's ability.
        if ($formSelect !== null) {
            static::authorizeMutation($resolved === null ? 'create' : 'update', $resolved);
        }

        $table = static::getTable();

        $select = $formSelect ?? $table->findAsyncSelect($field, $state);

        if ($select !== null) {
            return $select->answerOptions($search, $labels);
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
    protected static function asyncOptionsUrlResolver(?Model $record = null, ?Model $parent = null): Closure
    {
        return static fn (string $field): string => static::routeUrl('options', array_filter([
            'field' => $field,
            'record' => $record?->getKey(),
        ], static fn (mixed $value): bool => $value !== null), $parent);
    }

    /**
     * A named route of this resource, relative like every URL the wire carries. A nested resource's
     * routes all take the parent parameter: it comes from `$parameters`, else from `$parent`, else
     * from the request's own parent, as v5 does.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function routeUrl(string $name, array $parameters = [], ?Model $parent = null): string
    {
        if (static::isNested()) {
            $parameter = static::getParentRouteParameterName();

            $parameters[$parameter] ??= $parent ?? self::requireParentRecord("build the {$name} url");

            foreach (static::ancestorParameters($parameters[$parameter]) as $ancestor => $record) {
                $parameters[$ancestor] ??= $record;
            }
        }

        return route(static::getSlug().'.'.$name, $parameters, absolute: false);
    }

    /**
     * A record route of this resource with the `{key}` placeholder in place of the record, which a
     * row action fills per row: `rowRouteUrl('destroy')` is `/projects/{key}`.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function rowRouteUrl(string $name, array $parameters = [], ?Model $parent = null): string
    {
        return str_replace('__KEY__', PlaceholderScope::KEY_PLACEHOLDER, static::routeUrl($name, [...$parameters, 'record' => '__KEY__'], $parent));
    }

    /**
     * The delete preset pointed at this resource's destroy route, for the list table's rows. Each
     * of the three is hidden on a row whose write the route would refuse, asked through
     * canWrite() in the slot the preset leaves free.
     */
    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->action(static::rowRouteUrl('destroy'))
            ->modalHeading(static::recordConfirmationHeading('resources.delete_title'))
            ->visible(static fn (?Model $record): bool => $record === null || static::canWrite('delete', $record));
    }

    private static function assertSoftDeletes(string $route): void
    {
        if (! SoftDeleteState::usesSoftDeletes(static::getModel())) {
            throw new LogicException(sprintf('%s has no "%s" url: its model does not use the SoftDeletes trait, so the route is not bound.', static::class, $route));
        }
    }

    /** v5's "{verb} :label" with the record's title, asked per row. */
    protected static function recordConfirmationHeading(string $key): Closure
    {
        return static fn (mixed $record = null): string => static::chrome($key, ['label' => static::getRecordTitle($record instanceof Model ? $record : null)]);
    }

    /** Pointed at this resource's restore route, for the list table's rows. */
    public static function restoreAction(): RestoreAction
    {
        self::assertSoftDeletes('restore');

        return RestoreAction::make()
            ->action(static::rowRouteUrl('restore'))
            ->modalHeading(static::recordConfirmationHeading('actions.restore_title'))
            ->hidden(static fn (?Model $record): bool => $record !== null && ! static::canWrite('restore', $record));
    }

    /** Pointed at this resource's forceDelete route, for the list table's rows. */
    public static function forceDeleteAction(): ForceDeleteAction
    {
        self::assertSoftDeletes('forceDelete');

        return ForceDeleteAction::make()
            ->action(static::rowRouteUrl('forceDelete'))
            ->modalHeading(static::recordConfirmationHeading('actions.force_delete_title'))
            ->hidden(static fn (?Model $record): bool => $record !== null && ! static::canWrite('forceDelete', $record));
    }

    /**
     * The route parameters above the direct parent, one per nesting level: each ancestor comes from
     * the parent record's own inverse relationship, else from the request's route.
     *
     * @return array<string, mixed>
     */
    protected static function ancestorParameters(mixed $parentRecord): array
    {
        $parentResource = static::getParentResource();

        if (! $parentResource::isNested()) {
            return [];
        }

        $ancestor = ($parentRecord instanceof Model ? $parentRecord->{$parentResource::getInverseRelationshipName()} : null)
            ?? $parentResource::getParentRecord();

        if ($ancestor === null) {
            return [];
        }

        return [$parentResource::getParentRouteParameterName() => $ancestor, ...$parentResource::ancestorParameters($ancestor)];
    }

    /**
     * The kebab-cased plural of the class basename minus "Resource", as in v5: ProjectResource is
     * "projects". It names the routes and the default path prefix.
     */
    public static function getSlug(): string
    {
        return static::$slug ?? Str::of(class_basename(static::class))
            ->beforeLast('Resource')
            ->pluralStudly()
            ->kebab()
            ->toString();
    }

    /** The lowercased headline of the model basename, as in v5: Project is "project". */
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
     * attribute, no record, or nothing readable in it: a blank title is a worse page title than the
     * label.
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

    /** What v5 names the resource in its navigation and its breadcrumb: "Projects". */
    public static function getTitleCasePluralModelLabel(): string
    {
        return static::hasTitleCaseModelLabel() ? self::titleCase(static::getPluralModelLabel()) : static::getPluralModelLabel();
    }

    /** v5's rename of the resource crumb, on its own pages and its nested children's. */
    protected static ?string $breadcrumb = null;

    public static function getBreadcrumb(): string
    {
        return static::$breadcrumb ?? static::getTitleCasePluralModelLabel();
    }

    /** What v5 names an ancestor's record crumb when the ancestor has no record title. */
    public static function getTitleCaseModelLabel(): string
    {
        return static::hasTitleCaseModelLabel() ? self::titleCase(static::getModelLabel()) : static::getModelLabel();
    }

    public static function titleCaseModelLabel(bool $condition = true): void
    {
        static::$hasTitleCaseModelLabel = $condition;
    }

    public static function hasTitleCaseModelLabel(): bool
    {
        return static::$hasTitleCaseModelLabel;
    }

    /** @internal Str::ucwords() is not in Laravel 12.0, the floor; this is its body. */
    public static function titleCase(string $label): string
    {
        return (string) preg_replace_callback('/(^|\s)(\p{Ll})/u', static fn (array $match): string => $match[1].mb_strtoupper($match[2]), $label);
    }

    public static function getNavigationUrl(): ?string
    {
        return static::getUrl('index');
    }

    #[\Override]
    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? static::getTitleCasePluralModelLabel();
    }

    /** Where the record pages draw their sub navigation, v5's static. */
    protected static ?SubNavigationPosition $subNavigationPosition = null;

    public static function getSubNavigationPosition(): SubNavigationPosition
    {
        $cluster = static::getCluster();

        return static::$subNavigationPosition ?? ($cluster === null ? SubNavigationPosition::Start : $cluster::getSubNavigationPosition());
    }

    /**
     * v5's record sub navigation: the record pages drawn beside each other on every record page
     * they list, usually `$page->generateNavigationItems([ViewX::class, EditX::class, ...])`. None
     * by default.
     *
     * @return list<array{label: string, url: string, icon?: string, active?: true}>
     */
    public static function getRecordSubNavigation(Page $page): array
    {
        return [];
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
     * The generic shipped pages. Override to point a page name at a subclass, or to omit a page: a
     * resource that edits in modals keeps only 'index', and routes() registers neither the omitted
     * pages nor their mutation routes. 'index' is required.
     *
     * A ManageRelatedRecords page is declared under a name of its own, beside these.
     *
     * @return array<string, class-string<Page>>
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
     * The path the resource's routes sit under by default: its slug, or for a nested resource its
     * parent's registered prefix, the parent record's parameter and its own slug, v5's
     * `/{parent-slug}/{course}/{child-slug}`.
     */
    public static function getRoutePrefix(): string
    {
        if (! static::isNested()) {
            $cluster = static::getCluster();

            return $cluster === null ? static::getSlug() : $cluster::getSlug().'/'.static::getSlug();
        }

        return static::getParentResource()::getRegisteredRoutePrefix().'/{'.static::getParentRouteParameterName().'}/'.static::getSlug();
    }

    /**
     * The prefix this resource's index route was registered under, so a nested child or a relation
     * manager registered after it follows a custom path without restating it. Relative to the
     * route group being registered, so a child inside the parent's group is not prefixed twice.
     * getRoutePrefix() until the resource registers.
     */
    public static function getRegisteredRoutePrefix(): string
    {
        $name = static::getSlug().'.index';
        $index = Arr::first(Route::getRoutes()->getRoutes(), static fn (LaravelRoute $route): bool => $route->getName() === $name);

        if ($index === null) {
            return static::getRoutePrefix();
        }

        $group = trim((string) Route::getLastGroupPrefix(), '/');

        return $group !== '' && str_starts_with($index->uri(), $group.'/') ? substr($index->uri(), strlen($group) + 1) : $index->uri();
    }

    /**
     * Every level of a chain needs its own route parameter, and a resource cannot sit above
     * itself: a repeated name would register a route the router cannot compile, and a cycle would
     * never reach a root.
     */
    private static function assertChainIsDistinct(): void
    {
        $classes = [];
        $parameters = [];

        for ($resource = static::class; $resource::isNested(); $resource = $resource::getParentResource()) {
            if (in_array($resource, $classes, true)) {
                throw new LogicException(sprintf('%s is its own ancestor: following $parentResource from it comes back to it.', static::class));
            }

            $classes[] = $resource;
            $parameter = $resource::getParentRouteParameterName();

            if (in_array($parameter, $parameters, true)) {
                throw new LogicException(sprintf('%s is nested under a chain where two levels derive the route parameter "%s". Name one inverse relationship otherwise.', static::class, $parameter));
            }

            $parameters[] = $parameter;
        }
    }

    /** Refuses at registration what would fail at the first request. */
    private static function assertNestingIsRegistrable(): void
    {
        self::assertChainIsDistinct();

        $parameter = static::getParentRouteParameterName();

        if (in_array($parameter, ['record', 'resource', 'field', 'action', 'child', 'exportAction', 'importAction'], true)) {
            throw new LogicException(sprintf('%s derives the parent route parameter "%s" from its inverse relationship, which is a name the resource routes reserve. Name the inverse relationship otherwise.', static::class, $parameter));
        }

        self::inverseRelation();

        $parentModel = static::getParentResource()::getModel();
        $relationship = static::getParentRelationshipName();

        if (! method_exists($parentModel, $relationship)) {
            throw new LogicException(sprintf('%s is nested under %s and names the parent relationship "%s", which %s does not define.', static::class, static::getParentResource(), $relationship, $parentModel));
        }

        $held = new $parentModel()->{$relationship}();

        if (! $held instanceof HasOneOrMany || $held->getForeignKeyName() !== self::inverseRelation()->getForeignKeyName()) {
            throw new LogicException(sprintf('%s creates through %s::%s(), which must be a HasMany or MorphMany whose foreign key is the inverse relationship\'s "%s", so a record cannot be created under another parent.', static::class, $parentModel, $relationship, self::inverseRelation()->getForeignKeyName()));
        }
    }

    /**
     * Registers the resource's named routes through the Route facade. Call it from a routes file
     * inside whatever middleware group should own these screens: registration must run when
     * route:cache does, which a provider boot does not. Route names are "{slug}.{name}", for
     * example "projects.edit", and the path prefix defaults to the slug. Every route carries the
     * resource class as a "resource" default, which lets the generic page classes serve any
     * resource and serializes into the route cache. "record" and "resource" are reserved parameter
     * names.
     *
     * Every mutation route is bound whether or not an action points at it, since a declared action
     * lives on a table or page the resource cannot see, except that "restore" and "forceDelete" are
     * bound only for a model that soft deletes. `except` names the ones an application draws no
     * action for and leaves unbound: "destroy", "restore" and "forceDelete".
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

        if (static::isNested()) {
            self::assertNestingIsRegistrable();
        }

        // Every route of the resource behind one viewAny gate, as v5 asks it on all four pages
        // (ADR-0155). Each handler still asks its own ability after it.
        Route::prefix($prefix ?? static::getRoutePrefix())->middleware([AuthorizeResourceAccess::class, SkipUnchangedSessionWrite::class])->group(static function () use ($slug, $index, $pages, $resource, $except): void {
            Route::get('/', $index)->name("{$slug}.index")->defaults('resource', $resource);
            Route::post('/'.Page::REACTIVE_SEGMENT, $index)->defaults('resource', $resource);
            Page::callRoute('', $index)->defaults('resource', $resource);
            Route::post('/'.Page::COLUMNS_SEGMENT.'/{'.Page::COLUMNS_TABLE.'}/{'.Page::COLUMNS_REGION.'?}', [$index, 'persistColumns'])->name("{$slug}.columns")->defaults('resource', $resource);
            Route::get('/'.Page::TAB_BADGES_SEGMENT.'/{'.Page::COLUMNS_TABLE.'}/{'.Page::COLUMNS_REGION.'?}', [$index, 'tabBadges'])->name("{$slug}.tab-badges")->defaults('resource', $resource);

            // The generic options route: a read-only GET that rebuilds the resource's schemas per
            // request and serves an async select's search results as pairs. Registered before
            // {record}/edit so the literal segment wins.
            Route::get('/options/{field}/{record?}', SelectOptionsController::class)->name("{$slug}.options")->defaults('resource', $resource);

            // A select's create-option submit, beside its search: createOptionUsing(), or a
            // relationship select's default create. The controller answers Precognition itself.
            // The same POST also answers an item select's search, which the controller sends on.
            Route::post('/options/{field}/{record?}', CreateOptionController::class)->name("{$slug}.create-option")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);

            // An export action's submit, by the action's key: the list table's own route, so it
            // exports what that table draws.
            Route::post('/export/{action}', [$index, 'export'])->name("{$slug}.export")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);

            // An import action's three routes, by the action's key: its submit, its file and its
            // example file. A nested resource has none: an importer resolves and writes rows with
            // no parent to scope it, so it could update a child of another parent.
            if (! static::isNested()) {
                Route::post('/import/{action}', [$index, 'import'])->name("{$slug}.import")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
                Route::post('/import/{action}/upload', [$index, 'importUpload'])->name("{$slug}.import-upload")->defaults('resource', $resource);
                Route::get('/import/{action}/example', [$index, 'importExample'])->name("{$slug}.import-example")->defaults('resource', $resource);
            }

            // Every page GET gets its re-evaluation POST beside it, for the reason Page::route()
            // states: a page and the endpoint that rebuilds its content must not be protectable
            // apart, and here the surrounding group applies middleware to both. A page with no
            // form still needs one, since the list's row actions and the view page's header
            // actions open modals that re-evaluate through it. The index twin is above, the view
            // twin beside its GET below.
            if (isset($pages['create'])) {
                Route::get('/create', $pages['create'])->name("{$slug}.create")->defaults('resource', $resource);
                Route::post('/create/'.Page::REACTIVE_SEGMENT, $pages['create'])->defaults('resource', $resource);
                Page::callRoute('/create', $pages['create'])->defaults('resource', $resource);
                Route::post('/', [$pages['create'], 'store'])->name("{$slug}.store")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
            }

            if (isset($pages['edit'])) {
                Route::get('/{record}/edit', $pages['edit'])->name("{$slug}.edit")->defaults('resource', $resource);
                Route::post('/{record}/edit/'.Page::REACTIVE_SEGMENT, $pages['edit'])->defaults('resource', $resource);
                Page::callRoute('/{record}/edit', $pages['edit'])->defaults('resource', $resource);
                Route::put('/{record}', [$pages['edit'], 'update'])->name("{$slug}.update")->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
                if (! in_array('destroy', $except, true)) {
                    Route::delete('/{record}', [$pages['edit'], 'destroy'])->name("{$slug}.destroy")->defaults('resource', $resource);
                }

                // The soft-delete family's endpoints ride the edit page beside destroy(): each is
                // a mutation on one resolved record with no page of its own.
                //
                // Bound only when the model soft deletes, as a relation manager binds its own: the
                // question is read when the routes file runs, so route:cache bakes the answer in.
                // On a model that does not, a request to either url finds no route and answers 404.
                //
                // Their paths are literal segments under {record}, placed before the bare-{record}
                // view route so it cannot swallow them.
                if (SoftDeleteState::usesSoftDeletes($resource::getModel())) {
                    if (! in_array('restore', $except, true)) {
                        Route::put('/{record}/restore', [$pages['edit'], 'restore'])->name("{$slug}.restore")->defaults('resource', $resource);
                    }

                    if (! in_array('forceDelete', $except, true)) {
                        Route::delete('/{record}/force', [$pages['edit'], 'forceDestroy'])->name("{$slug}.forceDelete")->defaults('resource', $resource);
                    }
                }
            }

            // A related records page sits under the record at its manager's slug, where the
            // manager's own routes are.
            foreach ($pages as $name => $page) {
                if (is_subclass_of($page, ManageRelatedRecords::class)) {
                    $segment = $page::getRelativeRouteSegment();

                    Route::get("/{record}/{$segment}", $page)->name("{$slug}.{$name}")->defaults('resource', $resource);
                    Route::post("/{record}/{$segment}/".Page::REACTIVE_SEGMENT, $page)->defaults('resource', $resource);
                    Page::callRoute("/{record}/{$segment}", $page)->defaults('resource', $resource);
                    // v5's own form of the page owns its form, so it answers that form's async selects itself.
                    Route::match(['GET', 'POST'], "/{record}/{$segment}/".Page::OPTIONS_SEGMENT.'/{'.Page::OPTIONS_FIELD.'}/{'.Page::OPTIONS_REGION.'?}', [$page, 'searchOptions'])->defaults('resource', $resource);
                }
            }

            // Registered last: its path is a bare {record}, so it would otherwise swallow the
            // literal segments above, /create resolving as a record keyed "create" and
            // /options/{field} never reached.
            if (isset($pages['view'])) {
                Route::get('/{record}', $pages['view'])->name("{$slug}.view")->defaults('resource', $resource);
                Route::post('/{record}/'.Page::REACTIVE_SEGMENT, $pages['view'])->defaults('resource', $resource);
                Page::callRoute('/{record}', $pages['view'])->defaults('resource', $resource);
            }
        });

        if (isset($pages['create'])) {
            RouteShadowing::assertFree('POST', ($prefix ?? static::getRoutePrefix()).'/', static::class, $resource);
        }
    }

    /**
     * A page URL by name, relative like every URL the wire carries. With no name it is v5's
     * `getIndexUrl()`: a nested resource's index is its parent's relation surface, where an own
     * `'index'` is the child's list route.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function getUrl(?string $page = null, array $parameters = []): string
    {
        if ($page === null) {
            return static::getIndexUrl($parameters);
        }

        // Validated against the pages this resource declares, so a suppressed page fails here with
        // the known list rather than as a RouteNotFoundException in route().
        $pages = array_keys(static::getPages());

        if (! in_array($page, $pages, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown resource page "%s"; known pages are "%s".',
                $page,
                implode('", "', $pages),
            ));
        }

        return static::routeUrl($page, $parameters);
    }

    /**
     * v5's `getIndexUrl()` (`CanGenerateUrls.php`): a nested resource's index is the parent's relation
     * surface, the page `getParentPageName()` names, else the parent's view page and then its edit
     * page naming the relation, then the parent's index; with none of them, the child's own list.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function getIndexUrl(array $parameters = []): string
    {
        if (! static::isNested()) {
            return static::getUrl('index', $parameters);
        }

        $parent = static::getParentResource();
        $name = static::getParentRouteParameterName();
        $record = $parameters[$name] ?? self::requireParentRecord('build the index url');
        unset($parameters[$name]);
        $page = static::getParentPageName();

        if ($page !== null && $parent::hasPage($page)) {
            return $parent::getUrl($page, [...$parameters, 'record' => $record]);
        }

        foreach (['view', 'edit'] as $fallback) {
            if ($parent::hasPage($fallback)) {
                return $parent::getUrl($fallback, ['relation' => static::getParentRelationshipName(), ...$parameters, 'record' => $record]);
            }
        }

        return $parent::hasPage('index') ? $parent::getUrl('index', $parameters) : static::getUrl('index', [...$parameters, $name => $record]);
    }

    /** v5's `ParentResourceRegistration::page()`: the parent's page that stands for this resource's list. */
    public static function getParentPageName(): ?string
    {
        return static::$parentPage;
    }

    /**
     * Where a link to one record goes, as v5 picks it: the view page when the reader may view the
     * record, else the edit page when they may update it, else nowhere. Each page asks the same
     * check when it opens, so a link never leads to a 403.
     */
    public static function getRecordPageUrl(Model $record): ?string
    {
        return match (true) {
            static::hasPage('view') && PolicyCheck::allows('view', $record) => static::getUrl('view', ['record' => $record]),
            static::hasPage('edit') && static::canWrite('update', $record) => static::getUrl('edit', ['record' => $record]),
            default => null,
        };
    }

    /**
     * The query a {record} route parameter resolves against: the list table's own query, scopes
     * and all, read as a lookup by key (`isResolvingRecord` true), so a row the list leaves out is
     * not one a reader can open, update or delete by guessing its id. The table carries its own
     * query, so binding uses it as a membership test: the model's own query, limited to the keys
     * the table's query selects, so nothing the table selects, joins or groups reaches the record
     * that is bound. A table fed by `records()` has no query and binds through the model. Filters,
     * search and sort are the reader's browsing and are not part of it. This is v5's
     * `getRecordRouteBindingEloquentQuery()` under a shorter name.
     *
     * Soft deletes are the motivating override and are opt-in, as in v5:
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
     * before they write, and the create and edit pages before they draw, with v5's ability names: `create`, `update`, `delete`, `restore`,
     * `forceDelete`. `$record` is the resolved row, null for `create`. The model's policy answers
     * when it declares the method; with no policy, or no such method, nothing is asked, as in v5.
     * Override to answer differently, or to opt a resource out with an empty body.
     */
    public static function authorizeMutation(string $ability, ?Model $record = null): void
    {
        PolicyCheck::authorize($ability, $record ?? static::getModel());
    }

    /**
     * What every write handler calls. A nested resource's writes ask the parent's `update` first,
     * the owner first rule a relation manager's writes follow, through the parent resource's own
     * hook so an opt out there holds here, and then the child's own hook. The parent's ask sits
     * outside authorizeMutation() so a child overriding that hook cannot drop it. Outside a route
     * naming the parent, a record's own parent answers, as its urls are built.
     */
    public static function authorizeWrite(string $ability, ?Model $record = null): void
    {
        if (static::isNested()) {
            $parent = static::getParentRecord() ?? $record?->getRelationValue(static::getInverseRelationshipName());

            self::authorizeParentUpdate($parent instanceof Model ? $parent : self::requireParentRecord('write'));
        }

        static::authorizeMutation($ability, $record);
    }

    /**
     * The parent's `update`, asked once for a request and reader and parent record, however many
     * rows and presets ask it; a refusal is kept and thrown again. Per parent resource class, as the
     * parent memo is, so a hook override on one level never answers for another.
     */
    private static function authorizeParentUpdate(Model $parent): void
    {
        $request = request();
        $user = Auth::user();
        $class = static::getParentResource();

        self::$parentUpdateAnswers ??= new WeakMap;
        $held = self::$parentUpdateAnswers[$request] ?? [];
        $answer = $held[$class] ?? null;

        if ($answer === null || $answer[0] !== $user || $answer[1] !== $parent) {
            try {
                $class::authorizeMutation('update', $parent);
                $answer = [$user, $parent, null];
            } catch (AuthorizationException $refusal) {
                $answer = [$user, $parent, $refusal];
            }

            $held[$class] = $answer;
            self::$parentUpdateAnswers[$request] = $held;
        }

        if ($answer[2] !== null) {
            throw $answer[2];
        }
    }

    /**
     * Whether authorizeWrite() lets the reader through, so an action Oriel builds is drawn only
     * where its route would accept it.
     */
    public static function canWrite(string $ability, ?Model $record = null): bool
    {
        try {
            static::authorizeWrite($ability, $record);
        } catch (AuthorizationException) {
            return false;
        }

        return true;
    }

    /**
     * A resolved record must sit under the parent the route names. The scoped table already makes
     * it so; this holds when an application overrides resolveRecord() and drops the scope.
     */
    public static function assertWithinParent(Model $record): void
    {
        if (! static::isNested()) {
            return;
        }

        $parent = self::requireParentRecord('resolve a record');
        $inverse = self::inverseRelation();

        $key = static fn (mixed $value): string => is_scalar($value) ? (string) $value : '';

        $within = $key($record->getAttribute($inverse->getForeignKeyName())) === $key($parent->getAttribute($inverse instanceof MorphTo ? $parent->getKeyName() : $inverse->getOwnerKeyName()))
            && (! $inverse instanceof MorphTo || $record->getAttribute($inverse->getMorphType()) === $parent->getMorphClass());

        abort_unless($within, 404);
    }

    /**
     * The mutation hooks, overridable statics around the default store and update handlers.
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
        if (! static::isNested()) {
            return static::getModel()::query()->create($data);
        }

        // Through the parent's own relation, which sets the foreign key after it fills the model,
        // so a client supplied one cannot place the record under another parent.
        $parent = self::requireParentRecord('create a record');

        return $parent->{static::getParentRelationshipName()}()->create($data);
    }

    /**
     * The attributes that place a record under its parent: the inverse relation's foreign key, and
     * its type column when it is a MorphTo. A write drops them from the data it is given.
     *
     * @return list<string>
     */
    private static function inverseKeys(): array
    {
        $inverse = self::inverseRelation();

        return $inverse instanceof MorphTo
            ? [$inverse->getForeignKeyName(), $inverse->getMorphType()]
            : [$inverse->getForeignKeyName()];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update(static::isNested() ? Arr::except($data, self::inverseKeys()) : $data);

        return $record;
    }
}
