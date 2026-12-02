<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\GroupedScope;
use Oriel\Oriel\Schema\Support\LikeTerm;
use Oriel\Oriel\Schema\Support\OptionSearch;

/**
 * The relationship option source: options are the records of a BelongsTo on the table's model,
 * keyed by the owner key, so the value the cell writes is the row's own foreign key.
 *
 * It reuses the form Select's query pieces rather than its lifecycle: the related query read
 * without the parent's constraint, modifyQueryUsing applied as a grouped global scope (so an
 * orWhere in it cannot widen the set), the shared OptionSearch for the term. The field's fill and
 * save machinery stays the field's, because a column neither fills nor saves; the application's
 * edit handler writes the key.
 *
 * One query bounds everything: what is offered, what is searched, what a held value is labelled
 * from, and what a write may choose, which is a lookup by key in that same scoped query rather
 * than membership in the (capped) list the reader was shown.
 */
trait HasOptionsRelationship
{
    private string|Closure|null $optionsRelationship = null;

    private string|Closure|null $optionsRelationshipTitleAttribute = null;

    private ?Closure $modifyOptionsRelationshipQueryUsing = null;

    private ?Closure $getOptionLabelFromRecordUsing = null;

    private bool|Closure|null $preloadOptions = null;

    private bool|Closure|null $optionsSearchForcedCaseInsensitive = null;

    /** @var class-string<Model>|null */
    private ?string $optionsModelClass = null;

    /**
     * The relation must be a BelongsTo whose foreign key is this column, since that key is the
     * value a cell holds and writes. modifyQueryUsing receives `query` and `search` (null outside a
     * search), never the row: the related set is table-wide. It turns rememberOptions() on, as v5
     * does, so the related query runs once per request.
     */
    public function optionsRelationship(string|Closure $name, string|Closure|null $titleAttribute = null, ?Closure $modifyQueryUsing = null): static
    {
        $this->optionsRelationship = $name;
        $this->optionsRelationshipTitleAttribute = $titleAttribute;
        $this->modifyOptionsRelationshipQueryUsing = $modifyQueryUsing;

        return $this->rememberOptions();
    }

    /** Labels a related record where a title attribute cannot; `record` is the RELATED record. */
    public function getOptionLabelFromRecordUsing(?Closure $callback): static
    {
        $this->getOptionLabelFromRecordUsing = $callback;

        return $this;
    }

    /**
     * Embeds a searchable relationship's options (v5's default is false). A searchable relationship
     * column that does not preload is served by its optionsUrl() route.
     */
    public function preloadOptions(bool|Closure $condition = true): static
    {
        $this->preloadOptions = $condition;

        return $this;
    }

    /**
     * Compares `lower(column)` with the lowered term in the relationship search. Unset, it follows
     * v5's default, forced on PostgreSQL, whose LIKE is case sensitive, and off elsewhere.
     */
    public function forceOptionsSearchCaseInsensitive(bool|Closure|null $condition = true): static
    {
        $this->optionsSearchForcedCaseInsensitive = $condition;

        return $this;
    }

    public function hasOptionsRelationship(): bool
    {
        return $this->optionsRelationship !== null;
    }

    /**
     * The owning table's model, called by the table before it serializes or answers an edit; the
     * first context wins, as on the form field.
     *
     * @param  class-string<Model>  $model
     */
    public function resolveUsingModel(string $model): void
    {
        $this->optionsModelClass ??= $model;
    }

    /**
     * As v5's applyEagerLoading(): the options relationship loads with the rows, scoped as the
     * options are, so each cell's held label is read from the row and not from a query of its own.
     * A load the query already declares is kept.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function eagerLoadOptionsRelationship(Builder $query): Builder
    {
        $this->resolveUsingModel($query->getModel()::class);
        // The relation is validated first, so a wrong name fails as it does at serialization, not as a load.
        $this->optionsRelation();
        $name = $this->optionsRelationshipName();
        $modify = $this->modifyOptionsRelationshipQueryUsing;

        if (array_key_exists($name, $query->getEagerLoads())) {
            return $query;
        }

        return $query->with($modify === null ? [$name] : [$name => fn (Relation $relation) => GroupedScope::run(
            $relation->getQuery(),
            fn (Builder $inner) => $this->evaluateBuilder($modify, ['query' => $inner, 'search' => null], $inner, sprintf('modifyQueryUsing() on the select column "%s"', $this->key)),
        )]);
    }

    private function preloadsRelationshipOptions(): bool
    {
        return $this->preloadOptions !== null && (bool) $this->evaluate($this->preloadOptions);
    }

    /**
     * @return BelongsTo<Model, Model>
     */
    private function optionsRelation(): BelongsTo
    {
        $name = $this->optionsRelationshipName();

        if ($this->optionsModelClass === null) {
            throw new InvalidArgumentException(sprintf('The select column "%s" needs model context for relationship("%s"): declare it on a table fed by query(), whose model the relation is read on, not records().', $this->key, $name));
        }

        $model = new $this->optionsModelClass;

        if (! method_exists($model, $name)) {
            throw new InvalidArgumentException(sprintf('The select column "%s" names the relationship "%s", which %s does not declare.', $this->key, $name, $model::class));
        }

        $relation = Relation::noConstraints(static fn (): mixed => $model->{$name}());

        if (! $relation instanceof BelongsTo || $relation->getForeignKeyName() !== $this->key) {
            throw new InvalidArgumentException(sprintf(
                'The select column "%s" names "%s", which is %s, not a BelongsTo on "%s". A cell holds and writes the row\'s own foreign key, so only that relation can source its options.',
                $this->key,
                $name,
                $relation instanceof BelongsTo ? sprintf('a BelongsTo on "%s"', $relation->getForeignKeyName()) : sprintf('a %s', is_object($relation) ? class_basename($relation) : get_debug_type($relation)),
                $this->key,
            ));
        }

        /** @var BelongsTo<Model, Model> $relation */
        return $relation;
    }

    private function optionsRelationshipName(): string
    {
        $name = $this->evaluate($this->optionsRelationship);

        if (! is_string($name) || $name === '') {
            throw new InvalidArgumentException(sprintf('The select column "%s" resolved optionsRelationship() to %s rather than a relationship name.', $this->key, get_debug_type($name)));
        }

        return $name;
    }

    private function relationshipTitleAttribute(): ?string
    {
        $title = $this->evaluate($this->optionsRelationshipTitleAttribute);

        if ($title === null && $this->getOptionLabelFromRecordUsing === null) {
            throw new InvalidArgumentException(sprintf('The select column "%s" declares optionsRelationship() with no title attribute, so its options have no label. Pass one, or label the records with getOptionLabelFromRecordUsing().', $this->key));
        }

        return is_string($title) && $title !== '' ? $title : null;
    }

    /**
     * The related query as scoped, ordered by the title attribute when the scope set no order.
     *
     * @return Builder<Model>
     */
    private function relatedOptionsQuery(?string $search = null): Builder
    {
        $query = $this->optionsRelation()->getQuery();
        $modify = $this->modifyOptionsRelationshipQueryUsing;

        // An orWhere in the relation's own definition would otherwise OR past every constraint
        // added after it, the key lookup included.
        GroupedScope::groupExisting($query);

        if ($modify !== null) {
            $query->withGlobalScope(self::class, function (Builder $scoped) use ($modify, $search): void {
                GroupedScope::run($scoped, fn (Builder $inner) => $this->evaluateBuilder($modify, ['query' => $inner, 'search' => $search], $inner, sprintf('modifyQueryUsing() on the select column "%s"', $this->key)));
            });
        }

        return $query;
    }

    /**
     * The pairs a related query yields: searched and capped when asked.
     *
     * @return list<array{value: mixed, label: mixed}>
     */
    private function relationshipPairs(?string $search, ?int $limit): array
    {
        $title = $this->relationshipTitleAttribute();
        $query = $this->relatedOptionsQuery($search);

        if ($search !== null && $search !== '') {
            $query = OptionSearch::apply(
                $query,
                $this->optionsSearchColumns ?? [$title ?? throw new InvalidArgumentException(sprintf('The select column "%s" searches a relationship it labels through getOptionLabelFromRecordUsing() with no title attribute, so the search has no column to match. Pass the title attribute, or name the columns with searchableOptions([...]).', $this->key))],
                $search,
                sprintf('search column of the select column "%s"', $this->key),
                $this->searchesRelationshipCaseInsensitively($query),
            );
        }

        if ($title !== null && ! str_contains($title, '->') && ! str_contains($title, '.') && ($query->getQuery()->orders ?? []) === []) {
            $query->orderBy($query->qualifyColumn($title));
        }

        if ($limit !== null) {
            $query->limit($limit);
        }

        $key = $this->optionsRelation()->getOwnerKeyName();
        $pairs = [];

        foreach ($query->get() as $related) {
            $pairs[] = ['value' => $related->getAttribute($key), 'label' => $this->relatedOptionLabel($related)];
        }

        return $pairs;
    }

    /**
     * The related record a key names, inside the scope, or null: the whitelist's lookup.
     */
    private function scopedRelatedRecord(mixed $value): ?Model
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $ownerKey = $this->optionsRelation()->getOwnerKeyName();
        $related = $this->relatedOptionsQuery()->where($this->optionsRelation()->getQualifiedOwnerKeyName(), $value)->first();
        $key = $related?->getAttribute($ownerKey);

        // A backstop past the query: the record found must BE the key asked for, so neither a
        // driver's loose comparison ("02" for 2) nor a where the grouping missed admits another.
        return is_scalar($key) && (string) $key === (string) $value ? $related : null;
    }

    /**
     * The held value's label: the row's loaded relation when it names that key, else the scoped
     * query, as in v5.
     */
    private function heldRelatedLabel(mixed $value, mixed $record): ?string
    {
        $name = $this->optionsRelationshipName();
        $ownerKey = $this->optionsRelation()->getOwnerKeyName();
        $loaded = $record instanceof Model && $record->relationLoaded($name) ? $record->getRelation($name) : null;
        $loadedKey = $loaded instanceof Model ? $loaded->getAttribute($ownerKey) : null;

        $related = $loaded instanceof Model && is_scalar($loadedKey) && is_scalar($value) && (string) $loadedKey === (string) $value
            ? $loaded
            : $this->scopedRelatedRecord($value);

        if ($related === null) {
            return null;
        }

        $label = $this->relatedOptionLabel($related);

        return $label === '' ? null : $label;
    }

    private function relatedOptionLabel(Model $related): string
    {
        $label = $this->getOptionLabelFromRecordUsing !== null
            ? $this->evaluate($this->getOptionLabelFromRecordUsing, ['record' => $related])
            : data_get($related, str_replace('->', '.', (string) $this->relationshipTitleAttribute()));

        return is_scalar($label) ? (string) $label : '';
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function searchesRelationshipCaseInsensitively(Builder $query): bool
    {
        $forced = $this->evaluate($this->optionsSearchForcedCaseInsensitive);

        return LikeTerm::foldsCaseInsensitively($forced === null ? null : (bool) $forced, $query->getModel()->getConnection()->getDriverName());
    }
}
