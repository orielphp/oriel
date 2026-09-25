<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\RelationManagers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\OptionSearch;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A relation manager: the child records of one parent record, as a Table with
 * its own state and its own mutation endpoints (ADR-0037 R1).
 *
 * Filament v5's RelationManager is a Livewire component, which is the one thing
 * this substrate cannot reproduce: there is no warm component to hold state
 * across requests. What survives the translation is the anatomy, verified live
 * against v5.x — the static $relationship, table(), an optional form(), and the
 * relationship types it will manage — and what replaces the component is a set
 * of parent-scoped routes plus the ADR-0037 T1 table identity.
 *
 * ADR-0029 found a Resource to be protocol-invisible composition and asked
 * whether the collapse earned a class. A relation manager clears that bar for a
 * reason a Resource did not have: it owns a SECURITY BOUNDARY. Every child is
 * resolved through its parent's own relation, so a child id belonging to a
 * different parent is a 404 by construction rather than by an app remembering
 * to scope its query. That check is the thing a hand-rolled pattern forgets,
 * and forgetting it leaks another parent's rows.
 *
 * PLACEMENT IS THE AUTHOR'S (ADR-0037 R3). There is no auto-placement and no
 * nested-table node: getTable() returns an ordinary Table the author puts
 * wherever they want in content(), including inside a Section or a Tab. This
 * corrects the parity report's long-standing claim that relation managers need
 * a new node type; a Table has always nested.
 *
 * THIS CLASS USES ResolvesChrome SINCE 2026-09-08, and the paragraph it
 * replaces is worth stating because the decision it deferred is the one that
 * was taken. It read: the class carries 63 static methods against one instance
 * method, because a relation manager is addressed as a type and never held as
 * an object, so `chrome()` being an INSTANCE method meant the seam could not
 * reach one of these 29 calls, and adding the trait would have been an
 * abstraction with no consumer. The seam went onto BaseFilter, Constraint and
 * Page instead (ADR-0016 amendment, 2026-09-04), and the open question was
 * filed verbatim: "Whether `chrome()` should become static so this cluster
 * becomes reachable at all". The ninth election answered it yes on a spent
 * falsifier, `chrome()` is now `protected static`, and all 29 sites route
 * through the loud-miss guard. Nothing about the class changed to allow this;
 * the helper moved.
 */
/**
 * @phpstan-consistent-constructor
 */
abstract class RelationManager
{
    use ResolvesChrome;

    /**
     * The parent's relationship method name (v5's property, same name). A
     * relation manager without one cannot resolve anything.
     */
    protected static string $relationship;

    /**
     * The FormRequest classes guarding the mutation routes, following the
     * ADR-0029 R3 convention rather than inventing a second validation story.
     * Named for the routes they guard, and required at registration.
     */
    protected static ?string $storeRequest = null;

    protected static ?string $updateRequest = null;

    /**
     * The FormRequest guarding the pivot fields an attach modal submits. Unlike
     * $storeRequest/$updateRequest it is OPTIONAL, because `recordId` is core's
     * own envelope field (validated inline beside the bulk envelope's `mode`,
     * the ADR-0019 precedent) and an attach with no pivot data has no author
     * fields to validate. Declaring pivot fields without it is refused at
     * construction, so the pivot data cannot silently vanish (ADR-0047 D1).
     */
    protected static ?string $attachRequest = null;

    /**
     * Whether the same related record may be attached more than once (v5's
     * `allowDuplicates()`, ADR-0047 D4). Turning it on changes ROW IDENTITY: a
     * row is then a pivot row, keyed by the pivot's own key.
     */
    protected static bool $allowsDuplicates = false;

    /**
     * The attribute whose value labels a record in the attach or associate
     * picker (v5's `recordTitleAttribute`). Required before either picker can
     * render, since Oriel has no record-title concept to fall back on.
     */
    protected static ?string $recordTitleAttribute = null;

    /** The related model's label, as `Resource::$modelLabel` is to a resource. */
    protected static ?string $recordLabel = null;

    /**
     * Whether the picker's options ride the attach or associate modal rather than
     * arriving from the options route (v5's `preloadRecordSelect()`, ADR-0061 V4).
     *
     * A PORT RE-SHAPED ONTO THE MANAGER, and re-verified at v5.7.6: v5 puts this
     * on the ACTION (`AttachAction.php:169-174`, and identically on
     * `AssociateAction.php:155-160`) and does NOT delegate to the field's own
     * `preload()` — it runs its own options closure eagerly. Oriel's picker is
     * built by the manager, which is what knows the relationship, the route and
     * the scope, so the lever lives with them.
     */
    protected static bool $preloadRecordSelect = false;

    /**
     * The columns the picker's search ORs across (v5's
     * `recordSelectSearchColumns()`, `AttachAction.php:201-206`). Null takes the
     * declared `$recordTitleAttribute`, which is v5's own `??=` fallback and the
     * one column this search has always used.
     *
     * @var list<string>|null
     */
    protected static ?array $recordSelectSearchColumns = null;

    /** The child table. Receives a Table already scoped, identified, and named. */
    abstract public function table(Table $table): Table;

    /**
     * The child form, used by the create and edit modal actions. Optional
     * exactly as v5's is: a relation manager whose rows are edited some other
     * way (or not at all) returns the builder untouched.
     */
    public function form(Form $form): Form
    {
        return $form;
    }

    /**
     * The manager's form(), built only to save through (and read) its relation
     * containers (ADR-0104 D7), so its url is never rendered. Built for the
     * operation the route performs, as v5's CreateAction and EditAction build
     * theirs: without one, a container shown only on create or on edit was
     * hidden when its route saved, and written nowhere (the ADR-0105 review's F3).
     */
    public static function relationshipForm(?Operation $operation = null): Form
    {
        return (new static)->form(Form::make('/')->operation($operation));
    }

    /**
     * A modal posting to a manager's store or update route has its relation
     * fields saved through form() alone, and to any other of its routes not at
     * all, so such a field would be validated and then written nowhere while
     * the reader is told it saved. Refused while the modal builds, the records() precedent (ADR-0102).
     * A url no manager's route answers is the application's
     * own, which saves through the app-called seam.
     *
     * @param  list<string>  $drawn  the relation fields the modal draws, by full name
     */
    public static function refuseRelationFieldsItCannotSave(string $url, string $method, array $drawn): void
    {
        if ($drawn === []) {
            return;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($url, strtoupper($method)));
        } catch (HttpException) {
            return;
        }

        $manager = $route->defaults['relationManager'] ?? null;

        if (! is_string($manager) || ! is_subclass_of($manager, self::class)) {
            return;
        }

        $write = $route->getActionMethod();
        $saved = match ($write) {
            'store' => $manager::relationshipForm(Operation::Create)->relationshipFieldNamesUnderOperation(),
            'update' => $manager::relationshipForm(Operation::Edit)->relationshipFieldNamesUnderOperation(),
            default => [],
        };
        $undeclared = array_values(array_diff($drawn, $saved));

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

    public static function getRelationshipName(): string
    {
        if (! isset(static::$relationship) || static::$relationship === '') {
            throw new RuntimeException(sprintf(
                '%s must declare a $relationship naming the parent method it manages.',
                static::class,
            ));
        }

        return static::$relationship;
    }

    /**
     * The query string identity this manager's table takes (ADR-0037 T1),
     * mirroring v5, which auto-assigns Str::lcfirst(class_basename(static::class))
     * to every relation manager so two managers on one page never collide.
     *
     * Ours is the relationship name rather than the class basename, because it
     * is what an author reads in the URL and it is already unique per parent:
     * two managers of the same relationship on one page would be the same
     * table twice. Override for a URL that reads better.
     */
    public static function getQueryStringIdentifier(): string
    {
        return Str::camel(static::getRelationshipName());
    }

    /** The URL segment this manager's routes sit under. */
    public static function getSlug(): string
    {
        return Str::kebab(static::getRelationshipName());
    }

    /**
     * The parent's relation instance, with the type refusal.
     *
     * ADR-0047 widened the accepted set from {HasMany, MorphMany} to include the
     * two pivot types. MorphToMany extends BelongsToMany in Eloquent, so the
     * union covers it without naming it; the write path branches nowhere on the
     * morph case, because Eloquent's own attach()/detach() set the morph type.
     *
     * WHAT REMAINS REFUSED, and why it is not an oversight: HasManyThrough (and
     * HasOneThrough) cannot be created through, so accepting one would introduce
     * a second class of relation manager that legitimately has no create action.
     * Re-verified against v5.7.4, which lists it as compatible and then has
     * `getRelationshipQuery()` special-case it with a bare
     * `select("{related_table}.*")` (tables/src/Table/Concerns/HasQuery.php:92)
     * and offers it neither attach nor associate: its own action set for a
     * through relation is read-only in practice.
     *
     * v5 accepts any relationship name and lets an unsupported one die deep
     * inside an action as a TypeError at click time (its AttachAction merely
     * assert()s). Refusing at construction with the supported list named is the
     * doctrine's "parity is the floor" applied: same capability, better failure.
     *
     * @return HasMany<Model, Model>|MorphMany<Model, Model>|BelongsToMany<Model, Model>
     */
    public static function getRelationship(Model $parent): HasMany|MorphMany|BelongsToMany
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

        if (! $relation instanceof HasMany && ! $relation instanceof MorphMany && ! $relation instanceof BelongsToMany) {
            throw new InvalidArgumentException(sprintf(
                'The relation manager %s manages "%s", which is a %s. A relation manager manages HasMany, MorphMany, BelongsToMany and MorphToMany; the through relationships are refused because they cannot be created through.',
                static::class,
                $name,
                $relation instanceof Relation ? class_basename($relation) : get_debug_type($relation),
            ));
        }

        return $relation;
    }

    /**
     * The pivot relation, for the paths that only exist for one (ADR-0047 D1).
     * Refusing here rather than type-erroring later is what makes an attach
     * action on a HasMany manager a construction-time message.
     *
     * @return BelongsToMany<Model, Model>
     */
    public static function getPivotRelationship(Model $parent, string $capability): BelongsToMany
    {
        $relation = static::getRelationship($parent);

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
     * The inverse (HasMany/MorphMany) twin of the guard above, for the associate
     * family. v5 reaches the same refusal through a docblock type hint and an
     * `$inverseRelationship` that resolves to nothing useful on a pivot type.
     *
     * @return HasMany<Model, Model>|MorphMany<Model, Model>
     */
    public static function getForeignKeyRelationship(Model $parent, string $capability): HasMany|MorphMany
    {
        $relation = static::getRelationship($parent);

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
     * Whether the same related record may appear more than once (ADR-0047 D4),
     * v5's `allowsDuplicates()`.
     *
     * The FLAG sits here rather than on the Table, which is where v5's live
     * property is, and rule 10 is why: v5's Table owns the relationship
     * (`Table::getRelationship()`), so it can answer this; Oriel's Table owns a
     * Builder and cannot. The relation manager is the seam that knows, and it
     * configures the Table's row identity from here. (v5 also carries a
     * deprecated `$allowsDuplicates` on the RelationManager itself, which is the
     * same location for the same reason.)
     */
    public static function allowsDuplicates(): bool
    {
        return static::$allowsDuplicates;
    }

    /**
     * THE accessor, following the ADR-0029 M3 getTable() precedent: the one
     * place the child table is built, so a page render and a bulk route
     * resolving select-all-matching cannot drift.
     *
     * The Table arrives already scoped to the parent's own relation, already
     * carrying its query string identity, and — this is the part that matters —
     * unable to see a sibling parent's rows, because the query IS the relation.
     */
    public static function getTable(Model $parent): Table
    {
        $relation = static::getRelationship($parent);

        $table = Table::make(static::getSlug())
            ->queryStringIdentifier(static::getQueryStringIdentifier())
            ->query(
                $relation instanceof BelongsToMany
                    ? static::pivotQuery($relation)
                    : $relation->getQuery(),
            );

        if ($relation instanceof BelongsToMany && static::allowsDuplicates()) {
            // A row is a PIVOT row now, so its identity is the pivot's own key
            // (ADR-0047 D4). The display path reads the hydrated pivot; the
            // query column and its alias are what the select below produced.
            $pivotKey = static::pivotKeyName($relation);

            $table->recordKey(
                $relation->getPivotAccessor().'.'.$pivotKey,
                static::qualifiedPivotColumn($relation, $pivotKey),
                'pivot_'.$pivotKey,
            );
        }

        if ($relation instanceof BelongsToMany) {
            // Unconditional, because whether the sequence is a pivot column is
            // decided by the column name the subclass's table() picks, which is
            // named after this runs (ADR-0094). The key column forks exactly as
            // v5's does: the pivot's own key identifies a row under duplicates,
            // the related key otherwise, which is the same fork recordKey()
            // makes above.
            $table->reorderPivot(
                fn (): QueryBuilder => $relation->newPivotQuery(),
                $relation->getPivotAccessor(),
                static::allowsDuplicates() ? static::pivotKeyName($relation) : $relation->getRelatedPivotKeyName(),
                static::pivotColumns($relation),
            );
        }

        return (new static)->table($table);
    }

    /**
     * `qualifyPivotColumn()` is typed to return an Expression as well as a
     * string; a plain column name always comes back as a string, and this keeps
     * the concatenations that build the aliases honest about it.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     */
    protected static function qualifiedPivotColumn(BelongsToMany $relation, string $column): string
    {
        $qualified = $relation->qualifyPivotColumn($column);

        return is_string($qualified) ? $qualified : $relation->getTable().'.'.$column;
    }

    /**
     * The pivot table's own key name, which the duplicates regime keys rows by.
     * v5 reads it off the pivot CLASS (`app($relationship->getPivotClass())
     * ->getKeyName()`), and so does this, so a custom pivot model with a
     * non-`id` key is honoured the same way.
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
     * Every pivot column the table selects: the two pivot foreign keys, whatever
     * `withPivot()` declared, and, under the duplicates regime, the pivot's own
     * key. Laravel's protected `aliasedPivotColumns()` is the same list minus
     * that last entry; this is built from public API instead of invading it.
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
     * The pivot table's query, with the pivot data selected and hydrated
     * (ADR-0047 D3).
     *
     * THE PROBLEM THIS SOLVES. Eloquent puts pivot handling on the RELATION's
     * `get()`/`paginate()` (`BelongsToMany::get()` adds `shouldSelect()` then
     * calls the protected `hydratePivotRelation()`), and Oriel's Table takes a
     * Builder. So `$relation->getQuery()` alone reaches neither: a `pivot.role`
     * column would resolve to null and say nothing about why.
     *
     * The fix rides `afterQuery()`, which Eloquent applies inside `get()` and
     * therefore inside `paginate()` too, and builds the pivot from PUBLIC API
     * (`newExistingPivot`, `getPivotAccessor`, `setRelation`). Filament reaches
     * the same end by `invade()`-ing two protected Laravel methods; that is not
     * needed here.
     *
     * TWO DIVERGENCES FROM v5, both deliberate. First, v5 SKIPS the aliasing
     * when duplicates are allowed (tables/src/Table/Concerns/HasQuery.php:100),
     * which leaves pivot columns bare and collides the pivot's `id` with the
     * related model's inside `select "pivot".*, "related".*` while
     * `getTableRecordKey()` reads that very attribute. Oriel aliases in BOTH
     * modes, so nothing collides. Second, and because of the first, v5 has two
     * pivot naming conventions (`pivot.role` when deduplicated, bare `role` when
     * not) that its own summarizer has to branch on
     * (tables/src/Concerns/CanSummarizeRecords.php:123-127). Oriel has one:
     * `pivot.role`, always.
     *
     * Pivot casts come out right for free rather than through v5's alias-level
     * `withCasts()`: the values land on a real Pivot instance, so the pivot
     * class's own casts apply when the column reads them.
     *
     * @param  BelongsToMany<Model, Model>  $relation
     * @return Builder<Model>
     */
    protected static function pivotQuery(BelongsToMany $relation): Builder
    {
        $query = $relation->getQuery();
        $columns = static::pivotColumns($relation);
        $accessor = $relation->getPivotAccessor();

        // https://github.com/laravel/framework/issues/4962, the same ambiguity
        // v5 guards: without the related table's wildcard, a pivot column
        // sharing a name with a related column wins the bare select.
        $query->addSelect($query->getModel()->getTable().'.*');

        foreach ($columns as $column) {
            $query->addSelect(static::qualifiedPivotColumn($relation, $column).' as pivot_'.$column);
        }

        // The guard is load bearing, not defensive noise: Eloquent applies
        // afterQuery callbacks to pluck() results too, where the collection
        // holds scalars rather than models (Eloquent\Builder::pluck), and
        // matchingKeys() plucks.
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
     * THE SECURITY BOUNDARY (ADR-0037 R1). A child is resolved through its
     * parent's relation, never through the child model's own query, so a key
     * belonging to a different parent raises ModelNotFoundException and Laravel
     * renders the same 404 as a key that does not exist at all. The two cases
     * are deliberately indistinguishable to the caller: telling them apart
     * would confirm the existence of another parent's record.
     */
    public static function resolveRecord(Model $parent, int|string $key): Model
    {
        $relation = static::getRelationship($parent);

        if ($relation instanceof BelongsToMany && static::allowsDuplicates()) {
            // The key the row action sent is a PIVOT key under this regime, so
            // resolving it as a related-model key would find the wrong row (or,
            // worse, the right model on the wrong pivot row). v5 branches the
            // same way in resolveTableRecord() via wherePivot().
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
     * Global scopes to drop when resolving one child {record} (ADR-0080 D2),
     * the RelationManager's half of the seam `Resource` gained at the same
     * time. Empty by default; a manager whose related model soft-deletes
     * returns `[SoftDeletingScope::class]` so a trashed child can be opened,
     * restored and force deleted rather than 404ing.
     *
     * WHY A SCOPE LIST HERE AND NOT A QUERY, which is what `Resource` takes and
     * what v5's `getRecordRouteBindingEloquentQuery()` is. It was a query first
     * and the tests caught it: `resolveRecord()` has TWO query paths, a
     * pivot-keyed `firstOrFail()` under the allowDuplicates regime and a
     * relation `findOrFail()` otherwise, and the second one is a `Relation`
     * rather than a `Builder`. Reaching through it with `getQuery()` to satisfy
     * a Builder-typed seam silently drops the pivot-column selection
     * `BelongsToMany::find()` adds, which reddened two relation-manager tests
     * on pivot attributes that had simply stopped arriving. A scope list has no
     * such hazard: both a `Builder` and a `Relation` forward
     * `withoutGlobalScopes()` and neither loses anything by it.
     *
     * The narrowing costs nothing real. v5's own generated override is exactly
     * `->withoutGlobalScopes([SoftDeletingScope::class])`, so a scope list
     * expresses the whole of what this seam is for, and it cannot be used to
     * widen resolution past the parent — which the security boundary documented
     * on `resolveRecord()` above depends on and a query-returning override
     * could quietly break.
     *
     * @return list<class-string<Scope<covariant Model>>>
     */
    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [];
    }

    /**
     * The picker's options (ADR-0047 D2), riding the ADR-0031 pairs encoding
     * that `Resource::searchOptions()` already answers with, so the client is
     * the shipped async Select and no new wire contract appears.
     *
     * ALREADY-RELATED RECORDS ARE EXCLUDED, unless duplicates are allowed.
     * The exclusion is a subquery over the relation ITSELF, which buys two
     * properties v5 pays for separately: it is morph-safe, because a
     * MorphToMany relation already constrains the morph type (v5 has to add
     * that constraint by hand in TableSelect's Livewire component), and it
     * needs no `$inverseRelationship`, because it never leaves the parent's own
     * relation to ask the child about it.
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    public static function attachableOptions(Model $parent, string $search): array
    {
        $relation = static::getRelationship($parent);
        $title = static::getRecordTitleAttribute();
        $related = $relation->getRelated();

        $query = $related->newQuery();

        if (! ($relation instanceof BelongsToMany && static::allowsDuplicates())) {
            // A subquery over the relation, scoped to the columns that identify
            // the related record. Legal even for a self-referencing relation
            // (v5's issue 8067), because the inner FROM shadows the outer one.
            $query->whereNotIn(
                $related->getQualifiedKeyName(),
                $relation->getQuery()->select(static::relatedKeyColumn($relation))->getQuery(),
            );
        }

        // ADR-0061 V4. This used to be one unescaped, unqualified
        // `where($title, 'like', '%'.$search.'%')`: a reader searching for `%`
        // matched every record, and the bare column was ambiguous beside the
        // subquery above. Both are gone with the shared compiler, which the form
        // select already used, and the declared columns now OR across it.
        $query = OptionSearch::apply(
            $query,
            static::getRecordSelectSearchColumns(),
            $search,
            sprintf('picker search column on %s', static::class),
        );

        $query = static::modifyPickerQuery($query, $search);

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
     * The column that identifies the related record inside the relation's own
     * query: the pivot's related key for a pivot type, and the child's own key
     * for a foreign-key type (the associate family).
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
     * v5's `recordSelectOptionsQuery()`, at the seam that does the work.
     *
     * The AUTHORING SITE differs from v5 and the reason is rule 10: v5's closure
     * runs inside an action on a warm Livewire component, so the action is where
     * it can live; Oriel's picker search runs on the options ROUTE, which the
     * relation manager owns, so this is where an author can reach the query at
     * all. Same capability, one seam over.
     *
     * IT SHAPES THE ACCEPTED SET AS WELL AS THE PICKER (ADR-0061 B1). Until
     * 2026-08-12 this ran on the options route alone, so a manager that narrowed
     * its picker still attached whatever key the client posted: the picker was a
     * suggestion and the boundary was elsewhere. That is the ADR-0054 rule
     * ("a scoped options source is also the accepted set") broken on a shipped
     * surface, and v5 was not behind it either, since AttachAction re-applies its
     * own closure in the action handler before resolving the record
     * (`AttachAction.php:94-105`, v5.7.6).
     *
     * The write path calls it with an EMPTY search, which is the same call the
     * unsearched picker makes, so a closure sees one shape rather than a special
     * write-time case. v5 passes `null` there instead; Oriel's signature has no
     * null to pass and the unsearched read already means "".
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public static function modifyPickerQuery(Builder $query, string $search): Builder
    {
        return $query;
    }

    /**
     * The accepted set for a write into the relation: the related model's own
     * query, narrowed by the same closure the picker is narrowed by.
     *
     * Attach and associate resolve their submitted keys through this rather than
     * through a bare `newQuery()`, so an out-of-scope key resolves to nothing and
     * is dropped exactly as a forged key already was. Detach and dissociate do
     * NOT: the scope governs what may ENTER the relation, never what may leave
     * it, or a record attached before the scope existed would be stuck in the
     * relation permanently.
     *
     * @return Builder<covariant Model>
     */
    protected static function pickableQuery(Model $related): Builder
    {
        return static::modifyPickerQuery($related->newQuery(), '');
    }

    /** v5's `optionsLimit`, defaulted the same way the Select's is. */
    public static function getPickerOptionsLimit(): int
    {
        return 50;
    }

    /** v5's `isRecordSelectPreloaded()` (`AttachAction.php:181-184`). */
    public static function preloadsRecordSelect(): bool
    {
        return static::$preloadRecordSelect;
    }

    /**
     * The picker's search columns, falling back to the record title attribute
     * exactly as v5's `$searchColumns ??= [$titleAttribute]` does
     * (`AttachAction.php:251`). A dot traverses, per the one OptionSearch dialect.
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
     * Registers the parent-scoped mutation endpoints beneath a resource, called
     * from the application's own routes file so the surrounding group owns the
     * middleware, exactly as Resource::routes() is.
     *
     * The shape is /{resource-slug}/{record}/{relationship-slug}/{child}. The
     * parameter names `record` (the parent) and `child` are reserved on these
     * routes, extending ADR-0029's reservation of `record` and `resource`
     * rather than inventing a per-resource parameter name. Route names are
     * {resource-slug}.{relationship-slug}.{action}.
     *
     * Every route carries the manager class as a `relationManager` default, the
     * same mechanism that lets ADR-0029's generic page classes serve any
     * resource.
     *
     * The prefix defaults to the resource's slug and is overridable for the
     * same reason Resource::routes()'s is: an application may path a resource
     * somewhere other than its slug, and the child routes have to follow the
     * parent's actual path. Route NAMES stay keyed on the slug either way, so
     * getUrl() resolves identically however the paths are prefixed.
     *
     * @param  class-string<resource>  $resource
     */
    public static function routes(string $resource, ?string $prefix = null): void
    {
        // Fail fast at registration rather than at first submit, the ADR-0029
        // R3 rule. Both mutation routes always bind, so both requests are
        // always required.
        static::getStoreRequest();
        static::getUpdateRequest();

        $slug = $resource::getSlug();
        $relation = static::getSlug();
        $manager = static::class;
        $name = "{$slug}.{$relation}";

        // BEFORE the CRUD group, which is the whole point: that group ends with a
        // bare `GET /{child}`, and Laravel resolves an ambiguous match in
        // REGISTRATION order, so a literal `GET /attachable` registered after it
        // is swallowed and 404s. This is the ADR-0036 E4 ordering lesson, which
        // ADR-0037 applied to `bulk-destroy` and ADR-0047 first got wrong for the
        // picker: the route existed, was named, and resolved to `show` with a
        // child keyed "attachable".
        static::relationshipRoutes($resource, $prefix);

        Route::prefix(($prefix ?? $slug)."/{record}/{$relation}")
            ->group(static function () use ($name, $manager, $resource): void {
                Route::post('/', [RelationManagerController::class, 'store'])
                    ->name("{$name}.store")->defaults('relationManager', $manager)->defaults('resource', $resource);

                // Before {child}, so the literal segment is not swallowed by a
                // child keyed "bulk-destroy" (the ADR-0036 E4 ordering lesson).
                Route::post('/bulk-destroy', [RelationManagerController::class, 'bulkDestroy'])
                    ->name("{$name}.bulkDestroy")->defaults('relationManager', $manager)->defaults('resource', $resource);

                // The ADR-0018 A2 prefill target: an edit modal whose
                // prefill() reuses its action url content-negotiates that url
                // to JSON, which means the PUT path needs a GET twin. It
                // resolves the child through the parent exactly as the
                // mutations do, so prefill cannot read across the boundary
                // either.
                Route::get('/{child}', [RelationManagerController::class, 'show'])
                    ->name("{$name}.show")->defaults('relationManager', $manager)->defaults('resource', $resource);

                Route::put('/{child}', [RelationManagerController::class, 'update'])
                    ->name("{$name}.update")->defaults('relationManager', $manager)->defaults('resource', $resource);

                Route::delete('/{child}', [RelationManagerController::class, 'destroy'])
                    ->name("{$name}.destroy")->defaults('relationManager', $manager)->defaults('resource', $resource);
            });
    }

    /**
     * The routes that exist only for one FAMILY of relationship (ADR-0047 D1):
     * attach/detach for the pivot types, associate/dissociate for the
     * foreign-key types. Registered per type rather than universally, so a
     * HasMany manager never binds an attach endpoint that could only fail, and
     * the picker route is named for what it actually lists.
     *
     * The type is resolved at REGISTRATION from the resource's own model,
     * instantiated but never persisted or queried: a relationship method builds
     * its Relation from the parent instance without touching the database. That
     * makes an unsupported relationship a boot-time error rather than a click-
     * time one, which is the same fail-fast posture ADR-0029 R3 took for the
     * FormRequests.
     *
     * @param  class-string<resource>  $resource
     */
    protected static function relationshipRoutes(string $resource, ?string $prefix): void
    {
        $slug = $resource::getSlug();
        $relation = static::getSlug();
        $manager = static::class;
        $name = "{$slug}.{$relation}";

        $model = $resource::getModel();
        $isPivot = static::getRelationship(new $model) instanceof BelongsToMany;

        Route::prefix(($prefix ?? $slug)."/{record}/{$relation}")
            ->group(static function () use ($name, $manager, $resource, $isPivot): void {
                $bind = static fn (\Illuminate\Routing\Route $route, string $action): \Illuminate\Routing\Route => $route
                    ->name("{$name}.{$action}")
                    ->defaults('relationManager', $manager)
                    ->defaults('resource', $resource);

                if ($isPivot) {
                    $bind(Route::post('/attach', [RelationManagerController::class, 'attach']), 'attach');
                    $bind(Route::post('/bulk-detach', [RelationManagerController::class, 'bulkDetach']), 'bulkDetach');
                    $bind(Route::get('/attachable', [RelationManagerController::class, 'pickable']), 'attachable');
                    $bind(Route::delete('/{child}/detach', [RelationManagerController::class, 'detach']), 'detach');

                    return;
                }

                $bind(Route::post('/associate', [RelationManagerController::class, 'associate']), 'associate');
                $bind(Route::post('/bulk-dissociate', [RelationManagerController::class, 'bulkDissociate']), 'bulkDissociate');
                $bind(Route::get('/associatable', [RelationManagerController::class, 'pickable']), 'associatable');
                $bind(Route::delete('/{child}/dissociate', [RelationManagerController::class, 'dissociate']), 'dissociate');
            });
    }

    /**
     * A mutation URL for this manager, relative like every URL the wire
     * carries. The parent is bound now; the child, where the action takes one,
     * stays as the {key} placeholder the row action substitutes per record.
     *
     * @param  class-string<resource>  $resource
     */
    public static function getUrl(string $resource, string $action, Model $parent): string
    {
        $known = [
            'store', 'show', 'update', 'destroy', 'bulkDestroy',
            'attach', 'detach', 'bulkDetach', 'attachable',
            'associate', 'dissociate', 'bulkDissociate', 'associatable',
        ];

        if (! in_array($action, $known, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown relation manager action "%s"; known actions are "%s".',
                $action,
                implode('", "', $known),
            ));
        }

        $parameters = ['record' => $parent->getKey()];

        if (in_array($action, ['show', 'update', 'destroy', 'detach', 'dissociate'], true)) {
            // The literal placeholder the row action substitutes per row, kept
            // unencoded so it survives route() (ADR-0033's {key} convention).
            $parameters['child'] = '__KEY__';
        }

        $url = route("{$resource::getSlug()}.".static::getSlug().".{$action}", $parameters, absolute: false);

        return str_replace('__KEY__', '{key}', $url);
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
     * The pivot half of an edit (ADR-0047 D3). v5 does this inside EditAction,
     * hardcoded and gated on `$relationship instanceof BelongsToMany`: fill
     * merges the pivot's attributes flat into the form data, and save splits
     * them back out with `Arr::only`/`Arr::except` and updates the pivot model
     * separately. Both halves live here instead, because the fill is a route
     * (`show`) and the save is a route (`update`) rather than two closures on a
     * warm component.
     *
     * The field names are FLAT and equal to the pivot column names, exactly as
     * v5's are; the `pivot.` prefix is the table-column convention and does not
     * appear in a form.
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
     * The pivot columns an author may edit: whatever `withPivot()` declared,
     * minus the two pivot foreign keys and the pivot's own key, which identify
     * the row rather than describe it. v5 filters on `getPivotColumns()` alone,
     * which does not include those keys either.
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
     * The v5-named mutation hooks, matching ADR-0029 R3 so a relation
     * manager's mutation story reads identically to a resource's.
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
        return static::getRelationship($parent)->create($data);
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
     * Where a mutation lands. The parent's edit page, because that is where the
     * relation table the author placed actually lives.
     *
     * @param  class-string<resource>  $resource
     */
    public static function getRedirectUrl(string $resource, Model $parent): string
    {
        return $resource::getUrl('edit', ['record' => $parent]);
    }

    /**
     * The related model's label, derived exactly as `Resource::getModelLabel()`
     * derives its own (the v5 derivation): the lowercased headline of the class
     * basename. Overridable for the same reason a resource's is.
     */
    public static function getRecordLabel(): string
    {
        $model = static::$recordLabel;

        if ($model !== null) {
            return $model;
        }

        return Str::of(Str::singular(Str::headline(static::getRelationshipName())))
            ->lower()
            ->toString();
    }

    /**
     * The picker field (ADR-0047 D2). `recordId` is v5's field name, and the
     * value it carries is the related record's key in both families.
     *
     * It is public because an author who wants a preloaded or multiple picker
     * composes their own schema from it, exactly as a v5 author re-includes
     * `$action->getRecordSelect()`. Unlike v5's, dropping it is not possible by
     * accident: attachAction() always includes it, and the pivot fields go
     * BESIDE it rather than replacing the schema.
     *
     * @param  class-string<resource>  $resource
     */
    public static function recordSelect(string $resource, Model $parent, bool $multiple = false): Select
    {
        $isPivot = static::getRelationship($parent) instanceof BelongsToMany;

        $select = Select::make('recordId')
            ->label(static::chrome('resources.record'))
            ->searchable()
            ->multiple($multiple)
            ->optionsUrl(static::getUrl($resource, $isPivot ? 'attachable' : 'associatable', $parent));

        // ADR-0061 V4: `options` and `optionsUrl` COEXIST, which is exactly the
        // shape D3 predicted and needs no protocol change — the list rides the
        // modal and the url still serves search. The picker declares no
        // relationship() on the field, so the field's own lazy gate never fires
        // and there is no lazyOptions flag to reconcile.
        //
        // Capped at the picker's optionsLimit, as v5 caps its own eager list
        // (`AttachAction.php:349` passes `optionsLimit`, applied at `:237-239`).
        // Unlike the filter's preload this list is NOT a whitelist — the write
        // path re-derives the accepted set through pickableQuery() (ADR-0061 B1) —
        // so truncating it costs nothing but a scroll.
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
     * v5's AttachAction, as an ordinary Action node (ADR-0047 D1). There is no
     * new node TYPE: an attach action is the shipped modal-form action whose
     * schema is a record select plus the author's pivot fields, pointed at the
     * attach route.
     *
     * The FACTORY sits on the manager rather than in a named AttachAction class
     * because the manager is what knows the relationship, the route, and the
     * picker URL; v5's action learns all three from a warm Livewire component
     * that has no counterpart here. The v5 NAME is kept as the method name, the
     * same trade ADR-0037 made for queryStringIdentifier.
     *
     * @param  class-string<resource>  $resource
     * @param  list<Component>  $pivotFields
     */
    public static function attachAction(string $resource, Model $parent, array $pivotFields = [], bool $multiple = false): Action
    {
        static::getPivotRelationship($parent, 'attachAction()');

        if ($pivotFields !== [] && static::$attachRequest === null) {
            throw new InvalidArgumentException(sprintf(
                '%s passes pivot fields to attachAction(), so it must declare $attachRequest naming a FormRequest that validates them: pivot data reaches the write through validated(), so without one it would be silently dropped.',
                static::class,
            ));
        }

        return Action::make(static::chrome('resources.attach', ['label' => static::getRecordLabel()]))
            ->action(static::getUrl($resource, 'attach', $parent))
            ->modalHeading(static::chrome('resources.attach_title', ['label' => static::getRecordLabel()]))
            ->modalSubmitActionLabel(static::chrome('resources.attach_submit'))
            ->schema([static::recordSelect($resource, $parent, $multiple), ...$pivotFields]);
    }

    /**
     * v5's DetachAction: a confirm, never a form. `{key}` is the row's own key,
     * which under the duplicates regime is the PIVOT key, so the same URL shape
     * serves both modes.
     *
     * v5 additionally gives it an icon and a modal icon; Oriel's Action has no
     * icon surface at all (hiddenLabel() refuses for the same reason), so the
     * chrome is label and colour only. Recorded rather than silently dropped.
     *
     * @param  class-string<resource>  $resource
     */
    public static function detachAction(string $resource, Model $parent): Action
    {
        static::getPivotRelationship($parent, 'detachAction()');

        return Action::make(static::chrome('resources.detach'))
            ->action(static::getUrl($resource, 'detach', $parent))
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(static::chrome('resources.detach_title', ['label' => static::getRecordLabel()]))
            ->modalSubmitActionLabel(static::chrome('resources.detach'));
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function detachBulkAction(string $resource, Model $parent): BulkAction
    {
        static::getPivotRelationship($parent, 'detachBulkAction()');

        return BulkAction::make(static::chrome('resources.detach_selected'))
            ->action(static::getUrl($resource, 'bulkDetach', $parent))
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(static::chrome('resources.detach_selected'))
            ->modalSubmitActionLabel(static::chrome('resources.detach'));
    }

    /**
     * v5's AssociateAction (ADR-0047 D5): the foreign-key family's picker. The
     * write sets the child's own foreign key, so there is no pivot row and no
     * pivot data; the modal is the record select alone.
     *
     * @param  class-string<resource>  $resource
     */
    public static function associateAction(string $resource, Model $parent, bool $multiple = false): Action
    {
        static::getForeignKeyRelationship($parent, 'associateAction()');

        return Action::make(static::chrome('resources.associate', ['label' => static::getRecordLabel()]))
            ->action(static::getUrl($resource, 'associate', $parent))
            ->modalHeading(static::chrome('resources.associate_title', ['label' => static::getRecordLabel()]))
            ->modalSubmitActionLabel(static::chrome('resources.associate_submit'))
            ->schema([static::recordSelect($resource, $parent, $multiple)]);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function dissociateAction(string $resource, Model $parent): Action
    {
        static::getForeignKeyRelationship($parent, 'dissociateAction()');

        return Action::make(static::chrome('resources.dissociate'))
            ->action(static::getUrl($resource, 'dissociate', $parent))
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(static::chrome('resources.dissociate_title', ['label' => static::getRecordLabel()]))
            ->modalSubmitActionLabel(static::chrome('resources.dissociate'));
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function dissociateBulkAction(string $resource, Model $parent): BulkAction
    {
        static::getForeignKeyRelationship($parent, 'dissociateBulkAction()');

        return BulkAction::make(static::chrome('resources.dissociate_selected'))
            ->action(static::getUrl($resource, 'bulkDissociate', $parent))
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(static::chrome('resources.dissociate_selected'))
            ->modalSubmitActionLabel(static::chrome('resources.dissociate'));
    }

    /**
     * The attach write (ADR-0047 D1), v5's `$relationship->attach($record,
     * Arr::only($data, $relationship->getPivotColumns()))` with two holes
     * closed.
     *
     * FIRST, unknown keys are dropped rather than written. v5 resolves the
     * submitted id with `->first()` and passes the result straight to
     * `attach()`, so a fabricated id reaches Eloquent as null.
     *
     * SECOND, an already-attached key is skipped when duplicates are disallowed.
     * v5 would insert the duplicate pivot row, because its own exclusion lives
     * only in the picker QUERY and a request can be crafted past it. In Oriel
     * that row would break an invariant rather than merely look wrong: two rows
     * would share a `_key`, which is both the renderer's Vue key and its
     * selection identity, so ticking one would tick the other. The picker's
     * exclusion and the write's guard are therefore the same rule enforced
     * twice, which is the ADR-0011 D3 posture (never trust the client's set).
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
     * The detach write. Two shapes, because the keys mean two different things.
     *
     * Without duplicates the keys are related-model keys and Eloquent's own
     * `detach()` is parent-scoped and morph-aware, so it is the whole write.
     *
     * With duplicates the keys are PIVOT keys, and the rows are resolved through
     * the parent's own relation FIRST, then deleted by the pivot keys that
     * survived that resolution. That ordering is the R1 security boundary
     * applied to a pivot row: `newPivotStatement()` is not parent-scoped, so
     * deleting straight off it would let a crafted pivot key reach another
     * parent's row. v5 instead deletes through the hydrated pivot MODEL, which
     * only removes one row when the author registered a pivot class with an
     * incrementing key, and removes every duplicate when they did not.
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
     * The associate write (ADR-0047 D5). `saveMany()` rather than v5's
     * `$inverseRelationship->associate()` plus `save()`: it sets the foreign key
     * AND the morph type from the relation itself, so the MorphMany case needs
     * no branch and no inverse-relationship declaration.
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
     * The dissociate write: the foreign key back to null, over records resolved
     * THROUGH the parent's relation, so a key belonging to another parent
     * dissociates nothing. v5's singular action saves the model and its bulk
     * action runs one UPDATE; this keeps that split, because the model save is
     * what fires the events an application may be listening for.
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
     * The count is the SERVER's, resolved fresh from its own filtered query,
     * never the effective count the client showed in the confirm dialog
     * (ADR-0022 D4). The two can diverge under a concurrent writer, and the
     * server's number is the one that is true.
     */
    public static function sendBulkDeletedNotification(int $count): void
    {
        Notification::make()
            ->title(static::chrome('resources.bulk_deleted', ['count' => $count]))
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

    /** The server's own count, for the ADR-0022 D4 reason the bulk delete's is. */
    public static function sendBulkDetachedNotification(int $count): void
    {
        Notification::make()
            ->title(static::chrome('resources.bulk_detached', ['count' => $count]))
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
            ->title(static::chrome('resources.bulk_dissociated', ['count' => $count]))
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
     * Resolves the parent from the reserved {record} parameter through the
     * RESOURCE's own resolveRecord, so a parent-level scope or custom key
     * column the app already declared applies here too.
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

        return $resource::resolveRecord($key);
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
