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

/**
 * A RELATION rather than a column, and the questions v5 lets a reader ask about
 * one: how many related rows there are, whether there are any at all, and
 * whether a particular record is among them
 * (`Constraints/RelationshipConstraint.php:18-67`, v5.7.6). ADR-0054's slice 2,
 * and the row's single stated gate.
 *
 * THE NAME IS THE RELATIONSHIP PATH, dots included. v5 reaches the same place
 * by a longer road and falls into a hole doing it: its constraint stores an
 * `attribute`, `relationship($name, $titleAttribute)` sets that attribute to
 * `"{$name}.{$titleAttribute}"`, and `getRelationshipName()` takes everything
 * before the last dot back off again. That road has a defect at v5.7.6 which
 * this shape avoids by construction. Its four count operators override
 * `applyToBaseQuery()` and so never consult the attribute, but
 * `IsRelatedToOperator` does NOT override it, so the moment the attribute is
 * dotted the base class wraps the rule in `whereHas($relationship, …)` and the
 * operator's own `apply()` opens a SECOND `whereHas($relationship, …)` inside
 * it — a one-hop `author` relation looked for on the `Author` model, which is a
 * RelationNotFoundException in every schema that does not happen to be
 * self-referential. Here there is no column half to be confused for one: the
 * name is the path, `attribute()` is refused by name, and every operator reads
 * the same string.
 *
 * WHAT THE TREE MAY SAY AND WHAT IT MAY NOT. The path is authored and never
 * rides the wire, exactly as a scalar constraint's column does not. A submitted
 * related KEY does ride the wire, and it is a claim: it is accepted only if it
 * exists in this constraint's own scoped query (SettingKind::RelatedKey), which
 * v5 checks not at all.
 */
final class RelationshipConstraint extends Constraint
{
    /**
     * v5's own default (`IsRelatedToOperator::$optionsLimit = 50`, v5.7.6).
     */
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

    protected function namesAPath(): bool
    {
        return true;
    }

    /**
     * A relationship constraint filters on a RELATION, so there is no column
     * for this to name. Refused by name rather than ignored, because v5's own
     * shape invites the call and the result there is a double-wrapped query
     * rather than an error (see the class note).
     */
    public function attribute(string $column): static
    {
        throw new InvalidArgumentException(sprintf('The relationship constraint "%s" was given the attribute "%s", but a relationship constraint filters on a relation rather than a column. Name the relation in make(), using dots to nest.', $this->name(), $column));
    }

    /**
     * A to-many relation, Filament v5's `multiple()`. It is what makes the
     * COUNT operators meaningful, which is why v5 gates all three on it
     * (`RelationshipConstraint::setUp()`, each `->visible(fn () =>
     * $this->isMultiple())`, v5.7.6), and why a to-one relation offers only
     * "is empty" and the record picker.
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
     * Offers "is empty" / "is not empty", v5's `emptyable()`. Its default is
     * v5's too and is not simply false: `canBeEmpty()` reads
     * `evaluate($canBeEmpty) ?? $this->isMultiple()`, so a to-many relation is
     * emptyable unless the author says otherwise.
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
     * Offers the record picker, v5's `selectable()`, and names the column its
     * options read their labels from.
     *
     * RE-SHAPED, and this is the rule-10 line the slice turns on. v5 takes an
     * OPERATOR INSTANCE here — `selectable(IsRelatedToOperator::make()
     * ->titleAttribute('title'))` — because a v5 author names operator classes
     * routinely, `HasOperators::operators()` accepting instances and
     * class-strings. No Oriel operator has an author-facing class name at all
     * (ADR-0054 D3: restriction is by NAME, so one vocabulary reads the same in
     * PHP, on the wire and in the URL), which leaves nothing for a title
     * attribute to hang off. So the opt-in carries its own configuration: one
     * call both adds the operator and tells it what to read.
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
     * How many records the picker offers, v5's `optionsLimit()` (default 50
     * there and here).
     *
     * The cap is a DISPLAY bound and not the boundary's. A key past it that is
     * genuinely in scope is still accepted, because refusing one would mean the
     * set a request may name depends on how many rows happened to serialize —
     * a rule that changes as the related table grows. The seam is deliberate
     * (ADR-0054 slice 2, D4) and it is the reason the key check is a query
     * rather than a membership test against these options.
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
     * Narrows the set of records the picker offers AND the set a submitted key
     * may name, v5's `modifyRelationshipQueryUsing`. One closure for both on
     * purpose: a scope that shaped only the options would be a suggestion, and
     * the boundary would still accept anything outside it.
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
     * Walks the authored path one segment at a time and refuses the first
     * segment that is not a relation, naming what it got and on which model
     * (the ADR-0037 refusal style). v5 walks the same path but SWALLOWS a bad
     * segment — `getRelationship()` breaks out of its loop and returns null
     * (`IsRelatedToOperator.php:255-281`, v5.7.6) — leaving the failure to
     * surface later as a null dereference or an empty picker.
     */
    public function bindModel(Model $model): void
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
        $this->options = $this->isSelectable() ? $this->resolveOptions() : [];
    }

    /**
     * The picker's options, read from the related model through the author's
     * own scope, ordered by the title column so a bounded list is at least a
     * predictable one.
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
     * THE TRUST EXTENSION (ADR-0054 D2, slice 2). Every submitted key resolved
     * in ONE round trip against the scoped query, and the whole list refused if
     * any member is unknown — the same all-or-nothing the tree itself gets,
     * for the same reason: dropping one member of a `whereIn` widens the set it
     * matches.
     *
     * Keys come back as the DECLARED values rather than the submitted strings,
     * so the query binds the model's own key type (an int stays an int) exactly
     * as the Option kind already does for a select.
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

        // Compared as strings because a query string carries every key as one,
        // then answered with the DECLARED value, so the query binds the model's
        // own key type rather than the client's stringification.
        $found = [];

        foreach ($query->whereKey($keys)->pluck($query->getModel()->getKeyName())->all() as $candidate) {
            if (! is_string($candidate) && ! is_int($candidate) && ! is_float($candidate)) {
                continue;
            }

            $found[(string) $candidate] = $candidate;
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
     * The RELATIONSHIP PATH, not a qualified column. `Relation::has()` and
     * `whereHas()` take a dotted path and walk it themselves, and qualifying it
     * would turn a relation name into a table-prefixed column name that
     * resolves to nothing.
     */
    public function applyOperator(Builder $query, Operator $operator, array $settings, bool $inverse): Builder
    {
        return $operator->apply($query, $this->name(), $settings, $inverse);
    }

    /**
     * v5's four, plus the opt-in picker, each behind the gate v5 puts it behind.
     * `isFilled` is not among them and cannot be: a relation is not null, it is
     * empty, which is what `isEmpty` is for — so `nullable()` on this family
     * offers an operator that would compile a NULL test against a relation
     * name. Refused at construction rather than left to fail in SQL.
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
     * A relation is empty rather than null, so the shared `isFilled` never
     * belongs here. It stays out by the base class's own rule — the operator
     * rides a nullable constraint only — and nullable() is refused outright so
     * an author cannot let it in.
     */
    public function nullable(bool $condition = true): static
    {
        throw new InvalidArgumentException(sprintf('The relationship constraint "%s" cannot be nullable: a relation is empty rather than null, which is what emptyable() offers.', $this->name()));
    }

    /**
     * `has($path, <comparison>, $count)`, which is v5's shape for all three
     * count operators (each `applyToBaseQuery()`, v5.7.6) and compiles to a
     * correlated `exists` subquery carrying its own count predicate.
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
     * `whereHas($path, fn ($related) => $related->whereKey($value))`, v5's own
     * compilation (`IsRelatedToOperator::apply()`, v5.7.6) — the inverse being
     * `whereDoesntHave`, which reads "is not related to" rather than "is
     * related to something else".
     *
     * The keys reaching `whereKey()` here have already been resolved against
     * the scoped query by the boundary, so this is the only operator in the
     * package whose settings were validated by a database round trip.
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

                    $select = Select::make($name)->options($constraint->pickerOptions())->required();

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
     * @return array<array-key, mixed>
     */
    public function pickerOptions(): array
    {
        return $this->options;
    }

    /**
     * v5 derives a relationship constraint's label the same way it derives
     * every other one's, from the NAME — which here is a path, so a nested one
     * would read "Owner.team". The last segment is the relation the reader is
     * actually asking about, so that is what is labelled.
     */
    public function resolvedLabel(): string
    {
        if ($this->label !== null) {
            return $this->label;
        }

        return Str::of(Str::afterLast($this->name(), '.'))->kebab()->replace(['-', '_'], ' ')->ucfirst()->value();
    }

    /**
     * A selectable constraint that bound to a model and found no records still
     * serializes: an empty picker is a true statement about the data, where
     * refusing would make an author's page fail on a table that happens to be
     * empty. The rule simply cannot be completed until there is something to
     * pick, which the client already tells the reader (ADR-0054 D2, 2026-08-08).
     */
    public function toArray(): array
    {
        if ($this->relation === null) {
            throw new LogicException(sprintf('The relationship constraint "%s" serialized before it was bound to a model.', $this->name()));
        }

        return parent::toArray();
    }
}
