<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;

/**
 * A select filter (ADR-0012 D3, broadened by ADR-0030 D4). Like a column it is
 * not a node: it serializes into the table node's `filters` array. A single
 * select expresses strict equality on a real column; multiple() widens the
 * application to whereIn over a bracketed `values` array; relationship()
 * resolves its options from a related model at serialization (preload by
 * construction) and applies as whereHas on the related key. The value must be
 * among the declared options or it is ignored.
 */
final class SelectFilter extends BaseFilter
{
    /** @var array<array-key, string> */
    private array $options = [];

    private ?string $attribute = null;

    private bool $multiple = false;

    private bool $searchable = false;

    private string|Closure|null $optionsUrl = null;

    private ?string $relationshipName = null;

    private ?string $relationshipTitleAttribute = null;

    private ?Closure $modifyRelationshipQueryUsing = null;

    private bool $relationshipOptionsResolved = false;

    /**
     * The selectable options as a map of the stored value to its human label,
     * following Filament where the array keys are the values matched against the
     * column and the array values are the labels.
     *
     * @param  array<array-key, string>  $options
     */
    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The real column the equality applies to. It defaults to the filter name,
     * following Filament, so it is only needed when the column differs.
     */
    public function attribute(?string $attribute): self
    {
        $this->attribute = $attribute;

        return $this;
    }

    /**
     * Widens the application from where to whereIn (ADR-0030 D4). The URL
     * carries a real bracketed array under the `values` field since ADR-0051
     * D4a, so an option value containing a comma is no longer a problem and the
     * construction guard that rejected one is gone with the convention.
     */
    public function multiple(bool $condition = true): self
    {
        $this->multiple = $condition;

        return $this;
    }

    /**
     * Resolves the options from an Eloquent relationship on the table's model
     * (ADR-0030 D4): the related titleAttribute plucked keyed by the related
     * primary key, at serialization (preload by construction; searchable and
     * async loading are deferred to bundle 2). Application is whereHas on the
     * related key. modifyQueryUsing is a request-time closure injected with
     * `query`, applied to the options query and the application query alike.
     */
    public function relationship(string $name, string $titleAttribute, ?Closure $modifyQueryUsing = null): self
    {
        if ($name === '' || $titleAttribute === '') {
            throw new InvalidArgumentException('A relationship filter requires a non-empty relationship name and title attribute.');
        }

        $this->relationshipName = $name;
        $this->relationshipTitleAttribute = $titleAttribute;
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;

        return $this;
    }

    /**
     * Renders the popover control as a combobox with a filter input
     * (ADR-0031 D7, cashing the ADR-0030 deferral): the declared or
     * relationship-preloaded options filter client-side.
     */
    public function searchable(bool $condition = true): self
    {
        $this->searchable = $condition;

        return $this;
    }

    /**
     * The async options contract on the filter (ADR-0031 D7): the same
     * read-only GET returning pairs the form-side select uses. A filter with
     * an endpoint has no complete declared-options whitelist, so its values
     * apply as bound query parameters without the membership check — SQL-safe
     * by binding, and semantically safe for a relationship filter, where an
     * unknown key matches nothing through whereHas.
     */
    public function optionsUrl(string|Closure $url): self
    {
        $this->optionsUrl = $url;

        return $this;
    }

    public function hasAsyncOptions(): bool
    {
        return $this->optionsUrl !== null;
    }

    public function isSearchable(): bool
    {
        return $this->searchable || $this->optionsUrl !== null;
    }

    public function column(): string
    {
        return $this->attribute ?? $this->name;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function hasRelationship(): bool
    {
        return $this->relationshipName !== null;
    }

    public function hasDeclaredOptions(): bool
    {
        return $this->options !== [];
    }

    /**
     * Whether the value is one of the declared options. This is the option value
     * whitelist: a value that was not offered is ignored rather than applied
     * (ADR-0012 D3).
     */
    public function hasOption(string $value): bool
    {
        return array_key_exists($value, $this->options);
    }

    /** @return list<string> */
    public function optionValues(): array
    {
        return array_map(static fn (int|string $value): string => (string) $value, array_keys($this->options));
    }

    /**
     * Resolves relationship options from the table's model, once, before the
     * filter serializes or resolves a request value (ADR-0030 D4). Idempotent;
     * a misdeclared relation fails loudly because it is an authoring bug.
     */
    public function resolveRelationshipOptions(Model $model): void
    {
        if ($this->relationshipName === null || $this->relationshipOptionsResolved) {
            return;
        }

        $related = $this->relation($model)->getRelated();

        $query = $related->newQuery();

        if ($this->modifyRelationshipQueryUsing !== null) {
            $query = $this->evaluateBuilder(
                $this->modifyRelationshipQueryUsing,
                ['query' => $query],
                $query,
                sprintf('modifyRelationshipQueryUsing() on filter "%s"', $this->name),
            );
        }

        $options = [];

        foreach ($query->pluck($this->relationshipTitleAttribute ?? '', $related->getKeyName()) as $key => $title) {
            $options[(string) $key] = is_scalar($title) ? (string) $title : '';
        }

        $this->options = $options;
        $this->relationshipOptionsResolved = true;
    }

    /**
     * @return Relation<covariant Model, covariant Model, mixed>
     */
    private function relation(Model $model): Relation
    {
        $name = (string) $this->relationshipName;

        if (! method_exists($model, $name)) {
            throw new InvalidArgumentException(sprintf('The filter "%s" names an unknown relationship "%s" on %s.', $this->name, $name, $model::class));
        }

        $relation = $model->{$name}();

        if (! $relation instanceof Relation) {
            throw new InvalidArgumentException(sprintf('The filter "%s" expects "%s" on %s to be an Eloquent relationship.', $this->name, $name, $model::class));
        }

        return $relation;
    }

    protected function parseTypedState(array $raw): mixed
    {
        // An async filter opted out of the membership whitelist (ADR-0031
        // D7): its declared options are incomplete by design, so values apply
        // as bound parameters.
        $accepts = $this->optionsUrl !== null
            ? fn (string $value): bool => true
            : fn (string $value): bool => $this->hasOption($value);

        if (! $this->multiple) {
            $value = $raw['value'] ?? null;

            return is_string($value) && $value !== '' && $accepts($value) ? $value : null;
        }

        // A multiple() select travels as a real bracketed array under `values`,
        // which is v5's field name and v5's shape (ADR-0051 D4a, retiring the
        // ADR-0030 D4 comma convention). Unknown members drop, the valid
        // remainder applies, an empty remainder reads as absent.
        $values = $raw['values'] ?? null;

        if (! is_array($values)) {
            return null;
        }

        $members = [];

        foreach ($values as $member) {
            if (! is_string($member) || $member === '' || ! $accepts($member) || in_array($member, $members, true)) {
                continue;
            }

            $members[] = $member;
        }

        return $members === [] ? null : $members;
    }

    protected function typedWireValue(mixed $applied): array
    {
        if (is_array($applied)) {
            /** @var list<string> $members */
            $members = array_values(array_filter($applied, static fn (mixed $member): bool => is_string($member) && $member !== ''));

            return $members === [] ? [] : ['values' => $members];
        }

        return is_string($applied) && $applied !== '' ? ['value' => $applied] : [];
    }

    public function defaultValue(): mixed
    {
        // The async whitelist opt-out (ADR-0031 D7) applies to a declared
        // default exactly as it does to a request value.
        $accepts = $this->optionsUrl !== null
            ? static fn (string $value): bool => true
            : fn (string $value): bool => $this->hasOption($value);

        if ($this->multiple) {
            $members = [];

            foreach (is_array($this->default) ? $this->default : [] as $member) {
                if (is_scalar($member) && $accepts((string) $member)) {
                    $members[] = (string) $member;
                }
            }

            return $members === [] ? null : $members;
        }

        return is_scalar($this->default) && $accepts((string) $this->default)
            ? (string) $this->default
            : null;
    }

    public function apply(Builder $query, mixed $value): Builder
    {
        $values = is_array($value) ? $value : [$value];

        if ($this->relationshipName !== null) {
            return $this->applyRelationship($query, $values);
        }

        return $this->multiple
            ? $query->whereIn($this->column(), $values)
            : $query->where($this->column(), $values[0] ?? null);
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  array<int, mixed>  $values
     * @return Builder<covariant Model>
     */
    private function applyRelationship(Builder $query, array $values): Builder
    {
        $name = (string) $this->relationshipName;

        return $query->whereHas($name, function (Builder $related) use ($values): void {
            if ($this->modifyRelationshipQueryUsing !== null) {
                $related = $this->evaluateBuilder(
                    $this->modifyRelationshipQueryUsing,
                    ['query' => $related],
                    $related,
                    sprintf('modifyRelationshipQueryUsing() on filter "%s"', $this->name),
                );
            }

            $related->whereIn($related->qualifyColumn($related->getModel()->getKeyName()), $values);
        });
    }

    public function supportsInMemory(): bool
    {
        return $this->relationshipName === null && $this->optionsUrl === null;
    }

    public function matchesRecord(array $record, mixed $value): bool
    {
        $cell = $record[$this->column()] ?? null;

        if (! is_scalar($cell)) {
            return false;
        }

        if (is_array($value)) {
            return in_array((string) $cell, array_map(static fn (mixed $member): string => is_scalar($member) ? (string) $member : '', $value), true);
        }

        return (string) $cell === $value;
    }

    public function toArray(): array
    {
        $options = [];

        foreach ($this->options as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => $label];
        }

        $wire = [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'options' => $options,
        ];

        if ($this->multiple) {
            $wire['multiple'] = true;
        }

        if ($this->isSearchable()) {
            $wire['searchable'] = true;
        }

        if ($this->optionsUrl !== null) {
            $resolved = $this->evaluate($this->optionsUrl);
            $wire['optionsUrl'] = is_string($resolved) ? $resolved : '';
        }

        return $this->withDefaultMarker($wire);
    }
}
