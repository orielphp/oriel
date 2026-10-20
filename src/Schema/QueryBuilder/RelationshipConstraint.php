<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Support\OptionSearch;

/**
 * A relation rather than a column, and v5's questions about one: how many related rows there are,
 * whether there are any, and whether a particular record is among them.
 *
 * The name is the relationship path, dots included. v5 stores an `attribute` of
 * `"{$name}.{$titleAttribute}"` and strips the last segment back off, and has a defect there:
 * `IsRelatedToOperator` does not override `applyToBaseQuery()`, so a dotted attribute gets wrapped
 * in `whereHas($relationship, ...)` while the operator's `apply()` opens a second `whereHas`
 * inside it, a RelationNotFoundException in any schema that is not self-referential. Here the name
 * is the path, `attribute()` is refused, and every operator reads the same string.
 *
 * The path is authored and never rides the wire. A submitted related key does ride it, and is a
 * claim accepted only if it exists in this constraint's own scoped query
 * (SettingKind::RelatedKey), which v5 does not check at all.
 */
final class RelationshipConstraint extends Constraint
{
    /** v5's default (`IsRelatedToOperator::$optionsLimit = 50`). */
    public const int DEFAULT_OPTIONS_LIMIT = 50;

    private bool $multiple = false;

    private ?bool $emptyable = null;

    private ?string $titleAttribute = null;

    private int $optionsLimit = self::DEFAULT_OPTIONS_LIMIT;

    /** @var Closure(Builder<covariant Model>): Builder<covariant Model>|null */
    private ?Closure $modifyOptionsQueryUsing = null;

    /** @var Relation<covariant Model, covariant Model, mixed>|null */
    private ?Relation $relation = null;

    /** @var array<array-key, mixed> */
    private array $options = [];

    private bool $searchable = false;

    private bool $preload = false;

    private ?string $optionsUrl = null;

    /**
     * The labels of the keys the boundary resolved this request, so a picked record past the
     * preloaded page (or any record under a lazy picker) still reads by its title.
     *
     * @var array<array-key, mixed>
     */
    private array $resolvedLabels = [];

    protected function namesAPath(): bool
    {
        return true;
    }

    /**
     * A relationship constraint filters on a relation, so there is no column to name. Refused by
     * name, because v5's shape invites the call and produces a double-wrapped query there (see the
     * class docblock).
     */
    public function attribute(string $column): static
    {
        throw new InvalidArgumentException(sprintf('The relationship constraint "%s" was given the attribute "%s", but a relationship constraint filters on a relation rather than a column. Name the relation in make(), using dots to nest.', $this->name(), $column));
    }

    /**
     * A to-many relation, v5's `multiple()`. It makes the count operators meaningful, so v5 gates
     * all three on it, and a to-one relation offers only "is empty" and the record picker.
     */
    public function multiple(bool $condition = true): static
    {
        $this->multiple = $condition;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    /**
     * Offers "is empty" and "is not empty", v5's `emptyable()`. Its default is v5's:
     * `evaluate($canBeEmpty) ?? $this->isMultiple()`, so a to-many relation is emptyable unless
     * the author says otherwise.
     */
    public function emptyable(bool $condition = true): static
    {
        $this->emptyable = $condition;

        return $this;
    }

    public function isEmptyable(): bool
    {
        return $this->emptyable ?? $this->multiple;
    }

    /**
     * Offers the record picker, v5's `selectable()`, naming the column its options read labels
     * from. v5 takes an operator instance here
     * (`selectable(IsRelatedToOperator::make()->titleAttribute('title'))`); Oriel's operators have
     * no author-facing class, so one call adds the operator and tells it what to read.
     */
    public function selectable(string $titleAttribute): static
    {
        if ($titleAttribute === '') {
            throw new InvalidArgumentException(sprintf('The relationship constraint "%s" was made selectable with an empty title attribute. Name the column its picker reads labels from.', $this->name()));
        }

        $this->titleAttribute = $titleAttribute;

        return $this;
    }

    public function isSelectable(): bool
    {
        return $this->titleAttribute !== null;
    }

    /**
     * How many records the picker offers, v5's `optionsLimit()` (default 50). A display bound, not
     * the boundary's: a key past it that is genuinely in scope is still accepted, since otherwise
     * what a request may name would depend on how many rows serialized. That is why the key check
     * is a query rather than a membership test against these options.
     */
    public function optionsLimit(int $limit): static
    {
        if ($limit < 1) {
            throw new InvalidArgumentException(sprintf('optionsLimit(%d) on the relationship constraint "%s" offers no records at all. Pass at least 1, or drop the call for the default of %d.', $limit, $this->name(), self::DEFAULT_OPTIONS_LIMIT));
        }

        $this->optionsLimit = $limit;

        return $this;
    }

    /**
     * The picker fetches as the reader types, v5's `IsRelatedToOperator::searchable()`, so records
     * past optionsLimit() are reachable. Searched through the shared OptionSearch compiler on the
     * title attribute, inside modifyOptionsQueryUsing(). Without preload() nothing is listed until
     * the reader types, as in v5.
     */
    public function searchable(bool $condition = true): static
    {
        $this->searchable = $condition;

        return $this;
    }

    /** Embeds the first optionsLimit() records in a searchable picker, v5's `preload()`. */
    public function preload(bool $condition = true): static
    {
        $this->preload = $condition;

        return $this;
    }

    /** Whether the picker is served by the options route; the table injects its url. */
    public function hasAsyncSearch(): bool
    {
        return $this->searchable && $this->isSelectable();
    }

    public function injectOptionsUrl(string $url): void
    {
        $this->optionsUrl ??= $url;
    }

    /**
     * The options route's answer: the scoped related query narrowed by the term on the title
     * attribute, ordered by it and capped at optionsLimit(), in the pairs encoding.
     *
     * @return list<array{value: string, label: mixed}>
     */
    public function searchResults(Model $model, string $search): array
    {
        $this->bindRelation($model);

        $title = $this->titleAttribute;
        assert(is_string($title));

        $query = OptionSearch::apply(
            $this->scopedRelatedQuery(),
            [$title],
            $search,
            sprintf('title attribute of the relationship constraint "%s"', $this->name()),
        );

        $pairs = [];

        foreach ($query->orderBy($title)->limit($this->optionsLimit)->get() as $record) {
            $key = $record->getKey();
            $pairs[] = ['value' => is_scalar($key) ? (string) $key : '', 'label' => $record->getAttribute($title)];
        }

        return $pairs;
    }

    /**
     * Narrows the records the picker offers and the set a submitted key may name, v5's
     * `modifyRelationshipQueryUsing`. One closure for both: a scope that shaped only the options
     * would be a suggestion the boundary ignored.
     *
     * @param  Closure(Builder<covariant Model>): Builder<covariant Model>  $callback
     */
    public function modifyOptionsQueryUsing(Closure $callback): static
    {
        $this->modifyOptionsQueryUsing = $callback;

        return $this;
    }

    public function needsModel(): bool
    {
        return true;
    }

    /**
     * Walks the authored path one segment at a time and refuses the first that is not a relation,
     * naming what it got and on which model. v5 walks the same path but swallows a bad segment,
     * returning null and failing later as a null dereference or an empty picker.
     */
    public function bindModel(Model $model): void
    {
        $this->bindRelation($model);
        $this->options = $this->isSelectable() && (! $this->searchable || $this->preload) ? $this->resolveOptions() : [];
    }

    private function bindRelation(Model $model): void
    {
        $record = $model;
        $relation = null;

        foreach (explode('.', $this->name()) as $segment) {
            if (! $record->isRelation($segment)) {
                throw new InvalidArgumentException(sprintf('The relationship constraint "%s" names "%s" on %s, which is not a relationship there.', $this->name(), $segment, $record::class));
            }

            /** @var Relation<covariant Model, covariant Model, mixed> $relation */
            $relation = $record->{$segment}();
            $record = $relation->getRelated();
        }

        $this->relation = $relation;
    }

    /**
     * The picker's options, read from the related model through the author's scope and ordered by
     * the title column, so a bounded list is at least predictable.
     *
     * @return array<array-key, mixed>
     */
    private function resolveOptions(): array
    {
        $title = $this->titleAttribute;
        assert(is_string($title));

        $query = $this->scopedRelatedQuery();

        return $query
            ->orderBy($title)
            ->limit($this->optionsLimit)
            ->pluck($title, $query->getModel()->getKeyName())
            ->all();
    }

    /**
     * The related model's own query with the author's scope applied: the set
     * the picker draws from and the set a submitted key must belong to.
     *
     * @return Builder<covariant Model>
     */
    private function scopedRelatedQuery(): Builder
    {
        if (! $this->relation instanceof Relation) {
            throw new LogicException(sprintf('The relationship constraint "%s" was used before it was bound to a model.', $this->name()));
        }

        $query = $this->relation->getRelated()->newQuery();

        if ($this->modifyOptionsQueryUsing !== null) {
            $query = ($this->modifyOptionsQueryUsing)($query);
        }

        return $query;
    }

    /**
     * Every submitted key is resolved in one round trip against the scoped query, and the whole
     * list refused if any is unknown, all-or-nothing as the tree is: dropping one member of a
     * `whereIn` widens what it matches. Keys come back as the declared values, so the query binds
     * the model's own key type, as the Option kind does for a select.
     *
     * @param  list<mixed>  $keys
     * @return list<mixed>|null
     */
    public function resolveRelatedKeys(array $keys): ?array
    {
        if ($keys === []) {
            return null;
        }

        $query = $this->scopedRelatedQuery();

        // Compared as strings, since a query string carries every key as one, then answered with
        // the declared value so the query binds the model's key type. A selectable picker keeps
        // each title, so the node can label what was picked.
        $found = [];

        foreach ($query->whereKey($keys)->get() as $record) {
            $candidate = $record->getKey();

            if (! is_string($candidate) && ! is_int($candidate) && ! is_float($candidate)) {
                continue;
            }

            $found[(string) $candidate] = $candidate;

            if ($this->titleAttribute !== null && ! is_float($candidate)) {
                $this->resolvedLabels[$candidate] = $record->getAttribute($this->titleAttribute);
            }
        }

        $resolved = [];

        foreach ($keys as $key) {
            if (! is_string($key) && ! is_int($key) && ! is_float($key)) {
                return null;
            }

            if (! array_key_exists((string) $key, $found)) {
                return null;
            }

            $resolved[] = $found[(string) $key];
        }

        return $resolved;
    }

    /**
     * The relationship path, not a qualified column: `Relation::has()` and `whereHas()` walk a
     * dotted path themselves, and qualifying it would turn a relation name into a column name that
     * resolves to nothing.
     */
    public function applyOperator(Builder $query, Operator $operator, array $settings, bool $inverse): Builder
    {
        return $operator->apply($query, $this->name(), $settings, $inverse);
    }

    /**
     * v5's four, plus the opt-in picker, each behind v5's gate. `isFilled` cannot be among them: a
     * relation is empty, not null, which is what `isEmpty` is for.
     */
    protected function defaultOperators(): array
    {
        $operators = [];

        if ($this->multiple) {
            $operators[] = $this->count('hasMin', 'relationship.has_min', '>=', '<');
            $operators[] = $this->count('hasMax', 'relationship.has_max', '<=', '>');
            $operators[] = $this->count('equals', 'relationship.equals', '=', '!=');
        }

        if ($this->isEmptyable()) {
            $operators[] = $this->isEmptyOperator();
        }

        if ($this->isSelectable()) {
            $operators[] = $this->isRelatedTo();
        }

        if ($operators === []) {
            throw new InvalidArgumentException(sprintf('The relationship constraint "%s" offers no operators. A to-one relation needs selectable() or emptyable(); call multiple() for a to-many.', $this->name()));
        }

        return $operators;
    }

    /**
     * A relation is empty rather than null, so the shared `isFilled` never belongs here, and
     * nullable() is refused outright.
     */
    public function nullable(bool $condition = true): static
    {
        throw new InvalidArgumentException(sprintf('The relationship constraint "%s" cannot be nullable: a relation is empty rather than null, which is what emptyable() offers.', $this->name()));
    }

    /**
     * `has($path, <comparison>, $count)`, v5's shape for all three count operators, compiling to a
     * correlated `exists` subquery with its own count predicate.
     */
    private function count(string $name, string $labelKey, string $direct, string $inverted): Operator
    {
        return Operator::make(
            $name,
            "{$labelKey}.label",
            "{$labelKey}.inverse_label",
            [Setting::make(
                'count',
                SettingKind::Count,
                static fn (Constraint $constraint): TextInput => TextInput::make('count')->placeholder('1')->required(),
            )],
            static function (Builder $query, string $path, array $settings, bool $inverse) use ($direct, $inverted): Builder {
                $count = $settings['count'];
                assert(is_int($count));

                return $query->has($path, $inverse ? $inverted : $direct, $count);
            },
        );
    }

    private function isEmptyOperator(): Operator
    {
        return Operator::make(
            'isEmpty',
            'relationship.is_empty.label',
            'relationship.is_empty.inverse_label',
            [],
            static fn (Builder $query, string $path, array $settings, bool $inverse): Builder => $inverse
                ? $query->has($path)
                : $query->doesntHave($path),
        );
    }

    /**
     * `whereHas($path, fn ($related) => $related->whereKey($value))`, v5's compilation, the
     * inverse being `whereDoesntHave`, which reads "is not related to" rather than "is related to
     * something else". The keys reaching `whereKey()` were resolved against the scoped query by
     * the boundary, so this is the one operator whose settings a database round trip validated.
     */
    private function isRelatedTo(): Operator
    {
        $multiple = $this->multiple;
        $name = $multiple ? 'values' : 'value';
        $labelKey = $multiple ? 'relationship.contains' : 'relationship.is_related_to';

        return Operator::make(
            'isRelatedTo',
            "{$labelKey}.label",
            "{$labelKey}.inverse_label",
            [Setting::make(
                $name,
                $multiple ? SettingKind::RelatedKeyList : SettingKind::RelatedKey,
                static function (Constraint $constraint) use ($multiple, $name): Select {
                    assert($constraint instanceof self);

                    $select = Select::make($name)->required();

                    // String values, as the client's rule draft holds every setting as a string, so
                    // an integer key would never match its own option and read as the bare key.
                    $options = [];

                    foreach ($constraint->pickerOptions() as $key => $label) {
                        $options[] = ['value' => (string) $key, 'label' => $label];
                    }

                    // A lazy picker lists nothing until the reader types, so an empty page is not
                    // drawn as "no records".
                    if ($constraint->hasAsyncSearch()) {
                        $select = $select->searchable()->optionsUrl($constraint->searchUrl());
                    }

                    if ($options !== [] || ! $constraint->hasAsyncSearch()) {
                        $select = $select->options($options);
                    }

                    return $multiple ? $select->multiple() : $select;
                },
            )],
            static function (Builder $query, string $path, array $settings, bool $inverse) use ($name): Builder {
                $value = $settings[$name];

                return $query->{$inverse ? 'whereDoesntHave' : 'whereHas'}(
                    $path,
                    static function (Builder $related) use ($value): void {
                        $related->whereKey($value);
                    },
                );
            },
        );
    }

    /**
     * The preloaded page plus the labels of the keys this request resolved, so a picked record the
     * page does not hold still reads by its title.
     *
     * @return array<array-key, mixed>
     */
    public function pickerOptions(): array
    {
        return $this->options + $this->resolvedLabels;
    }

    public function searchUrl(): string
    {
        if ($this->optionsUrl === null) {
            throw new InvalidArgumentException(sprintf('The relationship constraint "%s" has a searchable() picker, which fetches its records from the options route, and none was injected. Put the table on a resource or a page registered through Page::route(), whose options route serves the search, or drop searchable().', $this->name()));
        }

        return $this->optionsUrl;
    }

    /**
     * The label comes from the last path segment, the relation the reader is asking about; v5's
     * derivation from the whole name would read "Owner.team".
     */
    public function resolvedLabel(): string
    {
        if ($this->label !== null) {
            return $this->label;
        }

        return Str::of(Str::afterLast($this->name(), '.'))->kebab()->replace(['-', '_'], ' ')->ucfirst()->value();
    }

    /**
     * A selectable constraint whose model has no records still serializes: an empty picker is true
     * about the data, and refusing would fail a page whose table happens to be empty. The client
     * tells the reader there is nothing to pick.
     */
    public function toArray(): array
    {
        if ($this->relation === null) {
            throw new LogicException(sprintf('The relationship constraint "%s" serialized before it was bound to a model.', $this->name()));
        }

        if ($this->searchable && ! $this->isSelectable()) {
            throw new InvalidArgumentException(sprintf('The relationship constraint "%s" declares searchable() without selectable(), so there is no picker to search. Call selectable() with the title attribute, or drop searchable().', $this->name()));
        }

        if ($this->preload && ! $this->searchable) {
            throw new InvalidArgumentException(sprintf('The relationship constraint "%s" declares preload() without searchable(): a picker that cannot search already lists its records. Add searchable(), or drop preload().', $this->name()));
        }

        return parent::toArray();
    }
}
