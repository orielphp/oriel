<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * A multi-choice checkbox list (ADR-0027 D6). The wire value is an array of the
 * selected option values. Options serialize through the shared normaliser, and
 * columns() lays them out in a responsive grid. It renders on the existing
 * checkbox primitive, so it vendors nothing new. searchable() and
 * bulkToggleable() are deferred (ADR-0027 D6).
 */
final class CheckboxList extends Field
{
    use NormalizesOptions;

    /**
     * The initially selected values, an array of option values. An empty
     * selection is the natural initial value, so an empty array is omitted per
     * ADR-0002 canonical form (the renderer seeds the empty array).
     *
     * @param  array<array-key, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    /**
     * ADR-0029 fill: only a list fits a multi-select value; an associative
     * array or scalar is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) && array_is_list($value)) {
            $this->default($value);
        }
    }

    /**
     * The number of grid columns the options lay out in (Filament's columns()).
     * Omitted at its single-column default per ADR-0002 canonical form.
     */
    public function columns(int|Closure $columns): static
    {
        return $this->propUnlessResolved('columns', $columns, 1);
    }

    /**
     * A filter box above the options (Filament's `searchable()`).
     *
     * PURELY CLIENT SIDE, in both frameworks, and that is what makes it portable
     * at all: v5's `checkbox-list.js` filters pre-rendered option elements by
     * their own `innerText` in `updateVisibleCheckboxListOptions()` and never
     * asks the server anything. The options are already on the wire here, so the
     * renderer filters the same set with no round trip and no `optionsUrl`.
     *
     * Omitted at its false default per ADR-0002 canonical form.
     */
    public function searchable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('searchable', $condition, false);
    }

    /**
     * A select-all / deselect-all pair above the options (Filament's
     * `bulkToggleable()`).
     *
     * ITS SCOPE IS THE FILTERED SUBSET, WHICH IS THE WHOLE BEHAVIOUR. v5's
     * `toggleAllCheckboxes()` iterates `visibleCheckboxListOptions`, not every
     * option, so select-all under an active search selects exactly what the
     * reader can see, and it skips a disabled box rather than flipping it. An
     * implementation that took every option instead would look identical until
     * someone searched first, and would then submit values the reader never saw
     * — which is why the submitted array is what the tests assert.
     *
     * Omitted at its false default per ADR-0002 canonical form.
     */
    public function bulkToggleable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('bulkToggleable', $condition, false);
    }

    protected function type(): string
    {
        return 'checkbox-list';
    }

    /**
     * The search box and the bulk toggles have no author setter for their own
     * chrome, so their arias and labels ride the translations bag (ADR-0014 D3),
     * each gated on the affordance that needs it: without `searchable()` there
     * is no box to name, and without `bulkToggleable()` no buttons to label.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = $this->withNormalizedOptions(parent::resolveProps());

        // A construction guard for the one illegal combination here: both
        // affordances operate over the options, so either of them on a list with
        // none is an authoring mistake that renders as a search box filtering
        // nothing and a select-all selecting nothing. v5 draws both regardless.
        foreach (['searchable', 'bulkToggleable'] as $affordance) {
            if (($props[$affordance] ?? false) === true && ($props['options'] ?? []) === []) {
                throw new InvalidArgumentException(sprintf(
                    'CheckboxList "%s" declares %s() but has no options() to %s.',
                    is_string($name = $this->propValue('name')) ? $name : '',
                    $affordance,
                    $affordance === 'searchable' ? 'search' : 'toggle',
                ));
            }
        }

        $translations = [];

        // The search chrome reuses the SELECT's two keys, which is what v5 does:
        // its own checkbox_list translation block declares only the two action
        // labels, and CanBeSearchable falls back to components.select.* for the
        // prompt and the empty message.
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

    /**
     * The declared option values, for v5's implicit `in` rule (ADR-0073): a value
     * must be one the author declared, or the rule fails, so a permissive
     * FormRequest cannot be talked into a value the reader was never offered. A
     * Closure option list resolves through the ordinary bag; a field whose options
     * arrive asynchronously has none to whitelist and derives no rule.
     *
     * @return list<mixed>|null
     */
    protected function optionValuesForValidation(): ?array
    {
        $options = $this->evaluate($this->propValue('options'), $this->evaluationBag());

        if (! is_array($options)) {
            return null;
        }

        return array_map(
            static fn (array $option): mixed => $option['value'],
            OptionList::normalize($options),
        );
    }

    /** The whitelist applies to each chosen value (`{name}.*`), since the state is a list. */
    protected function validatesOptionsPerItem(): bool
    {
        return true;
    }
}
