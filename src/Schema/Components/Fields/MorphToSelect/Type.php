<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\MorphToSelect;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Support\LikeTerm;

/**
 * One candidate type of a polymorphic relation, v5's MorphToSelect\Type. The candidates are
 * author-supplied in both frameworks. The alias is what the `_type` column stores; it defaults to
 * the model's getMorphClass(), so a morph map's short alias applies automatically.
 *
 * A type either embeds its records through options(), or reads them from its model through
 * titleAttribute() (or a search closure), as v5's does. The second kind is searched through the
 * options route when the picker is searchable; the picker owns that search, this class only holds
 * the declaration. modifyKeySelectUsing() and forceSearchCaseInsensitive() are v5's per-type
 * members: the first is read by the picker against the chosen type, the second by its search.
 */
final class Type
{
    /** @var array<array-key, mixed>|Closure|null */
    private array|Closure|null $options = null;

    private ?string $alias = null;

    private ?string $label = null;

    private ?string $titleAttribute = null;

    /** @var list<string>|null */
    private ?array $searchColumns = null;

    private ?Closure $modifyOptionsQueryUsing = null;

    private ?Closure $getOptionLabelFromRecordUsing = null;

    private ?Closure $getSearchResultsUsing = null;

    private ?Closure $getOptionLabelUsing = null;

    private ?Closure $modifyKeySelectUsing = null;

    private ?bool $searchForcedCaseInsensitive = null;

    /**
     * @param  class-string  $model
     */
    private function __construct(private readonly string $model) {}

    /**
     * @param  class-string  $model
     */
    public static function make(string $model): self
    {
        return new self($model);
    }

    /** Defaults to the model's morph class. */
    public function alias(string $alias): self
    {
        if ($alias === '') {
            throw new InvalidArgumentException(sprintf('The morph-to type "%s" declares an empty alias(); the stored type column and the options route could not tell it from no type at all.', $this->model));
        }

        $this->alias = $alias;

        return $this;
    }

    /** Defaults to the model's short name. */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * In the shared options vocabulary, embedded on the wire.
     *
     * @param  array<array-key, mixed>|Closure  $options
     */
    public function options(array|Closure $options): self
    {
        $this->options = $options;

        return $this->guardSource();
    }

    /** v5's: the column that labels a record, read from the model rather than embedded. */
    public function titleAttribute(?string $name): self
    {
        $this->titleAttribute = $name;

        return $this->guardSource();
    }

    /**
     * v5's: the columns a search matches, the title attribute when unset. A dot traverses a
     * relation or a JSON column, as every Oriel option search does.
     *
     * @param  list<string>|null  $columns
     */
    public function searchColumns(?array $columns): self
    {
        $this->searchColumns = $columns;

        return $this;
    }

    /** v5's: shapes the type's query, with `query` injected; it runs on the server only. */
    public function modifyOptionsQueryUsing(?Closure $callback): self
    {
        $this->modifyOptionsQueryUsing = $callback;

        return $this;
    }

    public function getOptionLabelFromRecordUsing(?Closure $callback): self
    {
        $this->getOptionLabelFromRecordUsing = $callback;

        return $this->guardSource();
    }

    /** v5's: replaces the whole search, with `search` injected. It owns its own limit. */
    public function getSearchResultsUsing(?Closure $callback): self
    {
        $this->getSearchResultsUsing = $callback;

        return $this->guardSource();
    }

    /** v5's: the stored key's label when no list holds it, with `value` injected. */
    public function getOptionLabelUsing(?Closure $callback): self
    {
        $this->getOptionLabelUsing = $callback;

        return $this;
    }

    /**
     * v5's: receives the key select as `select` and returns it, for this type alone. It runs when
     * the select is serialized or validated, against the type the form state holds, on a copy, so
     * another type never sees what it changed. It runs after the picker's own
     * modifyKeySelectUsing().
     */
    public function modifyKeySelectUsing(?Closure $callback): self
    {
        $this->modifyKeySelectUsing = $callback;

        return $this;
    }

    /**
     * v5's: compares `lower(column)` with the lowered term in this type's built-in search, for a
     * database whose LIKE is case sensitive. Left unset it follows v5's default: forced on
     * PostgreSQL, whose LIKE is case sensitive, and off elsewhere. A search closure is never
     * affected, since it owns its own query.
     */
    public function forceSearchCaseInsensitive(?bool $condition = true): self
    {
        $this->searchForcedCaseInsensitive = $condition;

        return $this;
    }

    public function keySelectModifier(): ?Closure
    {
        return $this->modifyKeySelectUsing;
    }

    public function searchesCaseInsensitively(string $driver): bool
    {
        return LikeTerm::foldsCaseInsensitively($this->searchForcedCaseInsensitive, $driver);
    }

    public function model(): string
    {
        return $this->model;
    }

    public function resolvedAlias(): string
    {
        if ($this->alias !== null) {
            return $this->alias;
        }

        // Checked here rather than in make(), so a docs or test fragment may name a model this
        // package does not have.
        if (! class_exists($this->model)) {
            throw new InvalidArgumentException(sprintf('MorphToSelect\Type names the model "%s", which does not exist.', $this->model));
        }

        $instance = new $this->model;

        return method_exists($instance, 'getMorphClass') ? (string) $instance->getMorphClass() : $this->model;
    }

    public function resolvedLabel(): string
    {
        return $this->label ?? class_basename($this->model);
    }

    /**
     * @return array<array-key, mixed>|Closure
     */
    public function resolvedOptions(): array|Closure
    {
        return $this->options ?? [];
    }

    /** Whether the records come from the model rather than from options(). */
    public function readsModel(): bool
    {
        return $this->titleAttribute !== null || $this->getOptionLabelFromRecordUsing !== null || $this->getSearchResultsUsing !== null;
    }

    /** Whether a list can be built without a search term, which a search closure alone cannot. */
    public function listsWithoutSearch(): bool
    {
        return $this->titleAttribute !== null || $this->getOptionLabelFromRecordUsing !== null;
    }

    public function searchClosure(): ?Closure
    {
        return $this->getSearchResultsUsing;
    }

    public function labelClosure(): ?Closure
    {
        return $this->getOptionLabelUsing;
    }

    public function queryModifier(): ?Closure
    {
        return $this->modifyOptionsQueryUsing;
    }

    /**
     * The columns a search matches, v5's `$searchColumns ?? [$titleAttribute]`.
     *
     * @return list<string>
     */
    public function resolvedSearchColumns(): array
    {
        if ($this->searchColumns !== null) {
            return $this->searchColumns;
        }

        if ($this->titleAttribute === null) {
            throw new InvalidArgumentException(sprintf('The morph-to type "%s" labels its records through getOptionLabelFromRecordUsing() with no title attribute, so its search has no column to match. Name the columns with searchColumns([...]).', $this->model));
        }

        return [$this->titleAttribute];
    }

    /** A record's label: the closure, else the title attribute, as v5 reads it. */
    public function labelFor(Model $record): string
    {
        if ($this->getOptionLabelFromRecordUsing !== null) {
            $label = ($this->getOptionLabelFromRecordUsing)($record);

            return is_scalar($label) ? (string) $label : '';
        }

        $label = data_get($record, str_replace('->', '.', (string) $this->titleAttribute));

        return is_scalar($label) ? (string) $label : '';
    }

    /**
     * Ordered by the title attribute when nothing else orders it, as v5 orders it.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function ordered(Builder $query): Builder
    {
        if ($this->titleAttribute !== null && ($query->getQuery()->orders ?? []) === []) {
            $query->orderBy(str_contains($this->titleAttribute, '->') ? $this->titleAttribute : $query->qualifyColumn($this->titleAttribute));
        }

        return $query;
    }

    private function guardSource(): self
    {
        if ($this->options !== null && $this->readsModel()) {
            throw new InvalidArgumentException(sprintf('The morph-to type "%s" declares both options() and a model source (titleAttribute(), getOptionLabelFromRecordUsing() or getSearchResultsUsing()); a type embeds its records or reads them from its model, not both.', $this->model));
        }

        return $this;
    }
}
