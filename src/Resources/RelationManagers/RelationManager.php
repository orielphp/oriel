<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\RelationManagers;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Http\SkipUnchangedSessionWrite;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\AuthorizeResourceAccess;
use Oriel\Oriel\Resources\OmittedRoutes;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ManageRelatedRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Routing\RouteShadowing;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\ImportAction;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Contracts\CanSaveThroughRelationship;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\LikeTerm;
use Oriel\Oriel\Schema\Support\OptionSearch;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use Oriel\Oriel\Schema\Support\SoftDeleteState;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A relation manager: the child records of one parent record, as a Table with its own state and
 * its own mutation endpoints.
 *
 * There is no warm component to hold state across requests, so a set of parent-scoped routes
 * plus the table's own query string identity carry it. The anatomy is the static $relationship,
 * table(), an optional form() and the supported relationship types.
 *
 * It earns a class because it owns a security boundary: every child is resolved through its
 * parent's own relation, so a child id belonging to a different parent is a 404 by construction
 * rather than by an app remembering to scope its query.
 *
 * Placement is the author's: getTable() returns an ordinary Table the author puts anywhere in
 * content(), a Section or a Tab included. There is no auto-placement and no nested-table node.
 *
 * The class is addressed as a type and never held as an object, which is why `chrome()` is static.
 */
/**
 * @phpstan-consistent-constructor
 */
abstract class RelationManager
{
    use ResolvesChrome;

    /** The mutation routes routes() can leave unbound. */
    public const array OPTIONAL_ROUTES = ['store', 'update', 'destroy', 'bulkDestroy', 'restore', 'forceDelete', 'bulkRestore', 'bulkForceDelete', 'attach', 'detach', 'bulkDetach', 'attachable', 'associate', 'dissociate', 'bulkDissociate', 'associatable'];

    /**
     * v5's lazy loaded manager (`CanBeLazyLoaded`): the table paints without its rows and fetches
     * them when it scrolls into view, through the table's deferLoading(whenVisible: true). Null is
     * v5's default, lazy (ADR-0163); false draws the rows with the page.
     */
    protected static ?bool $isLazyLoaded = null;

    /**
     * The parent's relationship method name. A relation manager without one cannot resolve
     * anything.
     */
    protected static string $relationship;

    /**
     * The FormRequest classes guarding the mutation routes, the Resource's convention. Required at
     * registration.
     */
    protected static ?string $storeRequest = null;

    protected static ?string $updateRequest = null;

    /**
     * The FormRequest guarding the pivot fields an attach modal submits. Optional, unlike
     * $storeRequest and $updateRequest: `recordId` is core's own envelope field, validated inline
     * beside the bulk envelope's `mode`, and an attach with no pivot data has no author fields to
     * validate. Declaring pivot fields without it is refused at construction, so pivot data cannot
     * silently vanish.
     */
    protected static ?string $attachRequest = null;

    /**
     * Whether the same related record may be attached more than once. Turning it on changes row
     * identity: a row is then a pivot row, keyed by the pivot's own key.
     */
    protected static bool $allowsDuplicates = false;

    /**
     * The attribute whose value labels a record in the attach or associate picker. Required before
     * either picker can render, since Oriel has no record-title concept to fall back on.
     */
    protected static ?string $recordTitleAttribute = null;

    /**
     * Deprecated: declare $modelLabel, which every noun the manager draws reads; this one only
     * falls back.
     */
    protected static ?string $recordLabel = null;

    /**
     * Declared or derived from the relationship name, it is always the table's heading, as in v5.
     */
    protected static ?string $title = null;

    /** v5's `$icon`, `$iconPosition`, `$badge`, `$badgeColor` and `$badgeTooltip`: what the manager's tab draws (`getTabComponent()`). */
    protected static ?string $icon = null;

    /** @var class-string<resource>|null */
    protected static ?string $relatedResource = null;

    protected static IconPosition|string $iconPosition = IconPosition::Before;

    protected static ?string $badge = null;

    protected static ?string $badgeColor = null;

    protected static ?string $badgeTooltip = null;

    /** v5's: the tab's badge is computed and sent after the page, by the deferred follow-up. */
    protected static bool $isBadgeLazyLoaded = false;

    /** The related model's singular noun, as `Resource::$modelLabel` is to a resource. */
    protected static ?string $modelLabel = null;

    /**
     * The table's plural noun. Declared (with or without the singular), the empty state and the
     * bulk notifications name the rows by it instead of by "records".
     */
    protected static ?string $pluralModelLabel = null;

    /**
     * Whether the picker's options ride the attach or associate modal rather than arriving from the
     * options route. The picker is built by the manager, which knows the relationship, the route
     * and the scope, so the lever lives here.
     */
    protected static bool $preloadRecordSelect = false;

    /**
     * A class with a static `configure(Table $table): Table`, usually the related resource's table.
     * When set, the attach and associate pickers are a modal table select over it, as v5's
     * `AttachAction::tableSelect()`, narrowed to what may be attached.
     *
     * @var class-string|null
     */
    protected static ?string $recordSelectTable = null;

    /**
     * The columns the picker's search ORs across. Null takes `$recordTitleAttribute`, v5's own
     * `??=` fallback.
     *
     * @var list<string>|null
     */
    protected static ?array $recordSelectSearchColumns = null;

    /**
     * The shared read only switch. On, every write route answers 403 after the parent resolves, the
     * action factories return hidden, unauthorized actions and the table draws no reorder. An action the author
     * builds by hand is refused on click, not hidden, and the export route stays open as a read.
     * The page decides, through `getTable($parent, readOnly: true)` or
     * `ViewRecord::relationTable()`, which take the reorder away and hide the factories' write
     * actions but refuse nothing, since the write routes are shared with the edit page and cannot
     * tell which page asked.
     */
    protected static bool $readOnly = false;

    /**
     * The opt-in for a custom page that hosts this manager writable. The write routes name no page,
     * so they refuse unless the resource declares an edit page or a related records page naming
     * this manager (v5 reads the page from its Livewire snapshot and makes a manager on a view page
     * read only). A manager drawn on any other page of a resource with neither sets this.
     */
    protected static bool $writableOnAnyPage = false;

    /** True while getTable(readOnly: true) runs table(), so the write factories hide, as on v5's view page. */
    private static bool $drawingReadOnly = false;

    /** The presets v5's manager denies on a read only page (`RelationManager::getDefaultActionAuthorizationResponse()`). */
    private const array READ_ONLY_PRESETS = [CreateAction::class, EditAction::class, DeleteAction::class, DeleteBulkAction::class, ForceDeleteAction::class, ForceDeleteBulkAction::class, RestoreAction::class, RestoreBulkAction::class, ReplicateAction::class, ImportAction::class];

    /**
     * Whether the picker's search folds case. Null follows v5's default, folding on PostgreSQL,
     * whose LIKE is case sensitive, and not elsewhere.
     */
    protected static ?bool $forceSearchCaseInsensitive = null;

    /** @var Model|Closure(): Model|null */
    private Model|Closure|null $owner = null;

    /**
     * The manager as the owner's own instance, so table() and form() can read the owner through
     * getOwnerRecord(). A Closure defers resolving the owner until something asks.
     *
     * @param  Model|Closure(): Model|null  $owner
     */
    protected static function forOwner(Model|Closure|null $owner): static
    {
        $manager = new static;
        $manager->owner = $owner;

        return $manager;
    }

    /**
     * The manager bound to one owner, so its URLs and action factories stop taking
     * `($resource, $parent)`. The resource defaults to the one the manager's routes registered
     * under.
     *
     * @param  class-string<resource>|null  $resource
     */
    public static function for(Model $owner, ?string $resource = null): OwnedRelationManager
    {
        return new OwnedRelationManager(static::class, $owner, $resource ?? static::routedResource() ?? throw new LogicException(sprintf(
            '%s has no routes to bind an owner to. Register %s::routes($resource) first, or pass the resource to for().',
            static::class,
            static::class,
        )));
    }

    /**
     * The record this manager hangs from. Set on every instance Oriel builds. The static mutate
     * hooks cannot read it, as they have no instance: they are static so an override keeps working,
     * and `handleRecordCreation()` receives the owner itself.
     */
    public function getOwnerRecord(): Model
    {
        $owner = $this->owner instanceof Closure ? ($this->owner)() : $this->owner;

        return $this->owner = $owner ?? throw new LogicException(sprintf(
            '%s was built with no owner record. Build it through %s::getTable($owner) or ::relationshipForm(owner: $owner) rather than `new`.',
            static::class,
            static::class,
        ));
    }

    private static ?Model $writingOwner = null;

    /**
     * The owner of the write in flight, for the static hooks that have no instance:
     * `mutateFormDataBeforeCreate()`, `mutateFormDataBeforeSave()` and `handleRecordUpdate()`.
     * Set by the store and update routes around those hooks and cleared when they finish, so it is
     * never readable between requests.
     */
    public static function writeOwner(): Model
    {
        return self::$writingOwner ?? throw new LogicException(sprintf(
            '%s::writeOwner() is only readable while a request is writing, inside a static hook of the store or update route. Read getOwnerRecord() from table() or form() instead.',
            static::class,
        ));
    }

    /**
     * Runs a write with the owner readable through writeOwner(), restoring the previous scope
     * whether the write returns or throws.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $write
     * @return TReturn
     */
    public static function withOwner(Model $owner, Closure $write): mixed
    {
        $previous = self::$writingOwner;
        self::$writingOwner = $owner;

        try {
            return $write();
        } finally {
            self::$writingOwner = $previous;
        }
    }

    /**
     * The child table. Receives a Table already scoped, identified, and named. A manager naming a
     * `$relatedResource` may leave it out: the resource's table() draws, over the manager's own
     * relation query, which its `query()` must not replace (v5 applies `configureTable()`, and
     * never the resource's `getEloquentQuery()`).
     */
    public function table(Table $table): Table
    {
        $resource = static::getRelatedResource() ?? throw new LogicException(sprintf('%s must declare table(), or name a $relatedResource that does.', static::class));
        $query = $table->getQuery();

        return $resource::table($table)->query($query ?? throw new LogicException('A relation manager table has no query.'));
    }

    /**
     * v5's `$relatedResource`: the resource whose form(), infolist(), table() and labels this manager
     * draws, so its `$relationship` may be left out too, read from the resource's parent relationship.
     * A manager's own table(), form() and infolist() override the resource's. The manager's rows
     * keep its own modal actions, where v5 links to the resource's pages.
     *
     * @return class-string<resource>|null
     */
    public static function getRelatedResource(): ?string
    {
        return static::$relatedResource;
    }

    /**
     * The entries viewAction() shows, v5's infolist(). Empty by default.
     */
    public function infolist(Infolist $infolist): Infolist
    {
        $resource = static::getRelatedResource();

        return $resource === null ? $infolist : $resource::infolist($infolist);
    }

    /**
     * The child form, used by the create and edit modal actions. Optional, as in v5: a manager
     * whose rows are edited some other way returns the builder untouched.
     */
    /**
     * v5's tabs above the manager's table (`HasTabs::getTabs()`), keyed by the URL value, a null key
     * the unscoped tab. Read with the owner, as table() is (ADR-0162).
     *
     * @return array<string|int, Tab>
     */
    public function getTabs(): array
    {
        return [];
    }

    /** v5's default tab; the first key, as v5's. */
    public function getDefaultActiveTab(): string|int|null
    {
        return array_key_first($this->getTabs());
    }

    public function form(Form $form): Form
    {
        $resource = static::getRelatedResource();

        return $resource === null ? $form : $resource::form($form);
    }

    /**
     * The manager's form(), built only to save through its relation containers, so its url is never
     * rendered. Built for the operation the route performs, as in v5; otherwise a container shown
     * only on create or on edit would be hidden when its route saved, and written nowhere.
     */
    public static function relationshipForm(?Operation $operation = null, Model|Closure|null $owner = null): Form
    {
        return static::forOwner($owner)->form(Form::make('/')->operation($operation));
    }

    /**
     * A modal posting to a manager's store or update route has its relation fields saved through
     * form() alone, and to any other of its routes not at all, so such a field would be validated
     * and then written nowhere while the reader is told it saved. Refused while the modal builds.
     * A url no manager's route answers is the application's own, which saves through the
     * app-called seam.
     *
     * @param  list<string>  $drawn  the relation fields the modal draws, by full name
     * @param  list<CanSaveThroughRelationship>  $fields  the modal's relationship fields
     * @param  list<string>  $repeaters  the modal's relationship repeaters, by name
     */
    public static function refuseRelationFieldsItCannotSave(string $url, string $method, array $drawn, array $fields = [], array $repeaters = []): void
    {
        if ($drawn === [] && $fields === [] && $repeaters === []) {
            return;
        }

        [$manager, $write, $resource, $ownerKey] = self::managerWrite($url, $method) ?? [null, null, null, null];

        if ($manager === null) {
            return;
        }

        $owner = is_string($resource) && is_subclass_of($resource, Resource::class) && is_string($ownerKey)
            ? static fn (): Model => $resource::resolveRecord($ownerKey)
            : null;

        // A field that saves through its own relation is saved only when form() declares it too.
        $related = is_string($resource) && is_subclass_of($resource, Resource::class)
            ? new ($resource::getModel())()->{$manager::getRelationshipName()}()->getRelated()::class
            : null;

        foreach ($related === null ? [] : $fields as $field) {
            $field->resolveUsingModel($related);

            if ($field->savesThroughRelationship()) {
                $drawn[] = $field->getName();
            }
        }

        $operation = match ($write) {
            'store' => Operation::Create,
            'update' => Operation::Edit,
            default => null,
        };
        // withoutRelationships() drops exactly the names form() saves through a relation, a
        // relationship repeater's among them.
        $savedRepeaters = $operation === null || $related === null || $repeaters === [] ? [] : array_keys(array_diff_key(
            array_flip($repeaters),
            $manager::relationshipForm($operation, $owner)->model($related)->withoutRelationships(array_flip($repeaters)),
        ));

        $saved = $operation === null ? [] : [
            ...$manager::relationshipForm($operation, $owner)->relationshipFieldNamesUnderOperation(),
            ...($related === null ? [] : $manager::relationshipForm($operation, $owner)->model($related)->relationshipSyncFieldNames()),
            ...$savedRepeaters,
        ];
        $undeclared = array_values(array_diff([...$drawn, ...$repeaters], $saved));

        if ($undeclared === []) {
            return;
        }

        throw new LogicException(sprintf(
            "This modal posts %s to %s's %s route, which does not save it, so it would be written nowhere. The store and update routes save the relation fields %s::form() declares; declare it there, or post the modal to your own route and save it with Form::saveRelationships().",
            implode(', ', $undeclared),
            class_basename($manager),
            $write,
            class_basename($manager),
        ));
    }

    /** The operation a modal posting here is validated under, so it is drawn under the same one. */
    public static function operationForWrite(string $url, string $method): ?Operation
    {
        return match (self::managerWrite($url, $method)[1] ?? null) {
            'store' => Operation::Create,
            'update' => Operation::Edit,
            default => null,
        };
    }

    /** @return array{class-string<self>, string, mixed, mixed}|null the manager whose route answers, its handler, its resource and the owner's route key */
    private static function managerWrite(string $url, string $method): ?array
    {
        try {
            $route = Route::getRoutes()->match(Request::create($url, strtoupper($method)));
        } catch (HttpException) {
            return null;
        }

        $manager = $route->defaults['relationManager'] ?? null;

        return is_string($manager) && is_subclass_of($manager, self::class) ? [$manager, $route->getActionMethod(), $route->defaults['resource'] ?? null, $route->parameter('record')] : null;
    }

    public static function getRelationshipName(): string
    {
        if ((! isset(static::$relationship) || static::$relationship === '') && static::getRelatedResource() !== null) {
            return static::getRelatedResource()::getParentRelationshipName();
        }

        if (! isset(static::$relationship) || static::$relationship === '') {
            throw new RuntimeException(sprintf(
                '%s must declare a $relationship naming the parent method it manages.',
                static::class,
            ));
        }

        return static::$relationship;
    }

    /**
     * The query string identity of this manager's table, as in v5, so two managers on one page
     * never collide. It is the slug rather than the class basename: it is unique per parent and
     * already a valid region name.
     */
    public static function getQueryStringIdentifier(): string
    {
        return static::getSlug();
    }

    /** The URL segment this manager's routes sit under. */
    public static function getSlug(): string
    {
        return Str::kebab(static::getRelationshipName());
    }

    /**
     * The parent's relation instance, with the type refusal. HasMany, MorphMany and BelongsToMany
     * are accepted; MorphToMany extends BelongsToMany, and Eloquent's own attach() and detach()
     * set the morph type, so nothing branches on it.
     *
     * HasManyThrough and HasOneThrough are accepted as in v5 (ADR-0162): created with a plain save,
     * as v5's CreateAction does, offered neither attach nor associate, and every write checked to
     * leave the record reachable through the owner (assertReachableThroughOwner()).
     *
     * An unsupported relationship is refused at construction with the supported list named, rather
     * than failing as a TypeError at click time.
     *
     * @return HasMany<Model, Model>|MorphMany<Model, Model>|BelongsToMany<Model, Model>|HasOneOrManyThrough<Model, Model, Model, mixed>
     */
    public static function getRelationship(Model $parent): HasMany|MorphMany|BelongsToMany|HasOneOrManyThrough
    {
        $name = static::getRelationshipName();

        if (! method_exists($parent, $name)) {
            throw new InvalidArgumentException(sprintf(
                'The relation manager %s names the relationship "%s", which %s does not define.',
                static::class,
                $name,
                $parent::class,
            ));
        }

        $relation = $parent->{$name}();

        if (! $relation instanceof HasMany && ! $relation instanceof MorphMany && ! $relation instanceof BelongsToMany && ! $relation instanceof HasOneOrManyThrough) {
            throw new InvalidArgumentException(sprintf(
                'The relation manager %s manages "%s", which is a %s. A relation manager manages HasMany, MorphMany, BelongsToMany, MorphToMany, HasManyThrough and HasOneThrough.',
                static::class,
                $name,
                $relation instanceof Relation ? class_basename($relation) : get_debug_type($relation),
            ));
        }

        return $relation;
    }

    /**
     * The pivot relation, for the paths that exist only for one. Refusing here rather than
     * type-erroring later makes an attach action on a HasMany manager a construction-time message.
     *
     * @return BelongsToMany<Model, Model>
     */
    public static function getPivotRelationship(Model $parent, string $capability): BelongsToMany
    {
        $relation = self::throughRefuses($parent, $capability);

        if (! $relation instanceof BelongsToMany) {
            throw new InvalidArgumentException(sprintf(
                '%s manages "%s", a %s, so it has no pivot row to write: %s is available on BelongsToMany and MorphToMany only. Use %s instead.',
                static::class,
                static::getRelationshipName(),
                class_basename($relation),
                $capability,
                $capability === 'attachAction()' ? 'a create action, or associateAction() to link an existing record' : 'a delete action, or dissociateAction() to unlink one',
            ));
        }

        return $relation;
    }

    /**
     * The inverse (HasMany, MorphMany) twin of the guard above, for the associate family. v5
     * reaches the same refusal.
     *
     * @return HasMany<Model, Model>|MorphMany<Model, Model>
     */
    public static function getForeignKeyRelationship(Model $parent, string $capability): HasMany|MorphMany
    {
        $relation = self::throughRefuses($parent, $capability);

        if (! $relation instanceof HasMany && ! $relation instanceof MorphMany) {
            throw new InvalidArgumentException(sprintf(
                '%s manages "%s", a %s, so its rows are pivot rows rather than child records carrying a foreign key: %s is available on HasMany and MorphMany only. Use %s instead.',
                static::class,
                static::getRelationshipName(),
                class_basename($relation),
                $capability,
                $capability === 'associateAction()' ? 'attachAction()' : 'detachAction()',
            ));
        }

        return $relation;
    }

    /**
     * The guard both families above share: a through relationship has no pivot row and no foreign
     * key of the owner on its records, so neither family can link one. v5 offers neither either.
     *
     * @return HasMany<Model, Model>|MorphMany<Model, Model>|BelongsToMany<Model, Model>
     */
    private static function throughRefuses(Model $parent, string $capability): HasMany|MorphMany|BelongsToMany
    {
        $relation = static::getRelationship($parent);

        if ($relation instanceof HasOneOrManyThrough) {
            throw new InvalidArgumentException(sprintf(
                '%s manages "%s", a %s, whose records reach the owner through an intermediate model: %s cannot link one. Use createAction() with the intermediate key in form() instead.',
                static::class,
                static::getRelationshipName(),
                class_basename($relation),
                $capability,
            ));
        }

        return $relation;
    }

    /**
     * Whether the same related record may appear more than once. The flag sits here rather than on
     * the Table, which owns a Builder and cannot answer it. The manager configures the Table's row
     * identity from here.
     */
    public static function allowsDuplicates(): bool
    {
        return static::$allowsDuplicates;
    }

    /**
     * The one place the child table is built, actions included, as table() declares them (v5's
     * shape, ADR-0123 amendment 2026-12-02). A page render and every server check (the write and
     * prefill routes, the options searches, the call route and the mount pass) read this table, so
     * they cannot drift. The Table arrives scoped to the parent's own relation,
     * carrying its query string identity, and unable to see a sibling parent's rows, because the
     * query is the relation.
     */
    public static function getTable(Model $parent, bool $readOnly = false): Table
    {
        $relation = static::getRelationship($parent);

        $table = Table::make(static::getSlug())
            ->drawnForRelationManager(static::class)
            ->queryStringIdentifier(static::getQueryStringIdentifier())
            ->query(
                match (true) {
                    $relation instanceof BelongsToMany => static::pivotQuery($relation),
                    // The join to the intermediate table would otherwise overwrite the record's own
                    // key with the intermediate's, as v5's getRelationshipQuery() guards.
                    $relation instanceof HasOneOrManyThrough => $relation->getQuery()->select($relation->getRelated()->getTable().'.*'),
                    default => $relation->getQuery(),
                },
            );

        if ($relation instanceof BelongsToMany && static::allowsDuplicates()) {
            // A row is a pivot row here, so its identity is the pivot's own key. The display path
            // reads the hydrated pivot; the query column and its alias are what the select below
            // produced.
            $pivotKey = static::pivotKeyName($relation);

            $table->recordKey(
                $relation->getPivotAccessor().'.'.$pivotKey,
                static::qualifiedPivotColumn($relation, $pivotKey),
                'pivot_'.$pivotKey,
            );
        }

        if ($relation instanceof BelongsToMany) {
            // Unconditional, because whether the sequence is a pivot column depends on the column
            // name the subclass's table() picks after this runs. The key column forks as in v5:
            // the pivot's own key under duplicates, the related key otherwise, the same fork
            // recordKey() makes above.
            $table->reorderPivot(
                fn (): QueryBuilder => $relation->newPivotQuery(),
                $relation->getPivotAccessor(),
                static::allowsDuplicates() ? static::pivotKeyName($relation) : $relation->getRelatedPivotKeyName(),
                static::pivotColumns($relation),
            );
        }

        $table->heading(static::getTitle());

        self::$drawingReadOnly = $readOnly;

        try {
            $manager = static::forOwner($parent);
            $tabs = $manager->getTabs();

            if ($tabs !== []) {
                $table->tabs($tabs)->defaultTab($manager->getDefaultActiveTab());
            }

            // As v5's makeTable(), before the manager's own table(): a row is titled by the title attribute, else the model label.
            $table->modelLabel(static::getModelLabel())->pluralModelLabel(static::getPluralModelLabel());

            if (static::$recordTitleAttribute !== null && static::$recordTitleAttribute !== '') {
                $table->recordTitleAttribute(static::$recordTitleAttribute);
            }

            $table = $manager->table($table)->defaultRecordAction()->columnPreferenceOwner(static::class);
            self::gatePresetActions($table, $parent, $readOnly);
            self::linkRelatedResourcePages($table, $parent);
        } finally {
            self::$drawingReadOnly = false;
        }

        if ($readOnly || static::isReadOnly()) {
            $table->withoutReorder();
        }

        // A table() that declared its own deferral keeps it, a closure answering false included; a bare deferLoading(false) reads as no declaration, so lazy loading wins there.
        if (static::isLazyLoaded() && ! $table->declaresLoadingDeferral()) {
            $table->deferLoading(whenVisible: true);
        }

        $resource = static::routedResource();

        if ($resource === null) {
            return $table;
        }

        if ($table->hasLazyLoadedTabBadges()) {
            $table->tabBadgesUrl(self::ownerRouteUrl($resource, 'tabBadges', $parent));
        }

        return $table->prepareAsyncOptionUrls(static fn (string $field): string => self::ownerRouteUrl($resource, 'options', $parent, ['field' => $field]));
    }

    /**
     * The resource this manager's options route was registered under, read from the route
     * collection so a cached route file answers as a fresh boot does. The first registration wins.
     *
     * @return class-string<resource>|null
     */
    protected static function routedResource(): ?string
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (($route->defaults['relationManager'] ?? null) !== static::class || ! str_ends_with((string) $route->getName(), '.options')) {
                continue;
            }

            $resource = $route->defaults['resource'] ?? null;

            return is_string($resource) && is_subclass_of($resource, Resource::class) ? $resource : null;
        }

        return null;
    }

    /**
     * The search behind the manager's options route. A row action declared in table() answers as
     * a resource's row action does, visibility gate and all; otherwise the manager's form()
     * answers, under Edit against a `row` resolved through the parent, else under Create, then the
     * table's filters. Null when nothing carries the field, so the route 404s.
     *
     * @return list<array{value: mixed, label: mixed}>|array{table: array<string, mixed>}|null
     */
    public static function searchOptions(Model $parent, string $field, string $search, ?string $rowAction = null, ?string $row = null, ?FormState $state = null, bool $labels = false): ?array
    {
        $table = static::getTable($parent);

        if ($rowAction !== null && $table->declaresRecordAction($rowAction)) {
            return $table->searchRowOptions($rowAction, $row, $field, $search, $state, $labels);
        }

        $child = $row === null ? null : static::resolveRecord($parent, $row);
        $operation = $child === null ? Operation::Create : Operation::Edit;

        $form = static::relationshipForm($operation, $parent);
        $form->model(static::getRelationship($parent)->getRelated()::class);
        $form->record($child);
        if ($state === null) {
            $form->applyReactiveContext(ReactiveContext::recordOnly($child, $operation, static::getRelationship($parent)->getRelated()::class));
        } else {
            $form->operation($operation)->evaluateReactiveScope($state);
        }

        $select = $form->findAsyncSelect($field) ?? $table->findAsyncSelect($field, $state);

        if ($select !== null) {
            return $select->answerOptions($search, $labels);
        }

        // The table's own filters, a lazy relationship filter or a searchable record picker, as
        // the resource route consults them, against the rows' model.
        return $table->findAsyncFilter($field)?->searchResults(static::getRelationship($parent)->getRelated(), $search);
    }

    /**
     * `qualifyPivotColumn()` is typed to return an Expression as well as a string; a plain column
     * name always comes back as a string, which keeps the alias concatenations honest.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     */
    protected static function qualifiedPivotColumn(BelongsToMany $relation, string $column): string
    {
        $qualified = $relation->qualifyPivotColumn($column);

        return is_string($qualified) ? $qualified : $relation->getTable().'.'.$column;
    }

    /**
     * The pivot table's own key name, which the duplicates regime keys rows by. Read off the pivot
     * class, as v5 does, so a custom pivot model with a non-`id` key is honoured.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     */
    protected static function pivotKeyName(BelongsToMany $relation): string
    {
        /** @var Model $pivot */
        $pivot = app($relation->getPivotClass());

        return $pivot->getKeyName();
    }

    /**
     * Every pivot column the table selects: the two pivot foreign keys, whatever `withPivot()`
     * declared, and under duplicates the pivot's own key. Laravel's protected
     * `aliasedPivotColumns()` is the same list minus that last entry; this is built from public
     * API instead.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @return list<string>
     */
    protected static function pivotColumns(BelongsToMany $relation): array
    {
        $columns = [
            $relation->getForeignPivotKeyName(),
            $relation->getRelatedPivotKeyName(),
            // withPivot() accepts an Expression as well as a name, and an
            // expression has no attribute to hydrate onto the pivot, so only
            // named columns take part.
            ...array_filter($relation->getPivotColumns(), is_string(...)),
        ];

        if (static::allowsDuplicates()) {
            $columns[] = static::pivotKeyName($relation);
        }

        return array_values(array_unique($columns));
    }

    /**
     * The pivot table's query, with the pivot data selected and hydrated.
     *
     * Eloquent handles pivots on the relation's `get()` and `paginate()` (`BelongsToMany::get()`
     * adds `shouldSelect()` and calls the protected `hydratePivotRelation()`), and Oriel's Table
     * takes a Builder, so `$relation->getQuery()` alone reaches neither and a `pivot.role` column
     * would silently read null. The fix rides `afterQuery()`, which Eloquent applies inside
     * `get()` and so inside `paginate()`, and builds the pivot from public API
     * (`newExistingPivot`, `getPivotAccessor`, `setRelation`).
     *
     * Pivot columns are aliased in both duplicate modes, a deliberate divergence: v5 leaves them
     * bare when duplicates are allowed, so its pivot `id` collides with the related model's while
     * `getTableRecordKey()` reads that attribute. v5 therefore has two pivot naming conventions
     * (`pivot.role` deduplicated, bare `role` otherwise); Oriel has one, `pivot.role`.
     *
     * Pivot casts apply for free: the values land on a real Pivot instance, so the pivot class's
     * own casts read them.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @return Builder<Model>
     */
    protected static function pivotQuery(BelongsToMany $relation): Builder
    {
        $query = $relation->getQuery();
        $columns = static::pivotColumns($relation);
        $accessor = $relation->getPivotAccessor();

        // https://github.com/laravel/framework/issues/4962, the same ambiguity v5 guards:
        // without the related table's wildcard, a pivot column sharing a name with a
        // related column wins the bare select.
        $query->addSelect($query->getModel()->getTable().'.*');

        foreach ($columns as $column) {
            $query->addSelect(static::qualifiedPivotColumn($relation, $column).' as pivot_'.$column);
        }

        // The guard is load-bearing: Eloquent applies afterQuery callbacks to pluck() results too,
        // where the collection holds scalars rather than models, and matchingKeys() plucks.
        return $query->afterQuery(static function (Collection $results) use ($relation, $columns, $accessor): void {
            foreach ($results as $model) {
                if (! $model instanceof Model) {
                    continue;
                }

                $attributes = [];

                foreach ($columns as $column) {
                    $alias = 'pivot_'.$column;

                    if (! array_key_exists($alias, $model->getAttributes())) {
                        continue;
                    }

                    $attributes[$column] = $model->getAttributes()[$alias];

                    unset($model->{$alias});
                }

                $model->setRelation($accessor, $relation->newExistingPivot($attributes));
            }
        });
    }

    /**
     * The policy check the controller's write handlers run before they write, with v5's ability
     * names against the related model's policy: `create`, `update`, `delete`, `deleteAny`,
     * `attach`, `detach`, `detachAny`, `associate`, `dissociate`, `dissociateAny`, `restore`,
     * `forceDelete`, `restoreAny`, `forceDeleteAny`. `$record` is the child resolved through the
     * parent, null for the abilities that name no row. With no policy, or none declaring the
     * method, nothing is asked, as in v5. Override to answer differently, or to opt a manager out
     * with an empty body.
     */
    public static function authorizeMutation(Model $parent, string $ability, ?Model $record = null): void
    {
        PolicyCheck::authorize($ability, $record ?? static::getRelationship($parent)->getRelated()::class);
    }

    /**
     * The policy check the manager's reads run, with v5's `viewAny` (the manager as a whole) and
     * `view` (one row) against the related model's policy. Override to answer differently, or to
     * opt a manager out with an empty body. The write handlers never ask these: a write asks its
     * own ability, as in v5's actions.
     */
    public static function authorizeView(Model $parent, string $ability, ?Model $record = null): void
    {
        PolicyCheck::authorize($ability, $record ?? static::getRelationship($parent)->getRelated()::class);
    }

    /**
     * Whether the reader may see this manager's rows at all, the answer an author hides a region
     * on.
     */
    public static function canViewAny(Model $parent): bool
    {
        return self::allowsView($parent, 'viewAny');
    }

    /** Whether the reader may see one row, the answer an author hides a row action on. */
    public static function canView(Model $parent, Model $record): bool
    {
        return self::allowsView($parent, 'view', $record);
    }

    private static function allowsView(Model $parent, string $ability, ?Model $record = null): bool
    {
        try {
            static::authorizeView($parent, $ability, $record);
        } catch (AuthorizationException) {
            return false;
        }

        return true;
    }

    /**
     * The security boundary. A child is resolved through its parent's relation, never the child
     * model's own query, so a key belonging to a different parent raises ModelNotFoundException
     * and renders the same 404 as a key that does not exist. The two cases are indistinguishable
     * on purpose: telling them apart would confirm another parent's record exists.
     */
    public static function resolveRecord(Model $parent, int|string $key): Model
    {
        $relation = static::getRelationship($parent);

        if ($relation instanceof BelongsToMany && static::allowsDuplicates()) {
            // The key the row action sent is a pivot key under this regime, so resolving it as a
            // related-model key would find the wrong row, or the right model on the wrong pivot
            // row. v5 branches the same way.
            return static::pivotQuery($relation)
                ->where(
                    static::qualifiedPivotColumn($relation, static::pivotKeyName($relation)),
                    $key,
                )
                ->withoutGlobalScopes(static::recordRouteBindingWithoutScopes())
                ->firstOrFail();
        }

        return $relation
            ->withoutGlobalScopes(static::recordRouteBindingWithoutScopes())
            ->findOrFail($key);
    }

    /**
     * The children a bulk write acts on, resolved through the parent's relation with the same
     * scopes dropped as for one child, so another parent's key resolves to nothing.
     *
     * @param  list<string>  $keys
     * @return Collection<int, Model>
     */
    public static function resolveRecords(Model $parent, array $keys): Collection
    {
        return static::getRelationship($parent)
            ->withoutGlobalScopes(static::recordRouteBindingWithoutScopes())
            ->whereKey($keys)
            ->get();
    }

    /**
     * Global scopes to drop when resolving one child {record}, the manager's half of the seam
     * `Resource` has. Empty by default; a manager whose related model soft-deletes returns
     * `[SoftDeletingScope::class]` so a trashed child can be opened, restored and force deleted
     * rather than 404ing.
     *
     * A scope list rather than a query (which `Resource` takes): `resolveRecord()` has two query
     * paths, a pivot-keyed `firstOrFail()` under allowDuplicates and a relation `findOrFail()`
     * otherwise, and the second is a `Relation`, not a `Builder`. Reaching through it with
     * `getQuery()` would drop the pivot-column selection `BelongsToMany::find()` adds. Both forward
     * `withoutGlobalScopes()` without loss.
     *
     * This costs nothing: v5's own generated override is exactly
     * `->withoutGlobalScopes([SoftDeletingScope::class])`, and a scope list cannot widen
     * resolution past the parent, which the boundary on `resolveRecord()` depends on.
     *
     * @return list<class-string<Scope<covariant Model>>>
     */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [];
    }

    /**
     * The picker's options, in the pairs encoding `Resource::searchOptions()` answers with, so the
     * client is the shipped async Select.
     *
     * Already-related records are excluded unless duplicates are allowed. The exclusion is a
     * subquery over the relation itself, which is morph-safe (a MorphToMany relation already
     * constrains the morph type) and needs no inverse relationship declaration.
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    public static function attachableOptions(Model $parent, string $search): array
    {
        $relation = self::throughRefuses($parent, 'attachableOptions()');
        $title = static::getRecordTitleAttribute();
        $related = $relation->getRelated();

        $query = self::withoutAttached($related->newQuery(), $relation);

        // The shared compiler escapes LIKE and qualifies the columns, which matter beside the
        // subquery above; the declared columns OR across it.
        $query = OptionSearch::apply(
            $query,
            static::getRecordSelectSearchColumns(),
            $search,
            sprintf('picker search column on %s', static::class),
            LikeTerm::foldsCaseInsensitively(static::$forceSearchCaseInsensitive, $related->getConnection()->getDriverName()),
        );

        $query = static::modifyRecordSelectOptionsQuery($query, $search);

        /** @var list<array{value: mixed, label: mixed}> $pairs */
        $pairs = $query
            ->orderBy($title)
            ->limit(static::getPickerOptionsLimit())
            ->get()
            ->map(static fn (Model $record): array => [
                'value' => $record->getKey(),
                'label' => $record->getAttribute($title),
            ])
            ->values()
            ->all();

        return $pairs;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  HasMany<Model, Model>|MorphMany<Model, Model>|BelongsToMany<Model, Model>  $relation
     * @return Builder<covariant Model>
     */
    private static function withoutAttached(Builder $query, HasMany|MorphMany|BelongsToMany $relation): Builder
    {
        if (! ($relation instanceof BelongsToMany && static::allowsDuplicates())) {
            // A subquery over the relation, scoped to the columns that identify the related
            // record. Legal even for a self-referencing relation, because the
            // inner FROM shadows the outer one.
            $query->whereNotIn(
                $relation->getRelated()->getQualifiedKeyName(),
                $relation->getQuery()->select(static::relatedKeyColumn($relation))->getQuery(),
            );
        }

        return $query;
    }

    /**
     * The column that identifies the related record inside the relation's own query: the pivot's
     * related key for a pivot type, the child's own key for a foreign-key type.
     *
     * @param  HasMany<Model, Model>|MorphMany<Model, Model>|BelongsToMany<Model, Model>  $relation
     */
    protected static function relatedKeyColumn(HasMany|MorphMany|BelongsToMany $relation): string
    {
        return $relation instanceof BelongsToMany
            ? $relation->getQualifiedRelatedKeyName()
            : $relation->getRelated()->getQualifiedKeyName();
    }

    /**
     * The picker's search runs on the options route, which the manager owns, so this is where an
     * author can reach the query.
     *
     * It shapes the accepted set as well as the picker: a scoped options source is also the
     * accepted set, as in v5. The write path calls it with an empty search, the same call the
     * unsearched picker makes, so a closure sees one shape (v5 passes `null` there).
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public static function modifyRecordSelectOptionsQuery(Builder $query, string $search): Builder
    {
        return static::modifyPickerQuery($query, $search);
    }

    /**
     * The earlier name of modifyRecordSelectOptionsQuery(), deprecated: an override of it is still
     * honoured, and a new one belongs on modifyRecordSelectOptionsQuery().
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public static function modifyPickerQuery(Builder $query, string $search): Builder
    {
        return $query;
    }

    /**
     * The accepted set for a write into the relation: the related model's own query, narrowed by
     * the closure the picker is narrowed by.
     *
     * Attach and associate resolve submitted keys through this, so an out-of-scope key resolves to
     * nothing and is dropped as a forged key is. Detach and dissociate do not: the scope governs
     * what may enter the relation, never what may leave it, or a record attached before the scope
     * existed would be stuck.
     *
     * @return Builder<covariant Model>
     */
    protected static function pickableQuery(Model $related): Builder
    {
        return static::modifyRecordSelectOptionsQuery($related->newQuery(), '');
    }

    /** Defaulted the same way the Select's `optionsLimit()` is. */
    public static function getPickerOptionsLimit(): int
    {
        return 50;
    }

    public static function preloadsRecordSelect(): bool
    {
        return static::$preloadRecordSelect;
    }

    /**
     * The picker's search columns, falling back to the record title attribute as v5's
     * `$searchColumns ??= [$titleAttribute]` does. A dot traverses, per OptionSearch.
     *
     * @return list<string>
     */
    public static function getRecordSelectSearchColumns(): array
    {
        $columns = static::$recordSelectSearchColumns;

        if ($columns === []) {
            throw new RuntimeException(sprintf(
                '%s declares $recordSelectSearchColumns as an empty array, so its picker search would match every record. Name the columns, or drop the property to search $recordTitleAttribute.',
                static::class,
            ));
        }

        return $columns ?? [static::getRecordTitleAttribute()];
    }

    public static function getRecordTitleAttribute(): string
    {
        if (static::$recordTitleAttribute === null || static::$recordTitleAttribute === '') {
            throw new RuntimeException(sprintf(
                '%s builds a record picker, so it must declare $recordTitleAttribute naming the attribute that labels a record.',
                static::class,
            ));
        }

        return static::$recordTitleAttribute;
    }

    /**
     * Registers the parent-scoped mutation endpoints beneath a resource, from the application's
     * own routes file so the surrounding group owns the middleware, as Resource::routes() is.
     *
     * The shape is /{resource-slug}/{record}/{relationship-slug}/{child}; `record` (the parent)
     * and `child` are reserved on these routes, and route names are
     * {resource-slug}.{relationship-slug}.{action}. Every route carries the manager class as a
     * `relationManager` default, as resource routes carry `resource`.
     *
     * The prefix defaults to the prefix the resource registered under (a nested owner's carries one
     * parameter per ancestor), so a resource pathed elsewhere and registered first needs no
     * restating. Route names stay keyed on the slug, so getUrl() resolves the same however paths
     * are prefixed.
     *
     * Every mutation route is bound whether or not an action points at it, since a declared action
     * lives on a table the manager cannot see. `except` names the ones an application draws no
     * action for and leaves unbound (the names in OPTIONAL_ROUTES); a name for the other
     * relationship family is harmless. A form request is asked for only where its route binds, so
     * an attach only manager leaves out `store` and `update` and names neither. The four
     * soft-delete routes (restore, forceDelete, bulkRestore, bulkForceDelete) bind only where the
     * related model uses SoftDeletes.
     *
     * @param  class-string<resource>  $resource
     * @param  list<string>  $except
     */
    public static function routes(string $resource, ?string $prefix = null, array $except = []): void
    {
        OmittedRoutes::assertKnown(static::class, $except, self::OPTIONAL_ROUTES);

        // Fail fast at registration rather than at first submit, for each route that binds.
        $binds = static fn (string $route): bool => ! in_array($route, $except, true);

        if ($binds('store')) {
            static::getStoreRequest();
        }

        if ($binds('update')) {
            static::getUpdateRequest();
        }

        $slug = $resource::getSlug();
        $relation = static::getSlug();
        $manager = static::class;
        $name = "{$slug}.{$relation}";

        $base = $prefix ?? $resource::getRegisteredRoutePrefix();

        self::assertPrefixNamesTheChain($resource, $prefix);
        RouteShadowing::assertFree('POST', "{$base}/{record}/{$relation}", static::class, static::class);

        // Before the CRUD group, which ends with a bare `GET /{child}`: Laravel resolves an
        // ambiguous match in registration order, so a literal `GET /attachable` registered after
        // it would resolve to `show` with a child keyed "attachable".
        static::relationshipRoutes($resource, $prefix, $except);

        $model = $resource::getModel();
        $softDeletes = SoftDeleteState::usesSoftDeletes(static::getRelationship(new $model)->getRelated());

        Route::prefix(($prefix ?? $resource::getRegisteredRoutePrefix())."/{record}/{$relation}")
            ->middleware([AuthorizeResourceAccess::class, SkipUnchangedSessionWrite::class])
            ->group(static function () use ($name, $manager, $resource, $except, $softDeletes): void {
                if (! in_array('store', $except, true)) {
                    Route::post('/', [RelationManagerController::class, 'store'])
                        ->name("{$name}.store")->defaults('relationManager', $manager)->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
                }

                // Before {child}, so the literal segment is not swallowed by a child keyed
                // "bulk-destroy".
                if (! in_array('bulkDestroy', $except, true)) {
                    Route::post('/bulk-destroy', [RelationManagerController::class, 'bulkDestroy'])
                        ->name("{$name}.bulkDestroy")->defaults('relationManager', $manager)->defaults('resource', $resource);
                }

                if ($softDeletes && ! in_array('bulkRestore', $except, true)) {
                    Route::put('/bulk-restore', [RelationManagerController::class, 'bulkRestore'])
                        ->name("{$name}.bulkRestore")->defaults('relationManager', $manager)->defaults('resource', $resource);
                }

                if ($softDeletes && ! in_array('bulkForceDelete', $except, true)) {
                    Route::delete('/bulk-force-delete', [RelationManagerController::class, 'bulkForceDelete'])
                        ->name("{$name}.bulkForceDelete")->defaults('relationManager', $manager)->defaults('resource', $resource);
                }

                Route::post('/export/{exportAction}', [RelationManagerController::class, 'export'])
                    ->name("{$name}.export")->defaults('relationManager', $manager)->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);

                // None on a nested owner, for the reason Resource::routes() gives: the importer
                // writes in a queued job that does not carry the owner chain.
                if (! $resource::isNested()) {
                    Route::post('/import/{importAction}', [RelationManagerController::class, 'import'])
                        ->name("{$name}.import")->defaults('relationManager', $manager)->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
                    Route::post('/import/{importAction}/upload', [RelationManagerController::class, 'importUpload'])
                        ->name("{$name}.import-upload")->defaults('relationManager', $manager)->defaults('resource', $resource);
                    Route::get('/import/{importAction}/example', [RelationManagerController::class, 'importExample'])
                        ->name("{$name}.import-example")->defaults('relationManager', $manager)->defaults('resource', $resource);
                }

                // Before {child}, so the literal segment is not swallowed by a child keyed
                // "options".
                Route::match(['GET', 'POST'], '/options/{field}', [RelationManagerController::class, 'options'])
                    ->name("{$name}.options")->defaults('relationManager', $manager)->defaults('resource', $resource);

                Route::get('/tab-badges', [RelationManagerController::class, 'tabBadges'])
                    ->name("{$name}.tabBadges")->defaults('relationManager', $manager)->defaults('resource', $resource);

                // The prefill target: an edit modal whose prefill() reuses its action url
                // content-negotiates it to JSON, so the PUT path needs a GET twin. It resolves the
                // child through the parent as the mutations do, so prefill cannot read across the
                // boundary either.
                Route::get('/{child}', [RelationManagerController::class, 'show'])
                    ->name("{$name}.show")->defaults('relationManager', $manager)->defaults('resource', $resource);

                if (! in_array('update', $except, true)) {
                    Route::put('/{child}', [RelationManagerController::class, 'update'])
                        ->name("{$name}.update")->defaults('relationManager', $manager)->defaults('resource', $resource)->withoutMiddleware(HandlePrecognitiveRequests::class);
                }

                if (! in_array('destroy', $except, true)) {
                    Route::delete('/{child}', [RelationManagerController::class, 'destroy'])
                        ->name("{$name}.destroy")->defaults('relationManager', $manager)->defaults('resource', $resource);
                }

                // Only for a related model that soft deletes: a policy with no forceDelete method
                // asks nothing (v5 parity), so a route bound for any manager would let a
                // permanent delete through where only delete was ever drawn.
                if ($softDeletes && ! in_array('restore', $except, true)) {
                    Route::put('/{child}/restore', [RelationManagerController::class, 'restore'])
                        ->name("{$name}.restore")->defaults('relationManager', $manager)->defaults('resource', $resource);
                }

                if ($softDeletes && ! in_array('forceDelete', $except, true)) {
                    Route::delete('/{child}/force', [RelationManagerController::class, 'forceDelete'])
                        ->name("{$name}.forceDelete")->defaults('relationManager', $manager)->defaults('resource', $resource);
                }
            });
    }

    /**
     * An explicit prefix on a nested owner must carry every ancestor's route parameter, or the
     * owner's chain cannot resolve and every route would answer 404.
     *
     * @param  class-string<resource>  $resource
     */
    private static function assertPrefixNamesTheChain(string $resource, ?string $prefix): void
    {
        if ($prefix === null) {
            return;
        }

        for ($level = $resource; $level::isNested(); $level = $level::getParentResource()) {
            $parameter = $level::getParentRouteParameterName();

            if (! str_contains($prefix, '{'.$parameter.'}')) {
                throw new LogicException(sprintf('%s is registered under the prefix "%s", which omits the {%s} parameter its owner %s is nested under; every route would answer 404.', static::class, $prefix, $parameter, $level));
            }
        }
    }

    /**
     * The routes that exist only for one family of relationship: attach and detach for the pivot
     * types, associate and dissociate for the foreign-key types. Registered per type, so a HasMany
     * manager never binds an attach endpoint that could only fail.
     *
     * The type is resolved at registration from the resource's own model, instantiated but never
     * persisted or queried (a relationship method builds its Relation without the database), so an
     * unsupported relationship is a boot-time error rather than a click-time one.
     *
     * @param  class-string<resource>  $resource
     * @param  list<string>  $except
     */
    protected static function relationshipRoutes(string $resource, ?string $prefix, array $except = []): void
    {
        $slug = $resource::getSlug();
        $relation = static::getSlug();
        $manager = static::class;
        $name = "{$slug}.{$relation}";

        $model = $resource::getModel();
        $relationship = static::getRelationship(new $model);
        $isPivot = $relationship instanceof BelongsToMany;
        $isThrough = $relationship instanceof HasOneOrManyThrough;

        Route::prefix(($prefix ?? $resource::getRegisteredRoutePrefix())."/{record}/{$relation}")
            ->middleware([AuthorizeResourceAccess::class, SkipUnchangedSessionWrite::class])
            ->group(static function () use ($name, $manager, $resource, $isPivot, $isThrough, $except): void {
                $bind = static fn (\Illuminate\Routing\Route $route, string $action): \Illuminate\Routing\Route => $route
                    ->name("{$name}.{$action}")
                    ->defaults('relationManager', $manager)
                    ->defaults('resource', $resource);

                $register = static function (string $action, Closure $define) use ($bind, $except): void {
                    if (! in_array($action, $except, true)) {
                        $bind($define(), $action);
                    }
                };

                // A through manager binds neither family: nothing can be linked through one.
                if ($isThrough) {
                    return;
                }

                if ($isPivot) {
                    $register('attach', static fn (): \Illuminate\Routing\Route => Route::post('/attach', [RelationManagerController::class, 'attach'])->withoutMiddleware(HandlePrecognitiveRequests::class));
                    $register('bulkDetach', static fn (): \Illuminate\Routing\Route => Route::post('/bulk-detach', [RelationManagerController::class, 'bulkDetach']));
                    $register('attachable', static fn (): \Illuminate\Routing\Route => Route::get('/attachable', [RelationManagerController::class, 'pickable']));
                    $register('detach', static fn (): \Illuminate\Routing\Route => Route::delete('/{child}/detach', [RelationManagerController::class, 'detach']));

                    return;
                }

                $register('associate', static fn (): \Illuminate\Routing\Route => Route::post('/associate', [RelationManagerController::class, 'associate']));
                $register('bulkDissociate', static fn (): \Illuminate\Routing\Route => Route::post('/bulk-dissociate', [RelationManagerController::class, 'bulkDissociate']));
                $register('associatable', static fn (): \Illuminate\Routing\Route => Route::get('/associatable', [RelationManagerController::class, 'pickable']));
                $register('dissociate', static fn (): \Illuminate\Routing\Route => Route::delete('/{child}/dissociate', [RelationManagerController::class, 'dissociate']));
            });
    }

    /**
     * A mutation URL for this manager, relative like every URL the wire
     * carries. The parent is bound now; the child, where the action takes one,
     * stays as the {key} placeholder the row action substitutes per record.
     *
     * @param  class-string<resource>  $resource
     */
    public static function getUrl(string $resource, string $action, Model $parent, string $exportAction = ExportAction::KEY, string $importAction = ImportAction::KEY): string
    {
        $known = [
            'store', 'show', 'update', 'destroy', 'bulkDestroy',
            'restore', 'forceDelete', 'bulkRestore', 'bulkForceDelete',
            'attach', 'detach', 'bulkDetach', 'attachable',
            'associate', 'dissociate', 'bulkDissociate', 'associatable',
            'export', 'import',
        ];

        if (! in_array($action, $known, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown relation manager action "%s"; known actions are "%s".',
                $action,
                implode('", "', $known),
            ));
        }

        if (in_array($action, ['restore', 'forceDelete', 'bulkRestore', 'bulkForceDelete'], true) && ! SoftDeleteState::usesSoftDeletes(static::getRelationship($parent)->getRelated())) {
            throw new LogicException(sprintf('%s has no "%s" url: its related model does not use the SoftDeletes trait, so the route is not bound.', static::class, $action));
        }

        $parameters = [];

        // An export or import route names the action its submit comes from, by key.
        if ($action === 'export') {
            $parameters['exportAction'] = $exportAction;
        }

        if ($action === 'import') {
            $parameters['importAction'] = $importAction;
        }

        if (in_array($action, ['show', 'update', 'destroy', 'restore', 'forceDelete', 'detach', 'dissociate'], true)) {
            // The literal placeholder the row action substitutes per row, unencoded so it survives
            // route().
            $parameters['child'] = '__KEY__';
        }

        return str_replace('__KEY__', '{key}', self::ownerRouteUrl($resource, $action, $parent, $parameters));
    }

    /**
     * A route of this manager under the owner: the owner's own parent fills a nested owner's parent
     * parameter, and the parent resource's routeUrl() the ancestors above it, so the url names the
     * chain the owner actually sits under, inside a request or outside one.
     *
     * @param  class-string<resource>  $resource
     * @param  array<string, mixed>  $parameters
     */
    private static function ownerRouteUrl(string $resource, string $action, Model $owner, array $parameters = []): string
    {
        return $resource::routeUrl(static::getSlug().".{$action}", [...self::ownerParameters($resource, $owner), ...$parameters]);
    }

    /**
     * @param  class-string<resource>  $resource
     * @return array<string, mixed>
     */
    private static function ownerParameters(string $resource, Model $owner): array
    {
        if (! $resource::isNested()) {
            return ['record' => $owner->getKey()];
        }

        return ['record' => $owner->getKey(), $resource::getParentRouteParameterName() => $owner->getRelationValue($resource::getInverseRelationshipName())];
    }

    /** @return class-string<FormRequest> */
    public static function getStoreRequest(): string
    {
        return static::requireRequest(static::$storeRequest, 'storeRequest');
    }

    /** @return class-string<FormRequest> */
    public static function getUpdateRequest(): string
    {
        return static::requireRequest(static::$updateRequest, 'updateRequest');
    }

    /**
     * Optional, unlike the two above: an attach with no pivot fields has no
     * author-owned data to validate, and `recordId` is core's own envelope
     * field.
     *
     * @return class-string<FormRequest>|null
     */
    public static function getAttachRequest(): ?string
    {
        /** @var class-string<FormRequest>|null $class */
        $class = static::$attachRequest;

        return $class;
    }

    /**
     * The pivot half of an edit: fill merges the pivot's attributes flat into the form data, and
     * save splits them back out with `Arr::only` and `Arr::except`. Both halves live here because
     * the fill is a route (`show`) and the save is a route (`update`).
     *
     * The field names are flat and equal to the pivot column names, as v5's are; the `pivot.`
     * prefix is the table-column convention and does not appear in a form.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @param  array<string, mixed>  $data
     */
    public static function handlePivotUpdate(BelongsToMany $relation, Model $record, array $data): void
    {
        if ($data === []) {
            return;
        }

        $pivot = $record->getRelationValue($relation->getPivotAccessor());

        if (! $pivot instanceof Model) {
            return;
        }

        $pivot->update($data);
    }

    /**
     * The pivot half of a create, written after the child exists: the child is created through
     * `handleRecordCreation()` so an override of it still runs, and its pivot row, which `create()`
     * inserts empty, is then filled. The controller wraps both in a transaction.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @param  array<string, mixed>  $pivotData
     */
    public static function handlePivotCreation(BelongsToMany $relation, Model $child, array $pivotData): void
    {
        $relation->updateExistingPivot($child->getKey(), $pivotData);
    }

    /**
     * The pivot columns an author may edit: whatever `withPivot()` declared, minus the two pivot
     * foreign keys and the pivot's own key, which identify the row rather than describe it. v5's
     * `getPivotColumns()` does not include those keys either.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @return list<string>
     */
    public static function getEditablePivotColumns(BelongsToMany $relation): array
    {
        return array_values(array_diff(
            array_values(array_filter($relation->getPivotColumns(), is_string(...))),
            [
                $relation->getForeignPivotKeyName(),
                $relation->getRelatedPivotKeyName(),
                static::pivotKeyName($relation),
            ],
        ));
    }

    /**
     * The mutation hooks, as a resource has them.
     *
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
     * Creates the child THROUGH the relation, so the foreign key is set by
     * Eloquent and a client-supplied parent id in the payload cannot reparent
     * the record.
     *
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordCreation(Model $parent, array $data): Model
    {
        $relation = static::getRelationship($parent);

        if ($relation instanceof HasOneOrManyThrough) {
            // v5's CreateAction through branch: a plain save, the intermediate key from the form.
            $child = $relation->getRelated()->newInstance($data);
            $child->save();

            return $child;
        }

        return $relation->create($data);
    }

    /**
     * The ownership check v5 leaves to the intermediate key's Select: a record a through manager
     * wrote must still be reachable through the owner, or the write is refused on the key that
     * links it, inside the write's transaction so nothing is kept. A no-op for the other types,
     * whose writes go through the relation.
     */
    public static function assertReachableThroughOwner(Model $parent, Model $child): void
    {
        $relation = static::getRelationship($parent);

        if ($relation instanceof HasOneOrManyThrough && ! $relation->getQuery()->whereKey($child->getKey())->exists()) {
            $key = $relation->getForeignKeyName();

            // v5's message, since there the Select's in-rule refuses the key.
            throw ValidationException::withMessages([$key => __('validation.in', ['attribute' => str_replace('_', ' ', $key)])]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update($data);

        return $record;
    }

    /**
     * Where a mutation lands: back on the owner's view, edit or related records page drawing this
     * manager when it was sent from there, as v5's actions stay on their page; the owner's edit
     * page otherwise. Only the path of the previous url is read, so the redirect stays
     * on this application's own url for that page, with the previous query kept.
     *
     * @param  class-string<resource>  $resource
     */
    public static function getRedirectUrl(string $resource, Model $parent): string
    {
        $parameters = self::ownerParameters($resource, $parent);
        $previous = (string) request()->headers->get('referer', '');
        $path = '/'.ltrim((string) parse_url($previous, PHP_URL_PATH), '/');

        foreach ($resource::getPages() as $name => $page) {
            $draws = is_subclass_of($page, ManageRelatedRecords::class)
                ? self::namesThisManager($page)
                : is_subclass_of($page, ViewRecord::class) || is_subclass_of($page, EditRecord::class)
                    || (static::$writableOnAnyPage && ! is_a($page, ListRecords::class, true) && ! is_a($page, CreateRecord::class, true));

            if (! $draws) {
                continue;
            }

            $url = $resource::getUrl($name, $parameters);

            if ($path === '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/')) {
                $query = parse_url($previous, PHP_URL_QUERY);

                return is_string($query) && $query !== '' ? $url.'?'.$query : $url;
            }
        }

        $page = match (true) {
            $resource::hasPage('edit') => 'edit',
            $resource::hasPage('view') => 'view',
            default => 'index',
        };

        return $resource::getUrl($page, $page === 'index' ? [] : $parameters);
    }

    /**
     * Whether a write through this manager's routes may land under the resource: a page that hosts
     * it for writes declares and allows `canAccess()`. The write routes name no page, so any host
     * that allows is enough and a write is refused when none does. The hosts are the edit page,
     * a related records page naming this manager, and every page when the manager opts in.
     *
     * @param  class-string<resource>  $resource
     */
    public static function isWritableOn(string $resource): bool
    {
        foreach ($resource::getPages() as $page) {
            $hosts = static::$writableOnAnyPage
                || is_a($page, EditRecord::class, true)
                || (is_subclass_of($page, ManageRelatedRecords::class) && self::namesThisManager($page));

            if ($hosts && $page::canAccess()) {
                return true;
            }
        }

        return false;
    }

    /** @param  class-string<ManageRelatedRecords>  $page */
    private static function namesThisManager(string $page): bool
    {
        try {
            return $page::getRelationManager() === static::class;
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * The related model's label, derived as `Resource::getModelLabel()` derives its own: the
     * lowercased headline of the class basename.
     */
    #[\Deprecated('Read getModelLabel().')]
    public static function getRecordLabel(): string
    {
        return static::$recordLabel ?? self::derivedModelLabel();
    }

    private static function relatedLabel(string $method): ?string
    {
        $resource = static::getRelatedResource();

        return $resource === null ? null : $resource::$method();
    }

    private static function derivedModelLabel(): string
    {
        return Str::of(Str::singular(Str::headline(static::getRelationshipName())))
            ->lower()
            ->toString();
    }

    public static function isLazyLoaded(): bool
    {
        return static::$isLazyLoaded ?? true;
    }

    /** Also true while a page draws the manager read only, so table() can leave out a write, as v5's $this->isReadOnly() lets it. */
    public static function isReadOnly(): bool
    {
        return static::$readOnly || self::$drawingReadOnly;
    }

    /**
     * A write action, hidden where its route would refuse it, so a control that can only be refused
     * is not drawn: a read only manager, an owner whose `update` the resource refuses, or, for an
     * ability that names no row, the manager's own authorizeMutation(). A row ability is asked per
     * row by the factory, through rowAllows().
     *
     * @template TAction of Action
     *
     * @param  TAction  $action
     * @param  class-string<resource>  $resource
     * @return TAction
     */
    private static function writeAction(Action $action, string $resource, Model $parent, ?string $ability = null): Action
    {
        // Every refusal sits in the authorization channel, where v5's getDefaultActionAuthorizationResponse() keeps it, so an author's hidden() or visible() cannot show the write again and only their own authorize() replaces it.
        $refused = static::isReadOnly()
            || ! $resource::canWrite('update', $parent)
            || ($ability !== null && ! self::allowsMutation($parent, $ability));

        return $refused ? $action->hidden()->authorize(false) : $action;
    }

    /**
     * v5 answers a preset a table() builds by hand with the manager's `isReadOnly()`, as its
     * `getDefaultActionAuthorizationResponse()` does: denied read only, a ReplicateAction asking the
     * `replicate` ability otherwise. A plain Action is not asked, as in v5. The call route asks the
     * same channel, so a refused row is a 403 as well as a hidden button. An author's own
     * authorize() replaces it.
     */
    private static function gatePresetActions(Table $table, Model $parent, bool $readOnly): void
    {
        $gate = static function (Action $action) use ($parent, $readOnly): void {
            if (! array_any(self::READ_ONLY_PRESETS, static fn (string $preset): bool => $action instanceof $preset)) {
                return;
            }

            $action->defaultAuthorizationUsing(static function (Action $action) use ($parent, $readOnly): ?Response {
                if ($readOnly || static::isReadOnly()) {
                    return Response::deny();
                }

                if (! $action instanceof ReplicateAction) {
                    return null;
                }

                $record = $action->getRecord();

                return self::allowsMutation($parent, 'replicate', $record instanceof Model ? $record : null) ? Response::allow() : Response::deny();
            });
        };

        self::eachTableAction($table, $gate);
    }

    /** @param  Closure(Action): void  $callback */
    private static function eachTableAction(Table $table, Closure $callback): void
    {
        foreach ($table->actionSearchChildren() as $child) {
            $child instanceof ActionGroup ? $child->eachAction($callback) : ($child instanceof Action ? $callback($child) : null);
        }
    }

    /**
     * v5's `getDefaultActionUrl()` (`RelationManager.php:444-476`): with a `$relatedResource`, a
     * CreateAction, EditAction or ViewAction with no url, modal or work of its own links to the
     * resource's page of that name, where the resource declares one and the action's model is the
     * resource's. A resource nested under the owner's model takes the owner as its parent.
     */
    private static function linkRelatedResourcePages(Table $table, Model $parent): void
    {
        $resource = static::getRelatedResource();

        if ($resource === null) {
            return;
        }

        $owner = $resource::isNested() && $resource::getParentResource()::getModel() === $parent::class
            ? [$resource::getParentRouteParameterName() => $parent]
            : [];

        self::eachTableAction($table, static function (Action $action) use ($resource, $owner): void {
            $page = match (true) {
                $action instanceof CreateAction => 'create',
                $action instanceof EditAction => 'edit',
                $action instanceof ViewAction => 'view',
                default => null,
            };

            if (
                $page === null || ! $resource::hasPage($page)
                || $action->hasUrl() || $action->opensModal()
                // A create action's own callback is its preset's default, so only an edit or view action's marks work of the author's.
                || (! $action instanceof CreateAction && ($action->hasCallback() || $action->postsToRoute()))
                || ($action->getCustomModel() !== null && $action->getCustomModel() !== $resource::getModel())
            ) {
                return;
            }

            $action->url($page === 'create'
                ? $resource::getUrl($page, $owner)
                : static fn (Model $record): string => $resource::getUrl($page, [...$owner, 'record' => $record]));
        });
    }

    /** @return Closure(?Model): bool */
    private static function rowAllows(Model $parent, string $ability): Closure
    {
        return static fn (?Model $record): bool => $record === null || self::allowsMutation($parent, $ability, $record);
    }

    private static function allowsMutation(Model $parent, string $ability, ?Model $record = null): bool
    {
        try {
            static::authorizeMutation($parent, $ability, $record);
        } catch (AuthorizationException) {
            return false;
        }

        return true;
    }

    /**
     * v5's modal heading naming the record (`getRecordTitle()`): the row's title attribute when the
     * manager declares one, resolved per row, else the model label (ADR-0162).
     */
    private static function recordHeading(string $key): string|Closure
    {
        $attribute = static::$recordTitleAttribute;

        if ($attribute === null || $attribute === '') {
            return static::chrome($key, ['label' => static::getModelLabel()]);
        }

        return static function (?Model $record = null) use ($key, $attribute): string {
            $title = $record?->getAttribute($attribute);

            return static::chrome($key, ['label' => is_scalar($title) ? (string) $title : static::getModelLabel()]);
        };
    }

    /** v5's bulk headings name the records in title case ("Delete selected Tasks"), as its create, attach and associate headings name one. */
    private static function titleCasePluralModelLabel(): string
    {
        return Resource::titleCase(static::getPluralModelLabel());
    }

    /**
     * v5's tab for this manager on a page that holds it in tabs: the title, the icon and its
     * position, the badge, its colour and its tooltip, each read with the owner and the page
     * class. Oriel places a manager by hand, so the author puts the table in the tab:
     * `getTabComponent($owner, static::class)->schema([static::getTable($owner)])`. The badge
     * resolves when the page draws, where v5 may defer it.
     */
    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        $tab = Tab::make(static::getTitle());

        // A lazy badge is a closure, so the response that withholds it never computes it.
        if (static::isBadgeLazyLoaded($ownerRecord, $pageClass)) {
            $tab->badge(static fn (): string => (string) static::getBadge($ownerRecord, $pageClass))->lazyLoadedBadge();
        } elseif (($badge = static::getBadge($ownerRecord, $pageClass)) !== null) {
            $tab->badge($badge);
        }

        if (($color = static::getBadgeColor($ownerRecord, $pageClass)) !== null) {
            $tab->badgeColor($color);
        }

        if (($tooltip = static::getBadgeTooltip($ownerRecord, $pageClass)) !== null) {
            $tab->badgeTooltip($tooltip);
        }

        if (($icon = static::getIcon($ownerRecord, $pageClass)) !== null) {
            $tab->icon($icon);
        }

        $position = static::getIconPosition($ownerRecord, $pageClass);

        return $tab->iconPosition($position instanceof IconPosition ? $position->value : $position);
    }

    public static function getIcon(Model $ownerRecord, string $pageClass): ?string
    {
        return static::$icon;
    }

    public static function getIconPosition(Model $ownerRecord, string $pageClass): IconPosition|string
    {
        return static::$iconPosition;
    }

    public static function isBadgeLazyLoaded(Model $ownerRecord, string $pageClass): bool
    {
        return static::$isBadgeLazyLoaded;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return static::$badge;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return static::$badgeColor;
    }

    public static function getBadgeTooltip(Model $ownerRecord, string $pageClass): ?string
    {
        return static::$badgeTooltip;
    }

    /** The declared title, else the relationship's headline. */
    public static function getTitle(): string
    {
        return static::$title ?? Str::headline(static::getRelationshipName());
    }

    /**
     * The one noun every consumer of the manager's rows reads: headings, the empty state,
     * notifications.
     */
    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? static::$recordLabel ?? self::relatedLabel('getModelLabel') ?? self::derivedModelLabel();
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? self::relatedLabel('getPluralModelLabel') ?? Str::plural(static::getModelLabel());
    }

    /**
     * A bulk notification's title, counting in the manager's noun once it declares one and in
     * "records" before.
     */
    private static function bulkTitle(string $key, int $count): string
    {
        if (static::$modelLabel === null && static::$pluralModelLabel === null) {
            return static::chrome("resources.{$key}", ['count' => $count]);
        }

        return static::chrome("resources.{$key}_noun", [
            'count' => $count,
            'noun' => $count === 1 ? static::getModelLabel() : static::getPluralModelLabel(),
        ]);
    }

    /**
     * The picker field. `recordId` is v5's field name, and it carries the related record's key in
     * both families.
     *
     * Public so an author wanting a preloaded or multiple picker composes their own schema from it.
     * It cannot be dropped by accident: attachAction() always includes it, and pivot fields go
     * beside it.
     *
     * @param  class-string<resource>  $resource
     */
    public static function recordSelect(string $resource, Model $parent, bool $multiple = false): Select|ModalTableSelect
    {
        $relation = static::getRelationship($parent);
        $isPivot = $relation instanceof BelongsToMany;

        if (static::$recordSelectTable !== null) {
            if (! $relation instanceof HasMany && ! $relation instanceof MorphMany && ! $isPivot) {
                throw new InvalidArgumentException(sprintf('%s sets $recordSelectTable on a relationship that attaches nothing.', static::class));
            }

            // The accepted set is re-derived at the write through pickableQuery(), so this scope
            // only keeps the table from offering what the write would drop.
            return ModalTableSelect::make('recordId')
                ->label(static::chrome('resources.record'))
                ->multiple($multiple)
                ->tableConfiguration(static::$recordSelectTable)
                ->getOptionLabelFromRecordUsing(static fn (Model $record): mixed => $record->getAttribute(static::getRecordTitleAttribute()))
                ->scopeQueryUsing(static fn (?Builder $query): Builder => static::modifyRecordSelectOptionsQuery(self::withoutAttached($query ?? $relation->getRelated()->newQuery(), $relation), ''));
        }

        $select = Select::make('recordId')
            ->label(static::chrome('resources.record'))
            ->searchable()
            ->multiple($multiple)
            ->optionsUrl(static::getUrl($resource, $isPivot ? 'attachable' : 'associatable', $parent));

        // `options` and `optionsUrl` coexist: the list rides the modal and the url still serves
        // search. The picker declares no relationship() on the field, so the field's own lazy gate
        // never fires.
        //
        // Capped at the picker's optionsLimit, as v5 caps its eager list. Unlike the filter's
        // preload this list is not a whitelist (the write path re-derives the accepted set through
        // pickableQuery()), so truncating it costs only a scroll.
        if (! static::preloadsRecordSelect()) {
            return $select;
        }

        return $select->options(array_slice(
            static::attachableOptions($parent, ''),
            0,
            static::getPickerOptionsLimit(),
        ));
    }

    /**
     * An ordinary Action node: the shipped modal-form action whose schema is a record select plus
     * the author's pivot fields, pointed at the attach route.
     *
     * The factory sits on the manager because the manager knows the relationship, the route and the
     * picker URL. Named after v5's `AttachAction`.
     *
     * @param  class-string<resource>  $resource
     * @param  list<Component>  $pivotFields
     */
    public static function attachAction(string $resource, Model $parent, array $pivotFields = [], bool $multiple = false, bool $another = true): Action
    {
        static::getPivotRelationship($parent, 'attachAction()');

        if ($pivotFields !== [] && static::$attachRequest === null) {
            throw new InvalidArgumentException(sprintf(
                '%s passes pivot fields to attachAction(), so it must declare $attachRequest naming a FormRequest that validates them: pivot data reaches the write through validated(), so without one it would be silently dropped.',
                static::class,
            ));
        }

        $action = Action::make(static::chrome('resources.attach', ['label' => static::getModelLabel()]))
            ->action(static::getUrl($resource, 'attach', $parent))
            ->modalHeading(static::chrome('resources.attach_title', ['label' => Resource::titleCase(static::getModelLabel())]))
            ->modalSubmitActionLabel(static::chrome('resources.attach_submit'))
            ->schema([static::recordSelect($resource, $parent, $multiple), ...$pivotFields]);

        return self::writeAction(self::withAnother($action, $another, 'attachAnother', 'resources.attach_another'), $resource, $parent, 'attach');
    }

    /**
     * A second footer submit on the picker modal: a gray button that submits the same picker to the
     * same route with `another` in its sealed arguments, then keeps the modal open and resets it.
     * Drawn by default, as in v5; `another: false` hides it.
     */
    private static function withAnother(Action $action, bool $another, string $key, string $label): Action
    {
        if (! $another) {
            return $action;
        }

        return $action->extraModalFooterActions([
            $action->makeModalSubmitAction($key, ['another' => true])->label(self::chrome($label))->keepOpen(),
        ]);
    }

    /**
     * A confirm, never a form. `{key}` is the row's own key, a pivot key under duplicates, so one
     * URL shape serves both modes.
     *
     * @param  class-string<resource>  $resource
     */
    public static function detachAction(string $resource, Model $parent): Action
    {
        static::getPivotRelationship($parent, 'detachAction()');

        return self::writeAction(Action::make(static::chrome('resources.detach'))
            ->key('detach')
            ->icon('x')
            ->action(static::getUrl($resource, 'detach', $parent))
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(self::recordHeading('resources.detach_title'))
            ->modalSubmitActionLabel(static::chrome('resources.detach'))
            ->modalIcon('x')
            ->authorize(self::rowAllows($parent, 'detach')), $resource, $parent);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function detachBulkAction(string $resource, Model $parent): BulkAction
    {
        static::getPivotRelationship($parent, 'detachBulkAction()');

        return self::writeAction(BulkAction::make(static::chrome('resources.detach_selected'))
            ->icon('x')
            ->action(static::getUrl($resource, 'bulkDetach', $parent))
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(static::chrome('resources.detach_selected_title', ['label' => self::titleCasePluralModelLabel()]))
            ->modalSubmitActionLabel(static::chrome('resources.detach'))
            ->modalIcon('x'), $resource, $parent, 'detachAny');
    }

    /**
     * The foreign-key family's picker. The write sets the child's own foreign key, so there is no
     * pivot data and the modal is the record select alone.
     *
     * @param  class-string<resource>  $resource
     */
    public static function associateAction(string $resource, Model $parent, bool $multiple = false, bool $another = true): Action
    {
        static::getForeignKeyRelationship($parent, 'associateAction()');

        $action = Action::make(static::chrome('resources.associate', ['label' => static::getModelLabel()]))
            ->action(static::getUrl($resource, 'associate', $parent))
            ->modalHeading(static::chrome('resources.associate_title', ['label' => Resource::titleCase(static::getModelLabel())]))
            ->modalSubmitActionLabel(static::chrome('resources.associate_submit'))
            ->schema([static::recordSelect($resource, $parent, $multiple)]);

        return self::writeAction(self::withAnother($action, $another, 'associateAnother', 'resources.associate_another'), $resource, $parent, 'associate');
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function dissociateAction(string $resource, Model $parent): Action
    {
        static::getForeignKeyRelationship($parent, 'dissociateAction()');

        return self::writeAction(Action::make(static::chrome('resources.dissociate'))
            ->key('dissociate')
            ->icon('x')
            ->action(static::getUrl($resource, 'dissociate', $parent))
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(self::recordHeading('resources.dissociate_title'))
            ->modalSubmitActionLabel(static::chrome('resources.dissociate'))
            ->modalIcon('x')
            ->authorize(self::rowAllows($parent, 'dissociate')), $resource, $parent);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function dissociateBulkAction(string $resource, Model $parent): BulkAction
    {
        static::getForeignKeyRelationship($parent, 'dissociateBulkAction()');

        return self::writeAction(BulkAction::make(static::chrome('resources.dissociate_selected'))
            ->icon('x')
            ->action(static::getUrl($resource, 'bulkDissociate', $parent))
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(static::chrome('resources.dissociate_selected_title', ['label' => self::titleCasePluralModelLabel()]))
            ->modalSubmitActionLabel(static::chrome('resources.dissociate'))
            ->modalIcon('x'), $resource, $parent, 'dissociateAny');
    }

    /**
     * A modal of the manager's form() under the create operation, posting to this parent's store
     * route, with v5's second submit that keeps the modal open (`another: false` hides it).
     *
     * @param  class-string<resource>  $resource
     */
    public static function createAction(string $resource, Model $parent, bool $another = true): Action
    {
        $action = Action::make(static::chrome('resources.create', ['label' => static::getModelLabel()]))
            ->key('create')
            ->groupedIcon('plus')
            ->action(static::getUrl($resource, 'store', $parent))
            ->modalHeading(static::chrome('resources.create_title', ['label' => Resource::titleCase(static::getModelLabel())]))
            ->modalSubmitActionLabel(static::chrome('resources.create_submit'))
            ->schema(self::modalSchema(Operation::Create, $parent, 'createAction()'));

        return self::writeAction(self::withAnother($action, $another, 'createAnother', 'resources.create_another'), $resource, $parent, 'create');
    }

    /**
     * A modal of the manager's form() under the edit operation, prefilled from the row and putting
     * to this parent's update route.
     *
     * @param  class-string<resource>  $resource
     */
    public static function editAction(string $resource, Model $parent): Action
    {
        return self::writeAction(Action::make(static::chrome('resources.edit'))
            ->key('edit')
            ->tableIcon('square-pen')
            ->groupedIcon('square-pen')
            ->action(static::getUrl($resource, 'update', $parent))
            ->method('put')
            ->modalHeading(self::recordHeading('resources.edit_title'))
            ->modalSubmitActionLabel(static::chrome('resources.save_submit'))
            ->prefill()
            ->schema(self::modalSchema(Operation::Edit, $parent, 'editAction()'))
            ->authorize(self::rowAllows($parent, 'update')), $resource, $parent);
    }

    /**
     * v5's ViewAction over the manager's infolist(), drawn for a row the `view` policy allows. A
     * read, so a read only manager keeps it.
     *
     * @param  class-string<resource>  $resource
     */
    public static function viewAction(string $resource, Model $parent): ViewAction
    {
        $entries = static::forOwner($parent)->infolist(Infolist::make())->getComponents();

        // As v5's getDefaultActionSchemaResolver(): no infolist draws the form, disabled.
        if ($entries === []) {
            $entries = static::relationshipForm(Operation::View, $parent)->getComponents();
        }

        if ($entries === []) {
            throw new LogicException(sprintf('%s::viewAction() shows the manager\'s infolist() or, with none, its form(), and both declare nothing. Declare entries in infolist(), or build the ViewAction by hand with schema().', static::class));
        }

        return ViewAction::make()
            ->modalHeading(self::recordHeading('resources.view_title'))
            ->schema($entries)
            ->visible(static fn (?Model $record): bool => $record === null || static::canView($parent, $record));
    }

    /**
     * The bulk delete preset pointed at this parent's bulk destroy route.
     *
     * @param  class-string<resource>  $resource
     */
    public static function deleteBulkAction(string $resource, Model $parent): BulkAction
    {
        // The route is a POST, where the preset sends DELETE.
        return self::writeAction(DeleteBulkAction::make()
            ->action(static::getUrl($resource, 'bulkDestroy', $parent))
            ->method('post')
            ->modalHeading(static::chrome('resources.delete_selected_title', ['label' => self::titleCasePluralModelLabel()])), $resource, $parent, 'deleteAny');
    }

    /**
     * The fields form() declares, built for the operation the modal's route validates under. A
     * form() with none would make a modal that saves nothing, so it is refused.
     *
     * @return list<Component>
     */
    private static function modalSchema(Operation $operation, Model $parent, string $factory): array
    {
        $components = static::relationshipForm($operation, $parent)->getComponents();

        if ($components === []) {
            throw new LogicException(sprintf('%s::%s builds its modal from form(), which declares no fields. Declare them in form(), or build the action by hand.', static::class, $factory));
        }

        return $components;
    }

    /**
     * The delete preset pointed at this parent's destroy route.
     *
     * @param  class-string<resource>  $resource
     */
    public static function deleteAction(string $resource, Model $parent): Action
    {
        return self::writeAction(DeleteAction::make()
            ->action(static::getUrl($resource, 'destroy', $parent))
            ->modalHeading(self::recordHeading('resources.delete_title'))
            ->authorize(self::rowAllows($parent, 'delete')), $resource, $parent);
    }

    /**
     * The soft-delete family's actions: the presets pointed at this parent's routes. The manager
     * must opt into resolving trashed children (`recordRouteBindingWithoutScopes()`), and its
     * table() should carry a `TrashedFilter` so a trashed row is on screen to act on.
     *
     * @param  class-string<resource>  $resource
     */
    public static function restoreAction(string $resource, Model $parent): Action
    {
        return self::writeAction(RestoreAction::make()->action(static::getUrl($resource, 'restore', $parent))->modalHeading(self::recordHeading('actions.restore_title'))->authorize(self::rowAllows($parent, 'restore')), $resource, $parent);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function forceDeleteAction(string $resource, Model $parent): Action
    {
        return self::writeAction(ForceDeleteAction::make()->action(static::getUrl($resource, 'forceDelete', $parent))->modalHeading(self::recordHeading('actions.force_delete_title'))->authorize(self::rowAllows($parent, 'forceDelete')), $resource, $parent);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function restoreBulkAction(string $resource, Model $parent): BulkAction
    {
        return self::writeAction(RestoreBulkAction::make()->action(static::getUrl($resource, 'bulkRestore', $parent))->modalHeading(static::chrome('actions.restore_selected_title', ['label' => self::titleCasePluralModelLabel()])), $resource, $parent, 'restoreAny');
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function forceDeleteBulkAction(string $resource, Model $parent): BulkAction
    {
        return self::writeAction(ForceDeleteBulkAction::make()->action(static::getUrl($resource, 'bulkForceDelete', $parent))->modalHeading(static::chrome('actions.force_delete_selected_title', ['label' => self::titleCasePluralModelLabel()])), $resource, $parent, 'forceDeleteAny');
    }

    /**
     * The attach write.
     *
     * Unknown keys are dropped rather than written, so a fabricated id never reaches `attach()`.
     *
     * An already-attached key is skipped when duplicates are disallowed: two rows would otherwise
     * share a `_key`, the renderer's Vue key and selection identity, so ticking one would tick the
     * other. The picker's exclusion and this guard are the same rule enforced twice, because the
     * client's set is never trusted.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @param  list<int|string>  $keys
     * @param  array<string, mixed>  $pivotData
     * @return list<int|string> the keys actually attached
     */
    public static function handleAttach(BelongsToMany $relation, array $keys, array $pivotData): array
    {
        $related = $relation->getRelated();

        /** @var list<int|string> $existing */
        $existing = static::pickableQuery($related)->whereKey($keys)->pluck($related->getKeyName())->all();

        if (! static::allowsDuplicates()) {
            /** @var list<int|string> $attached */
            $attached = $relation->getQuery()->pluck($related->getQualifiedKeyName())->all();

            $existing = array_values(array_filter(
                $existing,
                static fn (int|string $key): bool => ! in_array((string) $key, array_map(strval(...), $attached), true),
            ));
        }

        if ($existing === []) {
            return [];
        }

        $relation->attach($existing, $pivotData);

        return $existing;
    }

    /**
     * The detach write, in two shapes because the keys mean two things.
     *
     * Without duplicates they are related-model keys, and Eloquent's `detach()` is parent-scoped
     * and morph-aware, so it is the whole write.
     *
     * With duplicates they are pivot keys, and the rows are resolved through the parent's relation
     * first, then deleted by the keys that survived. `newPivotStatement()` is not parent-scoped,
     * so deleting straight off it would let a crafted pivot key reach another parent's row. v5
     * deletes through the hydrated pivot model instead, which removes one row only when that model
     * carries its key attribute, and every duplicate otherwise.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @param  list<int|string>  $keys
     */
    public static function handleDetach(BelongsToMany $relation, array $keys): int
    {
        if ($keys === []) {
            return 0;
        }

        if (! static::allowsDuplicates()) {
            return $relation->detach($keys);
        }

        $pivotKey = static::pivotKeyName($relation);

        /** @var list<int|string> $confirmed */
        $confirmed = static::pivotQuery($relation)
            ->whereIn(static::qualifiedPivotColumn($relation, $pivotKey), $keys)
            ->get()
            ->map(static function (Model $record) use ($relation, $pivotKey): mixed {
                $pivot = $record->getRelationValue($relation->getPivotAccessor());

                return $pivot instanceof Model ? $pivot->getAttribute($pivotKey) : null;
            })
            ->filter(static fn (mixed $key): bool => $key !== null)
            ->values()
            ->all();

        if ($confirmed === []) {
            return 0;
        }

        return $relation->newPivotStatement()->whereIn($pivotKey, $confirmed)->delete();
    }

    /**
     * The associate write. `saveMany()` sets the foreign key and the morph type from the relation
     * itself, so MorphMany needs no branch and no inverse-relationship declaration.
     *
     * @param  HasMany<Model, Model>|MorphMany<Model, Model>  $relation
     * @param  list<int|string>  $keys
     * @return list<int|string>
     */
    public static function handleAssociate(HasMany|MorphMany $relation, array $keys): array
    {
        $related = $relation->getRelated();

        $models = static::pickableQuery($related)->whereKey($keys)->get();

        if ($models->isEmpty()) {
            return [];
        }

        $relation->saveMany($models->all());

        /** @var list<int|string> $saved */
        $saved = $models->map(static fn (Model $model): mixed => $model->getKey())->all();

        return $saved;
    }

    /**
     * The dissociate write: the foreign key back to null, over records resolved through the
     * parent's relation, so a key belonging to another parent dissociates nothing. The singular
     * action saves the model and the bulk action runs one UPDATE; the split exists because the
     * model save fires the events an application may listen for.
     *
     * @param  HasMany<Model, Model>|MorphMany<Model, Model>  $relation
     * @param  list<int|string>  $keys
     */
    public static function handleDissociate(HasMany|MorphMany $relation, array $keys, bool $bulk = false): int
    {
        if ($keys === []) {
            return 0;
        }

        $attributes = [$relation->getForeignKeyName() => null];

        if ($relation instanceof MorphMany) {
            $attributes[$relation->getMorphType()] = null;
        }

        if ($bulk) {
            return $relation->getQuery()->whereKey($keys)->update($attributes);
        }

        $dissociated = 0;

        foreach ($relation->getQuery()->whereKey($keys)->get() as $model) {
            foreach ($attributes as $column => $value) {
                $model->setAttribute($column, $value);
            }

            $model->save();
            $dissociated++;
        }

        return $dissociated;
    }

    public static function sendCreatedNotification(): void
    {
        Notification::make()->title(static::chrome('resources.created'))->success()->send();
    }

    public static function sendSavedNotification(): void
    {
        Notification::make()->title(static::chrome('resources.saved'))->success()->send();
    }

    public static function sendDeletedNotification(): void
    {
        Notification::make()->title(static::chrome('resources.deleted'))->success()->send();
    }

    /**
     * The count is the server's, from its own filtered query, never the count the client showed in
     * the confirm dialog: the two can diverge under a concurrent writer.
     */
    public static function sendRestoredNotification(): void
    {
        Notification::make()->title(static::chrome('resources.restored'))->success()->send();
    }

    public static function sendForceDeletedNotification(): void
    {
        Notification::make()->title(static::chrome('resources.force_deleted'))->success()->send();
    }

    public static function sendBulkDeletedNotification(int $count): void
    {
        Notification::make()
            ->title(self::bulkTitle('bulk_deleted', $count))
            ->success()
            ->send();
    }

    public static function sendAttachedNotification(): void
    {
        Notification::make()->title(static::chrome('resources.attached'))->success()->send();
    }

    public static function sendDetachedNotification(): void
    {
        Notification::make()->title(static::chrome('resources.detached'))->success()->send();
    }

    public static function sendBulkDetachedNotification(int $count): void
    {
        Notification::make()
            ->title(self::bulkTitle('bulk_detached', $count))
            ->success()
            ->send();
    }

    public static function sendAssociatedNotification(): void
    {
        Notification::make()->title(static::chrome('resources.associated'))->success()->send();
    }

    public static function sendDissociatedNotification(): void
    {
        Notification::make()->title(static::chrome('resources.dissociated'))->success()->send();
    }

    public static function sendBulkDissociatedNotification(int $count): void
    {
        Notification::make()
            ->title(self::bulkTitle('bulk_dissociated', $count))
            ->success()
            ->send();
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function redirectAfterMutation(string $resource, Model $parent): RedirectResponse
    {
        return redirect()->to(static::getRedirectUrl($resource, $parent));
    }

    /**
     * Resolves the parent from the reserved {record} parameter through the resource's own
     * resolveRecord, so a parent-level scope or custom key column the app declared applies here
     * too. A nested owner resolves under its parent chain as its own pages resolve it: the
     * boundary first (each ancestor 404 or 403), then the scoped record, so an owner under another
     * parent is the 404 a missing one is.
     *
     * @param  class-string<resource>  $resource
     */
    public static function resolveParent(string $resource, Request $request): Model
    {
        $key = $request->route('record');

        if (! is_string($key)) {
            throw new RuntimeException(sprintf(
                '%s expects a {record} route parameter; register the route through %s::routes().',
                static::class,
                static::class,
            ));
        }

        $resource::enterParentBoundary();

        $owner = $resource::resolveRecord($key);

        $resource::assertWithinParent($owner);

        return $owner;
    }

    /**
     * @return class-string<FormRequest>
     */
    protected static function requireRequest(?string $class, string $property): string
    {
        if ($class === null) {
            throw new RuntimeException(sprintf(
                '%s registers mutation routes, so it must declare $%s naming a FormRequest.',
                static::class,
                $property,
            ));
        }

        /** @var class-string<FormRequest> $class */
        return $class;
    }
}
