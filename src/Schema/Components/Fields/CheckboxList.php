<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;

/**
 * A multi-choice list; the wire value is the selected values, and columns() lays the options out
 * in a grid.
 */
final class CheckboxList extends Field
{
    use NormalizesOptions;

    /**
     * An empty selection is omitted; the renderer seeds [].
     *
     * @param  array<array-key, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    /** Fill: only a list fits; anything else is ignored. */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) && array_is_list($value)) {
            $this->default($value);
        }
    }

    public function columns(int|Closure $columns): static
    {
        return $this->propUnlessResolved('columns', $columns, 1);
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

    protected function type(): string
    {
        return 'checkbox-list';
    }

    /**
     * Their arias and labels ride the translations bag, each gated on the affordance that needs it.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = $this->withNormalizedOptions(parent::resolveProps());

        // Either affordance on a list with no options is an authoring mistake (v5 draws both
        // regardless).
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
    protected function validatesOptionsPerItem(): bool
    {
        return true;
    }
}
