<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Concerns\CanLimitItemsLength;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasPivotData;
use Oriel\Oriel\Schema\Components\Fields\Concerns\InteractsWithRelationship;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;
use Oriel\Oriel\Schema\Contracts\CanSaveThroughRelationship;
use Oriel\Oriel\Schema\Enums\GridDirection;
use Oriel\Oriel\Schema\Support\GridVocabulary;
use Oriel\Oriel\Support\Contracts\HasDescription;

/**
 * The wire value is the selected values. Options lay out column by column unless gridDirection()
 * says otherwise, as in v5.
 */
final class CheckboxList extends Field implements CanSaveThroughRelationship
{
    use CanLimitItemsLength;
    use HasExtraInputAttributes;
    use HasPivotData;
    use InteractsWithRelationship;
    use NormalizesOptions {
        optionValuesForValidation as protected closedOptionValuesForValidation;
    }

    private ?Closure $getOptionDescriptionFromRecordUsing = null;

    /**
     * An empty selection is omitted; the renderer seeds [].
     *
     * @param  array<array-key, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) && array_is_list($value)) {
            $this->default($value);
        }
    }

    /**
     * A count for every width, or v5's per breakpoint array, normalized as Grid's columns are.
     *
     * @param  int|array<string, int|null>|Closure  $columns
     */
    public function columns(int|array|Closure $columns): static
    {
        // A closure's answer is normalized and refused as the array form is, once resolved.
        return $this->propUnlessResolved('columns', $columns instanceof Closure
            ? fn (): int|array => self::normalizedColumns($this->evaluate($columns, $this->evaluationBag()))
            : self::normalizedColumns($columns), 1);
    }

    /** @return int|non-empty-array<string, int> */
    private static function normalizedColumns(mixed $columns): int|array
    {
        if (! is_int($columns) && ! is_array($columns)) {
            throw new InvalidArgumentException(sprintf('columns() resolved to %s, where a column count or an array of breakpoint to column count is expected.', get_debug_type($columns)));
        }

        $normalized = GridVocabulary::normalizeColumns($columns);

        // The grid reads a bare number as lg, this list as every width, so an lg count stays keyed.
        if (is_array($columns) && is_int($normalized) && isset($columns['lg'])) {
            $normalized = ['lg' => $normalized];
        }

        return $normalized;
    }

    /** Defaults to Column, as in v5: the options read down each column, then across. */
    public function gridDirection(GridDirection|string|Closure|null $direction): static
    {
        if (is_string($direction)) {
            $direction = GridDirection::tryFrom($direction)
                ?? throw new InvalidArgumentException(sprintf('A grid direction is "row" or "column", not "%s".', $direction));
        }

        return $this->prop('gridDirection', $direction);
    }

    /**
     * A line under each option, keyed by option value.
     *
     * @param  array<array-key, mixed>|Closure  $descriptions
     */
    public function descriptions(array|Closure $descriptions): static
    {
        return $this->prop('descriptions', $descriptions);
    }

    public function getOptionDescriptionFromRecordUsing(?Closure $callback): static
    {
        $this->getOptionDescriptionFromRecordUsing = $callback;

        return $this;
    }

    /** Client side, as in v5: the options are already on the wire, so there is no round trip. */
    public function searchable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('searchable', $condition, false);
    }

    /**
     * Scoped to the filtered, enabled options, as in v5, so select-all under a search selects only
     * what the reader sees.
     */
    public function bulkToggleable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('bulkToggleable', $condition, false);
    }

    /**
     * A BelongsToMany's records as the options, ordered by the title attribute unless
     * modifyQueryUsing orders them, the list filled from the relation and synced to it.
     */
    public function relationship(?string $name = null, ?string $titleAttribute = null, ?Closure $modifyQueryUsing = null): static
    {
        if ($this->hasProp('options')) {
            throw new InvalidArgumentException(sprintf('The checkbox list "%s" declares both options() and relationship(); they are mutually exclusive.', $this->relationshipFieldName()));
        }

        $this->setRelationship($name, $titleAttribute, $modifyQueryUsing);

        return $this;
    }

    /**
     * @return list<mixed>
     */
    #[\Override]
    public function getValidationRules(): array
    {
        $rules = parent::getValidationRules();

        return $this->relationshipName === null ? $rules : [...$rules, $this->relationshipRule(fn (): Builder => $this->relatedQuery())];
    }

    #[\Override]
    protected function type(): string
    {
        return 'checkbox-list';
    }

    /**
     * Their arias and labels ride the translations bag, each gated on the affordance that needs it.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        // minItems()/maxItems() are validation only, as in v5: the renderer draws no limit.
        $props = Arr::except(parent::resolveProps(), ['minItems', 'maxItems']);

        if ($this->relationshipName !== null) {
            if (array_key_exists('options', $props)) {
                throw new InvalidArgumentException(sprintf('The checkbox list "%s" declares both options() and relationship(); they are mutually exclusive.', $this->relationshipFieldName()));
            }

            $props = $this->withRelationshipOptions($props);
        } elseif ($this->getOptionDescriptionFromRecordUsing !== null) {
            throw new InvalidArgumentException(sprintf('The checkbox list "%s" declares getOptionDescriptionFromRecordUsing() without relationship(), so there is no record to describe. Use descriptions().', $this->relationshipFieldName()));
        }

        $props = $this->withEnumMaps($this->withNormalizedOptions($props), ['descriptions' => HasDescription::class]);
        $this->refuseDisabledOptionsOnOpenSet($this->relationshipName !== null);

        $direction = $props['gridDirection'] ?? null;
        $direction = is_string($direction) ? GridDirection::tryFrom($direction) : $direction;
        unset($props['gridDirection']);

        if ($direction === GridDirection::Row) {
            $props['gridDirection'] = GridDirection::Row->value;
        }

        if (isset($props['descriptions'])) {
            $props['descriptions'] = is_array($props['descriptions']) && $props['descriptions'] !== [] ? (object) $props['descriptions'] : null;

            if ($props['descriptions'] === null) {
                unset($props['descriptions']);
            }
        }

        // Either affordance on a list with no options() is an authoring mistake;
        // a relationship with no records yet is not.
        foreach (['searchable', 'bulkToggleable'] as $affordance) {
            if ($this->relationshipName === null && ($props[$affordance] ?? false) === true && ($props['options'] ?? []) === []) {
                throw new InvalidArgumentException(sprintf(
                    'CheckboxList "%s" declares %s() but has no options() to %s.',
                    $this->relationshipFieldName(),
                    $affordance,
                    $affordance === 'searchable' ? 'search' : 'toggle',
                ));
            }
        }

        $translations = [];

        // The search chrome reuses the select's two keys, as v5's CanBeSearchable does.
        if (($props['searchable'] ?? false) === true) {
            $translations['search'] = $this->chrome('forms.select_search_prompt');
            $translations['no_search_results'] = $this->chrome('forms.select_no_results');
        }

        if (($props['bulkToggleable'] ?? false) === true) {
            $translations['select_all'] = $this->chrome('forms.checkbox_list_select_all');
            $translations['deselect_all'] = $this->chrome('forms.checkbox_list_deselect_all');
        }

        if ($translations !== []) {
            $props['translations'] = $translations;
        }

        return $props;
    }

    /** The whitelist applies to each chosen value (`{name}.*`), since the state is a list. */
    #[\Override]
    protected function validatesOptionsPerItem(): bool
    {
        return true;
    }

    /**
     * A relationship's option set is its query, which the relationship rule checks whole.
     *
     * @return list<mixed>|null
     */
    #[\Override]
    protected function optionValuesForValidation(): ?array
    {
        $this->refuseDisabledOptionsOnOpenSet($this->relationshipName !== null);

        return $this->relationshipName === null ? $this->closedOptionValuesForValidation() : null;
    }

    #[\Override]
    protected function holdsManyRecords(): bool
    {
        return true;
    }

    /**
     * A BelongsToMany only, as in v5.
     *
     * @param  Relation<covariant Model, covariant Model, *>  $relation
     */
    protected function assertHoldsRelationship(Relation $relation): void
    {
        if (! $relation instanceof BelongsToMany) {
            throw new InvalidArgumentException(sprintf('%s names "%s", a %s; a checkbox list syncs a BelongsToMany.', $this->describeField(), (string) $this->relationshipName, class_basename($relation)));
        }
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function withRelationshipOptions(array $props): array
    {
        $query = $this->relatedQuery();
        $title = $this->relationshipTitleAttribute();

        // The scope is applied when the query runs, so its own ordering is read off a scoped copy.
        if ($title !== null && $query->clone()->applyScopes()->getQuery()->orders === null && ! str_contains($title, '->')) {
            $query->orderBy($query->qualifyColumn($title));
        }

        if ($this->getOptionDescriptionFromRecordUsing === null) {
            $props['options'] = $this->relatedOptionPairs($query);

            return array_filter($props, static fn (mixed $value): bool => $value !== []);
        }

        $options = [];
        $descriptions = [];

        foreach ($query->get() as $record) {
            $key = $record->getAttribute($this->keyColumn());

            if (! is_string($key) && ! is_int($key)) {
                continue;
            }

            $options[] = ['value' => $key, 'label' => $this->optionLabelFromRecord($record) ?? ''];

            $description = $this->evaluate($this->getOptionDescriptionFromRecordUsing, ['record' => $record]);

            if (is_scalar($description) && (string) $description !== '') {
                $descriptions[$key] = (string) $description;
            }
        }

        $props['options'] = $options;
        $props['descriptions'] = array_replace(is_array($props['descriptions'] ?? null) ? $props['descriptions'] : [], $descriptions);

        return array_filter($props, static fn (mixed $value): bool => $value !== []);
    }
}
