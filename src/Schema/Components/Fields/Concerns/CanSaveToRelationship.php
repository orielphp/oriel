<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * A Repeater whose items ARE rows of a relation (ADR-0067).
 *
 * v5 does this work inside its component lifecycle: `relationship()` registers
 * five things on the component (`Repeater.php:962-991`, v5.7.6), and
 * `saveToRelationship()` runs after a Livewire form saves, on a live component
 * that still holds the state. Oriel owns no submit at all, so the capability is
 * RE-SHAPED rather than ported: the wire carries item identity, this trait owns
 * the validation and the diff, and the APPLICATION'S CONTROLLER calls it. That
 * is the ADR-0055 `validateReorder()` / `applyReorder()` shape, for the same
 * reason — a core-owned boundary the app invokes around its own write.
 *
 * `dehydrated(false)` is deliberately NOT reproduced. Oriel's wire is stateless,
 * so the rows must submit; what is new is the step that consumes them.
 *
 * THE TRUST POSTURE. v5 trusts the relationship query and nothing else: a
 * submitted key that is not in the parent's scoped query falls through to the
 * CREATE branch (`Repeater.php:1040`, then `:1056-1074`), so a forged key is an
 * inert extra insert rather than a cross-parent write — but it is also never
 * refused, and the reader is told nothing. Oriel refuses instead, whole and at
 * the boundary, which is ADR-0054's posture applied to items.
 */
trait CanSaveToRelationship
{
    /**
     * The reserved name a submitted row carries its record key under (D1).
     *
     * It rides INSIDE the row rather than as a parallel index-aligned array,
     * because the create marker is ABSENCE and a parallel array cannot tell
     * "no key" from "key not sent" without inventing a second sentinel. It is
     * a fixed reserved name rather than the relation's own key name so that an
     * author's field called `id` can never be mistaken for the identity, and so
     * that stripping it before the write is one unconditional unset.
     *
     * ADR-0043 N2 refused a map KEYED by identity as the submitted shape, and
     * that refusal stands: order is semantic in a repeater and JSON object key
     * order is not guaranteed. The list stays a list; identity rides beside the
     * index, never replacing it, and the index remains the error-routing key.
     */
    public const string RECORD_KEY = '__key';

    private string|Closure|null $relationshipName = null;

    private string|Closure|null $orderColumn = null;

    /**
     * Binds the items to a relation of the record the form was filled from
     * (Filament's name).
     *
     * The name is validated as a plain identifier here; that the relation
     * EXISTS, and that it is a HasOneOrMany, cannot be known until a parent
     * arrives, so those two guards fire at the first call that has one. v5 can
     * check at `getRelationship()` because its component owns a record; Oriel's
     * builder never does, and pretending otherwise would mean asking the author
     * for a model class the schema has no other use for.
     */
    public function relationship(string|Closure $name): static
    {
        if (is_string($name) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Repeater::relationship('{$name}') needs a plain relation method name.");
        }

        $this->relationshipName = $name;

        return $this;
    }

    /**
     * The column each item's POSITION is written to (Filament's name and its
     * default).
     *
     * v5's `orderColumn()` also calls `reorderable($column)`, passing a string
     * into a parameter typed `bool|Closure`, which only resolves because
     * Filament declares no strict types; `relationship()` calls
     * `reorderable(false)`. Both overwrite one property, so v5's reorder
     * affordance depends on which the author called LAST. Oriel does not
     * reproduce that: reordering stays the author's own explicit call, and a
     * relationship-backed `reorderable()` without an order column is refused at
     * construction rather than silently failing to persist.
     */
    public function orderColumn(string|Closure $column = 'sort'): static
    {
        if (is_string($column) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException("Repeater::orderColumn('{$column}') needs a plain column name.");
        }

        $this->orderColumn = $column;

        return $this;
    }

    public function hasRelationship(): bool
    {
        return $this->relationshipName !== null;
    }

    public function getRelationshipName(): ?string
    {
        $name = $this->evaluate($this->relationshipName);

        return is_string($name) ? $name : null;
    }

    public function getOrderColumn(): ?string
    {
        $column = $this->evaluate($this->orderColumn);

        return is_string($column) ? $column : null;
    }

    /**
     * The submitted rows, refused WHOLE if any of them claims a record the
     * relation does not hold (D3).
     *
     * Returns the rows in submitted order, each still carrying its RECORD_KEY
     * where it had one, so the caller may inspect the claim before writing it.
     * Nothing is written here: validation and the write are two calls for the
     * ADR-0055 reason, so an app can refuse in its own FormRequest lifecycle
     * and answer 422 before any row is touched.
     *
     * MEMBERSHIP IS ONE QUERY against the relation's OWN scoped builder. A key
     * belonging to another parent's child is simply not in it, so the
     * cross-parent claim and the deleted-since claim refuse by the same line —
     * the ADR-0037 404-by-construction posture, applied to an item rather than
     * to a page.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function validateRelationship(Request $request, Model $parent): array
    {
        $field = $this->fieldName() ?? '';
        $relation = $this->resolveRelation($parent);

        $submitted = $request->input($field);

        if (! is_array($submitted) || ! array_is_list($submitted)) {
            throw ValidationException::withMessages([
                $field => [__('oriel::forms.relationship_items_missing')],
            ]);
        }

        $rows = [];
        $claimed = [];

        foreach ($submitted as $index => $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages([
                    $field.'.'.$index => [__('oriel::forms.relationship_item_shape')],
                ]);
            }

            $key = $row[self::RECORD_KEY] ?? null;

            // Absence is the create marker, and so is an explicit null: a client
            // that adds a row cannot know a key, and a client that sends the
            // field as null has said the same thing. Anything else must be a
            // scalar, because it is about to be compared against a primary key.
            if ($key !== null) {
                if (! is_scalar($key)) {
                    throw ValidationException::withMessages([
                        $field.'.'.$index => [__('oriel::forms.relationship_item_key')],
                    ]);
                }

                $claimed[] = (string) $key;
            }

            $rows[] = $row;
        }

        if (count(array_unique($claimed)) !== count($claimed)) {
            throw ValidationException::withMessages([
                $field => [__('oriel::forms.relationship_duplicate_claim')],
            ]);
        }

        if ($claimed !== [] && ! $this->everyClaimIsAMember($relation, $claimed)) {
            throw ValidationException::withMessages([
                $field => [__('oriel::forms.relationship_out_of_scope')],
            ]);
        }

        return $rows;
    }

    /**
     * Reconciles the relation against the validated rows: update the keyed,
     * create the keyless, delete the absent (D2a).
     *
     * DELETE-AND-RECREATE IS REFUSED, and that refusal is the reason this
     * machinery exists at all. It needs no identity and destroys real data:
     * related primary keys, timestamps, soft-delete state, and every foreign key
     * referencing them would change on each save of an unchanged form.
     *
     * Deletion is per-model through the relation, as v5 does it
     * (`Repeater.php:1016-1024`), so model events fire and a SoftDeletes child
     * soft-deletes. It is NOT a mass `whereNotIn` delete, which would bypass
     * both.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function saveRelationship(Model $parent, array $rows): void
    {
        $relation = $this->resolveRelation($parent);
        $keyName = $relation->getRelated()->getKeyName();
        $orderColumn = $this->getOrderColumn();

        DB::connection($relation->getRelated()->getConnectionName())->transaction(function () use ($relation, $rows, $keyName, $orderColumn): void {
            /** @var array<string, Model> $existing */
            $existing = [];

            foreach ((clone $relation->getQuery())->get() as $record) {
                $recordKey = $record->getAttribute($keyName);

                if (! is_scalar($recordKey)) {
                    continue;
                }

                $existing[(string) $recordKey] = $record;
            }

            $claimed = [];

            foreach ($rows as $row) {
                $key = $row[self::RECORD_KEY] ?? null;

                if ($key !== null && is_scalar($key)) {
                    $claimed[(string) $key] = true;
                }
            }

            foreach ($existing as $key => $record) {
                if (isset($claimed[$key])) {
                    continue;
                }

                $record->delete();
            }

            $sequence = $orderColumn === null
                ? []
                : $this->permutedSequence($relation, $existing, $rows, $orderColumn);

            foreach ($rows as $position => $row) {
                $key = $row[self::RECORD_KEY] ?? null;
                unset($row[self::RECORD_KEY]);

                if ($orderColumn !== null) {
                    $row[$orderColumn] = $sequence[$position];
                }

                if ($key !== null && is_scalar($key) && isset($existing[(string) $key])) {
                    $record = $existing[(string) $key];

                    // Only rows that actually differ are written, which is what
                    // makes "an unchanged set writes nothing" assertable rather
                    // than merely likely. Eloquent's own dirty check does the
                    // work; fill() then save() on a clean model issues no query.
                    $record->fill($row)->save();

                    continue;
                }

                $relation->create($row);
            }
        });
    }

    /**
     * The order values the surviving rows already hold, permuted into the
     * submitted order (D2b, ADR-0055's posture seven).
     *
     * The alternative was v5's own `$itemOrder = 1` stamped per position
     * (`Repeater.php:1026-1038`), which is simpler and which this deliberately
     * does not do. The same physical column is already written by ADR-0055's
     * table reorder, which permutes; a repeater renumbering it 1..N would
     * rewrite a sequence seeded in tens on the first save and silently change
     * data another feature's assertions read. One column, one convention.
     *
     * A row with no held value — a newly added one, or a column nobody has
     * populated — is normalised from the relation's CURRENT MAXIMUM, exactly as
     * `heldSequenceValues()` does, so it takes a fresh value above every row
     * that already had one.
     *
     * @param  HasOneOrMany<Model, Model, Model>  $relation
     * @param  array<string, Model>  $existing
     * @param  list<array<string, mixed>>  $rows
     * @return list<int>
     */
    private function permutedSequence(HasOneOrMany $relation, array $existing, array $rows, string $orderColumn): array
    {
        $values = [];
        $unheld = [];

        foreach ($rows as $position => $row) {
            $key = $row[self::RECORD_KEY] ?? null;
            $record = ($key !== null && is_scalar($key)) ? ($existing[(string) $key] ?? null) : null;
            $held = $record?->getAttribute($orderColumn);

            // A non-numeric value in a sequence column is not something to guess
            // at: it is normalised alongside the nulls rather than cast into a
            // number the author never wrote (ADR-0055's own reading).
            if ($held === null || ! is_numeric($held)) {
                $unheld[] = $position;

                continue;
            }

            $values[] = (int) $held;
        }

        if ($unheld !== []) {
            // The maximum across the whole relation rather than the claim, so a
            // normalised value cannot collide with a row that was deleted in
            // this same transaction and might yet be restored.
            $max = (clone $relation->getQuery())->max($orderColumn);
            $next = is_numeric($max) ? (int) $max : 0;

            foreach ($unheld as $_) {
                $values[] = ++$next;
            }
        }

        // The multiset, not the assignment: it is handed out by POSITION below,
        // which is what makes this a permutation of values the rows already hold
        // rather than a renumbering.
        sort($values);

        return $values;
    }

    /**
     * Whether every claimed key is a member of the relation's own scoped query.
     *
     * ONE round trip, and a COUNT rather than a materialised set: the claim is
     * bounded by the submitted rows, so counting the matches is enough to know
     * the whole list resolved. The query is the relation's, so parent scoping is
     * structural rather than a condition anybody had to remember to write.
     *
     * @param  HasOneOrMany<Model, Model, Model>  $relation
     * @param  list<string>  $claimed
     */
    private function everyClaimIsAMember(HasOneOrMany $relation, array $claimed): bool
    {
        $unique = array_values(array_unique($claimed));

        // CLONED, because getQuery() hands back the relation's OWN builder
        // rather than a copy, so constraining it here would silently narrow
        // every later read through the same relation instance. That is the
        // mutate-by-reference family ADR-0038 killed in the sort appliers.
        return (clone $relation->getQuery())->whereKey($unique)->count() === count($unique);
    }

    /**
     * The relation itself, with the two guards that need a parent (D4b).
     *
     * @return HasOneOrMany<Model, Model, Model>
     */
    private function resolveRelation(Model $parent): HasOneOrMany
    {
        $name = $this->getRelationshipName();

        if ($name === null) {
            throw new LogicException('Repeater::make(\''.($this->fieldName() ?? '').'\') was asked to save to a relationship without declaring one. Call relationship() first.');
        }

        if (! method_exists($parent, $name)) {
            throw new LogicException('Repeater::relationship(\''.$name.'\') names a relation that does not exist on ['.$parent::class.'].');
        }

        $relation = $parent->{$name}();

        // v5 accepts BelongsToMany here and then DELETES the related model
        // rather than detaching it (there is no detach() anywhere in its
        // Repeater), so an unwanted pivot row takes the record with it. Refused
        // rather than reproduced, and refused rather than half-built: ADR-0055
        // recorded its own BelongsToMany reorder branch as not built for the
        // adjacent reason, that a pivot sequence is a different column on a
        // different table.
        if (! $relation instanceof HasOneOrMany) {
            throw new LogicException('Repeater::relationship(\''.$name.'\') needs a HasMany or HasOne relation; ['.$parent::class.'::'.$name.'()] returned ['.$relation::class.'].');
        }

        return $relation;
    }
}
